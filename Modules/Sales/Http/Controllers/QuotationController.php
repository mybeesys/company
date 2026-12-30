<?php

namespace Modules\Sales\Http\Controllers;

use App\Http\Controllers\Controller;
use Exception;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\Accounting\Models\AccountingAccount;
use Modules\Accounting\Models\AccountingCostCenter;
use Modules\ClientsAndSuppliers\Models\Contact;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\General\Models\Country;
use Modules\General\Models\Setting;
use Modules\General\Models\Tax;
use Modules\General\Models\Transaction;
use Modules\General\Models\TransactionSellLine;
use Modules\General\Utils\ActionUtil;
use Modules\General\Utils\TransactionUtils;
use Modules\Product\Models\Product;
use Modules\Sales\Services\WebSellModifiersCombosService;
use Modules\Sales\Support\SalesAccess;
use Modules\Sales\Utils\SalesUtile;

class QuotationController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {

        $transactionsQuery = Transaction::where('type', 'quotation');

        if ($request->ajax()) {

            $transactionsQuery
                ->when($request->filled('favorite'), function ($query) {
                    $query->whereHas('favorites', fn ($q) => $q->where('user_id', Auth::id()));
                })
                ->when($request->filled('customer'), fn ($query) => $query->where('contact_id', $request->customer))
                ->when($request->filled('payment_status'), fn ($query) => $query->where('payment_status', $request->payment_status))
                ->when($request->filled('due_date_range'), function ($query) use ($request) {
                    $dueDateRange = trim($request->due_date_range);
                    $dates = explode(' إلى ', $dueDateRange);
                    if (count($dates) == 2) {
                        $query->whereBetween('due_date', [$dates[0], $dates[1]]);
                    }
                })
                ->when($request->filled('sale_date_range'), function ($query) use ($request) {
                    $saleDateRange = trim($request->sale_date_range);
                    $dates = explode(' إلى ', $saleDateRange);
                    if (count($dates) == 2) {
                        $query->whereBetween('transaction_date', [$dates[0], $dates[1]]);
                    }
                });

            $transactions = $transactionsQuery->orderBy('id', 'desc')->get();

            return Transaction::getSellsTable($transactions);
        }

        $transaction = $transactionsQuery->get();

        $columns = Transaction::getsQuotationColumns();
        $clients = Contact::where('business_type', 'customer')->get();
        $page = 'quotations';

        return view('sales::quotation.index', compact('columns', 'page', 'clients', 'transaction'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $actionUtil = new ActionUtil;
        $actionUtil->saveOrUpdateAction('create_sell', 'convert-to-invoice', '#');

        $clients = Contact::where('business_type', 'customer')->get();
        $taxes = Tax::all();
        $payment_terms = SalesUtile::paymentTerms();
        $paymentMethods = SalesUtile::paymentMethods();
        $orderStatuses = SalesUtile::orderStatuses();
        $accounts = AccountingAccount::forDropdown();
        $cost_centers = AccountingCostCenter::forDropdown();
        $establishments = Establishment::where('is_main', 0)->get();
        $countries = Country::all();

        $quotation = true;
        $isQuotationForm = true;
        $isDuplicate = false;
        $transaction = null;

        $duplicateFrom = (int) $request->input('duplicate_from', 0);
        if ($duplicateFrom > 0) {
            $src = Transaction::with([
                'sell_lines' => fn ($q) => $q->where('is_show', 1)
                    ->where(function ($query) {
                        $query->whereNull('parent_id')
                            ->orWhere('parent_id', '')
                            ->orWhere('parent_id', 0);
                    })
                    ->orderBy('id'),
                'sell_lines.product.unitTransfers' => fn ($q) => $q->whereNull('unit2'),
                'sell_lines.childLines.product',
            ])->find($duplicateFrom);
            if ($src && $src->type === 'quotation') {
                $transaction = $src;
                $isDuplicate = true;
            }
        }

        $products = $this->productsForQuotationForm($transaction);

        $sellWithModifiersCombos = WebSellModifiersCombosService::isEnabled();
        $allowSaleWithoutStock = SalesAccess::allowsSaleWithoutStock();
        $invoicePrecheckConfig = [];
        $isEditQuotation = false;

        return view('sales::quotation.create', compact('clients', 'transaction', 'quotation', 'isQuotationForm', 'taxes', 'establishments', 'countries', 'payment_terms', 'orderStatuses', 'products', 'paymentMethods', 'accounts', 'cost_centers', 'isDuplicate', 'isEditQuotation', 'sellWithModifiersCombos', 'allowSaleWithoutStock', 'invoicePrecheckConfig'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return $this->persistQuotation($request);
    }

    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        return view('sales::show');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        $transaction = $this->findMutableQuotation((int) $id, 'update');
        if ($transaction instanceof \Illuminate\Http\RedirectResponse) {
            return $transaction;
        }

        $clients = Contact::where('business_type', 'customer')->get();
        $taxes = Tax::all();
        $payment_terms = SalesUtile::paymentTerms();
        $paymentMethods = SalesUtile::paymentMethods();
        $orderStatuses = SalesUtile::orderStatuses();
        $accounts = AccountingAccount::forDropdown();
        $cost_centers = AccountingCostCenter::forDropdown();
        $establishments = Establishment::where('is_main', 0)->get();
        $countries = Country::all();

        $quotation = true;
        $isQuotationForm = true;
        $isDuplicate = false;
        $isEditQuotation = true;

        $products = $this->productsForQuotationForm($transaction);

        $sellWithModifiersCombos = WebSellModifiersCombosService::isEnabled();
        $allowSaleWithoutStock = SalesAccess::allowsSaleWithoutStock();
        $invoicePrecheckConfig = [];

        return view('sales::quotation.create', compact('clients', 'transaction', 'quotation', 'isQuotationForm', 'taxes', 'establishments', 'countries', 'payment_terms', 'orderStatuses', 'products', 'paymentMethods', 'accounts', 'cost_centers', 'isDuplicate', 'isEditQuotation', 'sellWithModifiersCombos', 'allowSaleWithoutStock', 'invoicePrecheckConfig'));
    }

    public function update(Request $request, $id)
    {
        $transaction = $this->findMutableQuotation((int) $id, 'update');
        if ($transaction instanceof \Illuminate\Http\RedirectResponse) {
            return $transaction;
        }

        return $this->persistQuotation($request, $transaction);
    }

    public function destroy($id)
    {
        $transaction = $this->findMutableQuotation((int) $id, 'delete');
        if ($transaction instanceof \Illuminate\Http\RedirectResponse) {
            if (request()->ajax() || request()->expectsJson()) {
                return response()->json([
                    'message' => session('error') ?: __('sales::lang.quotation_locked_converted'),
                ], 422);
            }

            return $transaction;
        }

        DB::transaction(function () use ($transaction) {
            TransactionSellLine::where('transaction_id', $transaction->id)->delete();
            $transaction->favorites()->delete();
            $transaction->delete();
        });

        if (request()->ajax() || request()->expectsJson()) {
            return response()->json([
                'message' => __('messages.deleted_successfully'),
            ]);
        }

        return redirect()->route('quotations')->with('success', __('messages.deleted_successfully'));
    }

    private function persistQuotation(Request $request, ?Transaction $existing = null)
    {
        try {
            DB::beginTransaction();

            $invoiced_discount_type = $request->invoice_discount ? $request->invoiced_discount_type : null;
            $toggleCostCenter = Setting::where('key', 'toggleCost_center')->value('value') == 1;
            $costCenterId = ($toggleCostCenter && $request->filled('cost_center'))
                ? (int) $request->cost_center
                : null;
            $main_establishment = Establishment::notMain()->active()->first();
            $establishment_id = $request->filled('storehouse')
                ? (int) $request->storehouse
                : (int) ($main_establishment?->id ?? 0);
            if ($main_establishment && $establishment_id === (int) $main_establishment->id) {
                $establishment_id = (int) $main_establishment->id;
            }
            FranchiseDataAccess::assertCanAccessEstablishment($establishment_id > 0 ? $establishment_id : null);
            $products = $request->input('products');
            if (! is_array($products) || $products === []) {
                DB::rollBack();

                return redirect()->back()->withInput()->with('error', __('sales::lang.select_products'));
            }

            $payload = [
                'type' => 'quotation',
                'invoice_type' => $request->filled('invoice_type') ? $request->invoice_type : null,
                'due_date' => $request->due_date,
                'transaction_date' => $request->transaction_date,
                'contact_id' => $request->client_id,
                'cost_center' => $costCenterId,
                'discount_amount' => $request->invoice_discount,
                'discount_type' => $invoiced_discount_type,
                'total_before_tax' => $request->totalBeforeVat,
                'totalAfterDiscount' => $request->totalAfterDiscount,
                'tax_amount' => $request->totalVat,
                'final_total' => $request->totalAfterVat,
                'description' => $request->invoice_note,
                'notice' => $request->notice,
                'establishment_id' => $establishment_id,
            ];

            if ($existing) {
                $existing->update($payload);
                $transaction = $existing->fresh();
                TransactionSellLine::where('transaction_id', $transaction->id)->delete();
            } else {
                $payload['created_by'] = Auth::user()->id;
                $payload['ref_no'] = SalesUtile::generateReferenceNumber('quotation');
                $payload['status'] = 'draft';
                $transaction = Transaction::create($payload);
            }

            $products = json_decode(json_encode($products));

            foreach ($products as $product) {
                $discount_type = $product->discount ? $product->discount_type : null;
                $mainLine = TransactionSellLine::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $product->products_id,
                    'qyt' => $product->qty,
                    'unit_id' => ! empty($product->unit) ? (int) $product->unit : null,
                    'unit_price_before_discount' => $product->unit_price,
                    'unit_price' => $product->unit_price,
                    'discount_type' => $discount_type,
                    'discount_amount' => $product->discount,
                    'unit_price_inc_tax' => $product->total_after_vat,
                    'tax_id' => $product->tax_vat,
                    'tax_value' => $product->vat_value,
                    'total_before_vat' => $product->total_before_vat,
                ]);

                WebSellModifiersCombosService::persistChildLines(
                    (int) $transaction->id,
                    (int) $mainLine->id,
                    $product
                );
            }

            DB::commit();

            return redirect()->route('quotations')->with(
                'success',
                $existing ? __('messages.updated_successfully') : __('messages.add_successfully')
            );
        } catch (Exception $e) {
            DB::rollBack();
            report($e);

            return redirect()->route('quotations')->with('error', __('messages.something_went_wrong'));
        }
    }

    /**
     * @return Transaction|\Illuminate\Http\RedirectResponse
     */
    private function findMutableQuotation(int $id, string $action)
    {
        $transaction = Transaction::with([
            'sell_lines' => fn ($q) => $q->where('is_show', 1)
                ->where(function ($query) {
                    $query->whereNull('parent_id')
                        ->orWhere('parent_id', '')
                        ->orWhere('parent_id', 0);
                })
                ->orderBy('id'),
            'sell_lines.product.unitTransfers' => fn ($q) => $q->whereNull('unit2'),
            'sell_lines.unitTransfer',
            'sell_lines.childLines.product',
        ])->where('type', 'quotation')->findOrFail($id);

        SalesAccess::authorizeTransaction($transaction, $action);
        FranchiseDataAccess::assertCanAccessEstablishment(
            $transaction->establishment_id ? (int) $transaction->establishment_id : null
        );

        if ($this->quotationIsConverted($transaction)) {
            return redirect()->route('quotations')->with('error', __('sales::lang.quotation_locked_converted'));
        }

        return $transaction;
    }

    private function productsForQuotationForm(?Transaction $transaction = null)
    {
        $products = Product::where([['active', '=', 1], ['for_sell', '=', 1]])
            ->whereIn('type', ['product', 'variable', 'ingredint'])
            ->with(['unitTransfers' => function ($query) {
                $query->whereNull('unit2');
            }])->get();

        if (! $transaction) {
            return $products;
        }

        $missingIds = $transaction->sell_lines
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->diff($products->pluck('id'));

        if ($missingIds->isEmpty()) {
            return $products;
        }

        $extra = Product::whereIn('id', $missingIds->all())
            ->with(['unitTransfers' => function ($query) {
                $query->whereNull('unit2');
            }])->get();

        return $products->concat($extra)->values();
    }

    private function quotationIsConverted(Transaction $transaction): bool
    {
        if (in_array((string) $transaction->po_status, ['completed', 'partial'], true)) {
            return true;
        }

        return Transaction::query()
            ->where('parent_id', $transaction->id)
            ->where('type', 'sell')
            ->exists();
    }
}

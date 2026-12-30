<?php

namespace Modules\Purchases\Http\Controllers;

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
use Modules\General\Models\Tax;
use Modules\General\Models\Transaction;
use Modules\General\Models\TransactionePurchasesLine;
use Modules\General\Utils\ActionUtil;
use Modules\General\Utils\TransactionUtils;
use Modules\Product\Models\Product;
use Modules\Sales\Utils\SalesUtile;

class PurchasesOrderController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index(Request $request)
    {

        $transactionsQuery = Transaction::where('type', 'purchases-order');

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
        $columns = Transaction::getsPOColumns();
        $clients = Contact::where('business_type', 'supplier')->get();
        $page = 'quotations';

        return view('purchases::purchase-order.index', compact('columns', 'page', 'clients', 'transaction'));
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create(Request $request)
    {
        $actionUtil = new ActionUtil;

        $clients = Contact::where('business_type', 'supplier')->get();
        $taxes = Tax::all();
        $payment_terms = SalesUtile::paymentTerms();
        $paymentMethods = SalesUtile::paymentMethods();
        $orderStatuses = SalesUtile::orderStatuses();
        $accounts = AccountingAccount::forDropdown();
        $cost_centers = AccountingCostCenter::forDropdown();
        $establishments = Establishment::where('is_main', 0)->get();
        $countries = Country::all();

        $isPurchaseOrderForm = true;
        $convertingFromPo = false;
        $isDuplicate = false;
        $transaction = null;

        $duplicateFrom = (int) $request->input('duplicate_from', 0);
        $poInputId = (int) $request->input('po_id', 0);

        $purchaseLineRelations = [
            'purchases_lines' => fn ($q) => $q->orderBy('id'),
            'purchases_lines.product.unitTransfers' => fn ($q) => $q->whereNull('unit2'),
        ];

        if ($duplicateFrom > 0) {
            $src = Transaction::with($purchaseLineRelations)->find($duplicateFrom);
            if ($src && $src->type === 'purchases-order') {
                $transaction = $src;
                $isDuplicate = true;
            }
        } elseif ($poInputId > 0) {
            $transaction = Transaction::with($purchaseLineRelations)->find($poInputId);
            if ($poInputId > 0) {

                $actionUtil->saveOrUpdateAction('create_po', 'convert-to-invoice', '#');
            }
        }

        $products = Product::with(['unitTransfers' => function ($query) {
            $query->whereNull('unit2');
        }])->get();

        return view('purchases::purchase-order.create', compact('clients', 'transaction', 'isPurchaseOrderForm', 'convertingFromPo', 'taxes', 'establishments', 'countries', 'payment_terms', 'orderStatuses', 'products', 'paymentMethods', 'accounts', 'cost_centers', 'isDuplicate'));
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        try {
            $transactionUtil = new TransactionUtils;
            DB::beginTransaction();
            $ref_no = SalesUtile::generateReferenceNumber('purchases-order');

            $invoiced_discount_type = $request->invoice_discount ? $request->invoiced_discount_type : null;
            $main_establishment = Establishment::notMain()->active()->first();

            $establishment_id = $request->storehouse;
            if ($request->storehouse == $main_establishment->id) {
                $establishment_id = $main_establishment->id;
            }
            FranchiseDataAccess::assertCanAccessEstablishment((int) $establishment_id);
            $transaction = Transaction::create([
                'type' => 'purchases-order',
                'invoice_type' => $request->filled('invoice_type') ? $request->invoice_type : null,
                'due_date' => $request->due_date,
                'transaction_date' => $request->transaction_date,
                'contact_id' => $request->client_id,
                'cost_center' => $request->filled('cost_center') ? (int) $request->cost_center : null,
                'discount_amount' => $request->invoice_discount,
                'discount_type' => $invoiced_discount_type,
                'total_before_tax' => $request->totalBeforeVat,
                'totalAfterDiscount' => $request->totalAfterDiscount,
                'tax_amount' => $request->totalVat,
                'final_total' => $request->totalAfterVat,
                'created_by' => Auth::user()->id,
                'description' => $request->invoice_note,
                'ref_no' => $ref_no,
                'status' => 'draft',
                'notice' => $request->notice,
                'establishment_id' => $establishment_id,

            ]);

            $products = json_decode(json_encode($request->products));

            foreach ($products as $product) {
                $discount_type = $product->discount ? $product->discount_type : null;
                TransactionePurchasesLine::create([
                    'transaction_id' => $transaction->id,
                    'product_id' => $product->products_id,
                    'qyt' => $product->qty,
                    'unit_id' => $product->unit,
                    'unit_price_before_discount' => $product->unit_price,
                    'unit_price' => $product->unit_price,
                    'discount_type' => $discount_type,
                    'discount_amount' => $product->discount,
                    'unit_price_inc_tax' => $product->total_after_vat,
                    'tax_id' => $product->tax_vat,
                    'tax_value' => $product->vat_value,
                    'total_before_vat' => $product->total_before_vat,
                ]);
            }

            DB::commit();

            return redirect()->route('purchases-order')->with('success', __('messages.add_successfully'));
        } catch (Exception $e) {
            DB::rollBack();

            return redirect()->route('purchases-order')->with('error', __('messages.something_went_wrong'));
        }
    }

    /**
     * Show the specified resource.
     */
    public function show($id)
    {
        return view('purchases::show');
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit($id)
    {
        return view('purchases::edit');
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy($id)
    {
        //
    }
}

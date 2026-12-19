<?php

namespace Modules\Franchise\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Modules\Accounting\Models\AccountingAccount;
use Modules\Establishment\Models\Establishment;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Models\FranchiseSupplyOrder;
use Modules\Zatca\Models\ZatcaSetting;
use Modules\Franchise\Services\FranchiseIdempotency;
use Modules\Franchise\Services\FranchiseSupplyOrderService;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Franchise\Support\FranchiseSupplySettings;
use Modules\Franchise\Support\FranchiseSupplyStatuses;
use Modules\Product\Models\Product;

class FranchiseSupplyOrderController extends Controller
{
    public function __construct(
        private readonly FranchiseSupplyOrderService $orders,
        private readonly FranchiseIdempotency $idempotency,
    ) {}

    public function index(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'show'));

        if (! $request->ajax() && ! $request->wantsJson()) {
            return view('franchise::supply.index', [
                'supplyBoot' => $this->bootPayload(),
            ]);
        }

        $query = FranchiseSupplyOrder::query()
            ->with(['lines', 'company', 'establishment'])
            ->latest('id');

        if (FranchiseDataAccess::isFranchisee()) {
            $query->where('franchise_company_id', (int) auth()->user()->franchise_id);
            FranchiseDataAccess::constrainEstablishmentColumn($query, 'establishment_id');
        } elseif ($request->filled('franchise_company_id')) {
            $query->where('franchise_company_id', (int) $request->franchise_company_id);
        }

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        if ($request->filled('q')) {
            $q = trim((string) $request->q);
            if ($q !== '') {
                $query->where('reference_no', 'like', '%'.$q.'%');
            }
        }

        return response()->json([
            'data' => $query->paginate((int) $request->get('per_page', 20)),
            'settings' => FranchiseSupplySettings::for(
                $request->filled('franchise_company_id')
                    ? (int) $request->franchise_company_id
                    : (FranchiseDataAccess::isFranchisee() ? (int) auth()->user()->franchise_id : null)
            ),
        ]);
    }

    public function create()
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'create'));

        return view('franchise::supply.create', [
            'supplyBoot' => $this->bootPayload(),
        ]);
    }

    public function show(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'show'));

        $order = FranchiseSupplyOrder::with(['lines', 'company', 'establishment'])->findOrFail($id);
        $this->authorizeOrderAccess($order);

        $payload = [
            'data' => $order,
            'parties' => $this->orders->partiesPayload($order),
            'billing' => $this->orders->billingPayload($order),
            'financial' => $this->orders->financialPayload($order),
            'discrepancy' => $this->orders->buildDiscrepancySummary($order->lines),
            'history' => $this->orders->statusHistory($order),
            'settings' => FranchiseSupplySettings::for((int) $order->franchise_company_id),
            'available_actions' => $this->availableActions($order),
        ];

        if ($request->ajax() || $request->wantsJson()) {
            return response()->json($payload);
        }

        return view('franchise::supply.show', [
            'order' => $order,
            'parties' => $payload['parties'],
            'billing' => $payload['billing'],
            'financial' => $payload['financial'],
            'discrepancy' => $payload['discrepancy'],
            'history' => $payload['history'],
            'availableActions' => $payload['available_actions'],
            'supplyBoot' => $this->bootPayload(),
            'autoAction' => $request->query('action'),
        ]);
    }

    public function store(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'create'));

        $data = $request->validate([
            'franchise_company_id' => 'required|exists:franchise_companies,id',
            'establishment_id' => 'required|integer',
            'notes' => 'nullable|string',
            'lines' => 'required|array|min:1',
            'lines.*.product_id' => 'required|integer|exists:product_products,id',
            'lines.*.unit_id' => 'nullable|integer',
            'lines.*.unit_name' => 'nullable|string|max:128',
            'lines.*.requested_qty' => 'required|numeric|gt:0',
            'lines.*.unit_cost' => 'nullable|numeric|min:0',
            'lines.*.tax_rate' => 'nullable|numeric|min:0',
            'lines.*.tax_inclusive' => 'sometimes|boolean',
            'submit' => 'sometimes|boolean',
        ]);

        if (FranchiseDataAccess::isFranchisee()) {
            $data['franchise_company_id'] = (int) auth()->user()->franchise_id;
        }

        return $this->idempotency->run(
            $request,
            'franchise.supply.create',
            function () use ($request, $data) {
                $order = $this->orders->createDraft($data);
                if ($request->boolean('submit')) {
                    $order = $this->orders->submit($order);
                }

                return [201, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_created'),
                    'data' => $order,
                    'redirect' => route('franchise.supply.show', $order->id),
                ]];
            },
            (int) $data['franchise_company_id'],
        );
    }

    public function update(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'update'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        $data = $request->validate([
            'establishment_id' => 'sometimes|integer',
            'notes' => 'nullable|string',
            'lines' => 'sometimes|array|min:1',
            'lines.*.product_id' => 'required_with:lines|integer|exists:product_products,id',
            'lines.*.unit_id' => 'nullable|integer',
            'lines.*.requested_qty' => 'required_with:lines|numeric|gt:0',
            'lines.*.unit_cost' => 'nullable|numeric|min:0',
        ]);

        return $this->idempotency->run(
            $request,
            'franchise.supply.update.'.$order->id,
            function () use ($order, $data) {
                $fresh = $this->orders->updateDraft($order, $data);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_updated'),
                    'data' => $fresh,
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function submit(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'create'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        return $this->idempotency->run(
            $request,
            'franchise.supply.submit.'.$order->id,
            function () use ($order) {
                $fresh = $this->orders->submit($order);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_submitted'),
                    'data' => $fresh,
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function approve(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'update'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        $data = $request->validate([
            'approvals' => 'required|array|min:1',
            'approvals.*.line_id' => 'required|integer',
            'approvals.*.approved_qty' => 'required|numeric|min:0',
            'approvals.*.reason' => 'nullable|string|max:500',
            'invoice_note' => 'nullable|string',
            'additionalNotes' => 'nullable|string',
        ]);

        return $this->idempotency->run(
            $request,
            'franchise.supply.approve.'.$order->id,
            function () use ($order, $data) {
                $fresh = $this->orders->approve($order, $data['approvals'], null, [
                    'invoice_type' => 'due',
                    'invoice_note' => $data['invoice_note'] ?? null,
                    'additionalNotes' => $data['additionalNotes'] ?? null,
                ]);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_approved'),
                    'data' => $fresh,
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function prepare(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'update'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        return $this->idempotency->run(
            $request,
            'franchise.supply.prepare.'.$order->id,
            function () use ($order) {
                $fresh = $this->orders->markPreparing($order);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_preparing'),
                    'data' => $fresh,
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function ship(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'update'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        $data = $request->validate([
            'shipments' => 'required|array|min:1',
            'shipments.*.line_id' => 'required|integer',
            'shipments.*.shipped_qty' => 'required|numeric|min:0',
            'ship_reference' => 'nullable|string|max:128',
            'ship_notes' => 'nullable|string',
            'stock_ref_type' => 'nullable|string|max:64',
            'stock_ref_id' => 'nullable|integer',
        ]);

        return $this->idempotency->run(
            $request,
            'franchise.supply.ship.'.$order->id,
            function () use ($order, $data) {
                $fresh = $this->orders->ship($order, $data['shipments'], [
                    'ship_reference' => $data['ship_reference'] ?? null,
                    'ship_notes' => $data['ship_notes'] ?? null,
                    'stock_ref_type' => $data['stock_ref_type'] ?? null,
                    'stock_ref_id' => $data['stock_ref_id'] ?? null,
                ]);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_shipped'),
                    'data' => $fresh,
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function receive(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'update'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        $data = $request->validate([
            'receipts' => 'required|array|min:1',
            'receipts.*.line_id' => 'required|integer',
            'receipts.*.received_qty' => 'required|numeric|min:0',
            'receipts.*.force_overage' => 'sometimes|boolean',
            'receipts.*.overage_reason' => 'nullable|string|max:500',
        ]);

        return $this->idempotency->run(
            $request,
            'franchise.supply.receive.'.$order->id,
            function () use ($order, $data) {
                $fresh = $this->orders->receive($order, $data['receipts']);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_received'),
                    'data' => $fresh,
                    'discrepancy' => $this->orders->buildDiscrepancySummary($fresh->lines),
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function close(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'update'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        return $this->idempotency->run(
            $request,
            'franchise.supply.close.'.$order->id,
            function () use ($order) {
                $fresh = $this->orders->close($order);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_closed'),
                    'data' => $fresh,
                    'discrepancy' => $this->orders->buildDiscrepancySummary($fresh->lines),
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function cancel(Request $request, $id)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'delete'));

        $order = FranchiseSupplyOrder::findOrFail($id);
        $this->authorizeOrderAccess($order);

        $data = $request->validate([
            'reason' => 'nullable|string|max:500',
        ]);

        return $this->idempotency->run(
            $request,
            'franchise.supply.cancel.'.$order->id,
            function () use ($order, $data) {
                $this->orders->assertDeletable($order);
                $fresh = $this->orders->cancel($order, $data['reason'] ?? null);

                return [200, [
                    'success' => true,
                    'message' => __('franchise::lang.supply_cancelled'),
                    'data' => $fresh,
                ]];
            },
            (int) $order->franchise_company_id,
        );
    }

    public function companies()
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'show'));

        if (FranchiseDataAccess::isFranchisee()) {
            $rows = FranchiseCompanies::query()
                ->where('id', (int) auth()->user()->franchise_id)
                ->get(['id', 'name_ar', 'name_en', 'customer_contact_id', 'supplier_contact_id']);
        } else {
            $rows = FranchiseCompanies::query()
                ->orderBy('id')
                ->get(['id', 'name_ar', 'name_en', 'customer_contact_id', 'supplier_contact_id']);
        }

        return response()->json(['data' => $rows]);
    }

    public function establishments(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'show'));

        $companyId = FranchiseDataAccess::isFranchisee()
            ? (int) auth()->user()->franchise_id
            : (int) $request->get('franchise_company_id', 0);

        if ($companyId <= 0) {
            return response()->json(['data' => []]);
        }

        FranchiseDataAccess::assertCanAccessCompany($companyId);

        $rows = Establishment::withoutGlobalScope('excludeFranchise')
            ->where('franchise_id', $companyId)
            ->where('is_franchise', 1)
            ->orderBy('id')
            ->get(['id', 'name', 'name_en', 'franchise_id', 'code']);

        if (FranchiseDataAccess::isFranchisee()) {
            $allowed = FranchiseDataAccess::allowedEstablishmentIds() ?? [];
            $rows = $rows->filter(fn ($row) => in_array((int) $row->id, $allowed, true))->values();
        }

        return response()->json(['data' => $rows]);
    }

    public function products(Request $request)
    {
        FranchiseAccess::authorize(FranchisePermissions::for('Supply', 'show'));

        $term = trim((string) $request->get('q', ''));

        // Supply catalog = HQ shared sellable products (franchisee may still see granted/own via product scope).
        $query = Product::query()
            ->restrictByFranchise(['product', 'variable'])
            ->with(['unitTransfers', 'tax'])
            ->whereIn('type', ['product', 'variable'])
            ->where('active', 1)
            ->orderBy('name_ar')
            ->limit(40);

        if ($term !== '') {
            $query->where(function ($q) use ($term) {
                $q->where('name_ar', 'like', '%'.$term.'%')
                    ->orWhere('name_en', 'like', '%'.$term.'%')
                    ->orWhere('SKU', 'like', '%'.$term.'%');
            });
        }

        $rows = $query->get(['id', 'name_ar', 'name_en', 'SKU', 'type', 'price', 'cost', 'tax_id']);

        return response()->json([
            'data' => $rows->map(function (Product $p) {
                $units = $p->unitTransfers->map(function ($unit) {
                    return [
                        'id' => $unit->id,
                        'name' => $unit->unit1 ?: ($unit->name_ar ?? $unit->name_en ?? ''),
                        'default' => (bool) $unit->default,
                        'primary' => (bool) $unit->primary,
                    ];
                })->values();

                return [
                    'id' => $p->id,
                    'name_ar' => $p->name_ar,
                    'name_en' => $p->name_en,
                    'SKU' => $p->SKU,
                    'type' => $p->type,
                    'price' => $p->price !== null ? round((float) $p->price, 4) : null,
                    'cost' => $p->cost !== null ? round((float) $p->cost, 4) : null,
                    'default_unit_price' => $p->price !== null && (float) $p->price > 0
                        ? round((float) $p->price, 4)
                        : (($p->cost !== null && (float) $p->cost > 0) ? round((float) $p->cost, 4) : 0.0),
                    'tax_amount' => $p->tax?->amount !== null ? (float) $p->tax->amount : null,
                    'units' => $units,
                ];
            })->values(),
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function bootPayload(): array
    {
        $isFranchisee = FranchiseDataAccess::isFranchisee();

        return [
            'is_franchisee' => $isFranchisee,
            'franchise_id' => $isFranchisee ? (int) auth()->user()->franchise_id : null,
            'can_create' => FranchiseAccess::can(FranchisePermissions::for('Supply', 'create')),
            'can_update' => FranchiseAccess::can(FranchisePermissions::for('Supply', 'update')),
            'can_delete' => FranchiseAccess::can(FranchisePermissions::for('Supply', 'delete')),
            'statuses' => FranchiseSupplyStatuses::all(),
            'cancellable' => FranchiseSupplyStatuses::cancellable(),
            'locale' => app()->getLocale() === 'ar' ? 'ar' : 'en',
            'routes' => [
                'index' => route('franchise.supply.index'),
                'create' => route('franchise.supply.create'),
                'store' => route('franchise.supply.store'),
                'companies' => route('franchise.supply.companies'),
                'establishments' => route('franchise.supply.establishments'),
                'products' => route('franchise.supply.products'),
                'show' => url('/franchise/supply'),
                'submit' => url('/franchise/supply'),
                'approve' => url('/franchise/supply'),
                'prepare' => url('/franchise/supply'),
                'ship' => url('/franchise/supply'),
                'receive' => url('/franchise/supply'),
                'close' => url('/franchise/supply'),
                'cancel' => url('/franchise/supply'),
                'update' => url('/franchise/supply'),
            ],
            'csrf' => csrf_token(),
            'taxes' => \Modules\General\Models\Tax::query()
                ->orderByDesc('default')
                ->orderBy('id')
                ->get(['id', 'name', 'name_en', 'amount', 'default', 'is_tax_group'])
                ->map(fn ($tax) => [
                    'id' => $tax->id,
                    'name' => $tax->name,
                    'name_en' => $tax->name_en,
                    'amount' => $tax->amount !== null ? (float) $tax->amount : 0.0,
                    'default' => (bool) $tax->default,
                    'is_tax_group' => (bool) $tax->is_tax_group,
                ])
                ->values()
                ->all(),
            'currency' => \App\Helpers\CurrencyHelper::get_format_currency(),
            'accounts' => AccountingAccount::forDropdown()->map(function ($account) {
                return [
                    'id' => (int) $account->id,
                    'name_ar' => $account->name_ar,
                    'name_en' => $account->name_en,
                    'account_primary_type' => $account->account_primary_type,
                    'gl_code' => $account->gl_code,
                ];
            })->values()->all(),
            'zatca' => FranchiseDataAccess::isFranchisee()
                ? ZatcaSetting::opsForSellUi()
                : ZatcaSetting::opsForGrantorUi(),
        ];
    }

    private function authorizeOrderAccess(FranchiseSupplyOrder $order): void
    {
        if (FranchiseDataAccess::isFranchisee()) {
            if ((int) auth()->user()->franchise_id !== (int) $order->franchise_company_id) {
                abort(403, __('franchise::lang.franchise_establishment_forbidden'));
            }
            FranchiseDataAccess::assertCanAccessEstablishment((int) $order->establishment_id);
        }
    }

    /**
     * @return list<string>
     */
    private function availableActions(FranchiseSupplyOrder $order): array
    {
        $st = (string) $order->status;
        $isFranchisee = FranchiseDataAccess::isFranchisee();
        $canCreate = FranchiseAccess::can(FranchisePermissions::for('Supply', 'create'));
        $canUpdate = FranchiseAccess::can(FranchisePermissions::for('Supply', 'update'));
        $canDelete = FranchiseAccess::can(FranchisePermissions::for('Supply', 'delete'));
        $acts = [];

        if ($st === FranchiseSupplyStatuses::DRAFT && $canCreate) {
            $acts[] = 'submit';
        }
        if ($st === FranchiseSupplyStatuses::SUBMITTED && ! $isFranchisee && $canUpdate) {
            $acts[] = 'approve';
        }
        if (in_array($st, [FranchiseSupplyStatuses::APPROVED, FranchiseSupplyStatuses::PARTIALLY_APPROVED], true) && ! $isFranchisee && $canUpdate) {
            $acts[] = 'prepare';
            $acts[] = 'ship';
        }
        if ($st === FranchiseSupplyStatuses::PREPARING && ! $isFranchisee && $canUpdate) {
            $acts[] = 'ship';
        }
        if (in_array($st, [FranchiseSupplyStatuses::SHIPPED, FranchiseSupplyStatuses::PARTIALLY_RECEIVED], true) && $canUpdate) {
            $acts[] = 'receive';
        }
        if (in_array($st, [FranchiseSupplyStatuses::RECEIVED, FranchiseSupplyStatuses::PARTIALLY_RECEIVED], true) && ! $isFranchisee && $canUpdate) {
            $acts[] = 'close';
        }
        if (in_array($st, FranchiseSupplyStatuses::cancellable(), true) && $canDelete) {
            $acts[] = 'cancel';
        }

        return $acts;
    }
}

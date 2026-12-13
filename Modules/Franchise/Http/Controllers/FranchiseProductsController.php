<?php

namespace Modules\Franchise\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Modules\Franchise\Models\FranchiseCompanies;
use Modules\Franchise\Services\FranchiseAuditLogger;
use Modules\Franchise\Services\FranchiseIdempotency;
use Modules\Franchise\Services\FranchisePermissionSyncService;
use Modules\Franchise\Support\FranchiseAuditEvents;
use Modules\Franchise\Support\FranchiseAccess;
use Modules\Franchise\Support\FranchiseDataAccess;
use Modules\Franchise\Support\FranchisePendingApprovals;
use Modules\Franchise\Support\FranchisePermissions;
use Modules\Product\Models\AttributeClass;
use Modules\Product\Models\Category;
use Modules\Product\Models\ModifierClass;
use Modules\Product\Models\Product;

class FranchiseProductsController extends Controller
{
    public function index()
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $franchises = FranchiseCompanies::all();

        $categories = Category::with(['subcategories' => function ($q) {
            $q->where('active', 1)->with(['products' => function ($p) {
                $p->whereIn('type', ['product', 'variable'])
                    ->where('active', 1)
                    ->whereNull('franchise_id');
            }]);
        }])->where('active', 1)->get();

        $ingredients = Product::where('type', 'ingredint')
            ->where('active', 1)
            ->whereNull('franchise_id')
            ->get();

        $modifierClasses = ModifierClass::with(['children' => function ($q) {
            $q->where('active', 1)->whereNull('franchise_id');
        }])->where('active', 1)->whereNull('franchise_id')->get();

        $attributeClasses = AttributeClass::with(['children' => function ($q) {
            $q->where('active', 1)->whereNull('franchise_id');
        }])->where('active', 1)->whereNull('franchise_id')->get();

        $pendingByFranchise = FranchisePendingApprovals::countsByFranchise();
        $pendingTotal = FranchisePendingApprovals::total();
        $canManageMenus = FranchiseAccess::can(FranchisePermissions::for('Menus', 'show'));

        return view('franchise::products.manage', compact(
            'franchises',
            'categories',
            'ingredients',
            'modifierClasses',
            'attributeClasses',
            'pendingByFranchise',
            'pendingTotal',
            'canManageMenus',
        ));
    }

    public function getFranchiseProducts($id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $permissions = DB::table('franchise_product_permissions')
            ->where('franchise_id', $id)
            ->get();

        $ingredientIds = $permissions
            ->filter(fn ($row) => \App\Helpers\FranchiseProductCatalog::isIngredientType((string) $row->permitted_type))
            ->pluck('permitted_id')
            ->unique()
            ->values()
            ->toArray();

        $data = [
            'product' => $permissions->where('permitted_type', 'product')->pluck('permitted_id')->toArray(),
            'ingredient' => $ingredientIds,
            'modifier' => $permissions->where('permitted_type', 'modifier')->pluck('permitted_id')->toArray(),
            'attribute' => $permissions->where('permitted_type', 'attribute')->pluck('permitted_id')->toArray(),
        ];

        return response()->json($data);
    }

    public function getPermissions($id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $permissions = DB::table('franchise_product_permissions')
            ->where('franchise_id', $id)
            ->get()
            ->groupBy('permitted_type')
            ->map(function ($items) {
                return $items->pluck('permitted_id');
            });

        return response()->json($permissions);
    }

    public function update(Request $request)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $request->validate([
            'franchise_id' => 'required|exists:franchise_companies,id',
            'permissions' => 'nullable|array',
            'permissions.*.id' => 'required_with:permissions|integer',
            'permissions.*.type' => 'required_with:permissions|string',
        ]);

        $franchiseId = (int) $request->franchise_id;
        $idempotency = app(FranchiseIdempotency::class);

        return $idempotency->run(
            $request,
            'franchise.product_permissions.sync',
            function () use ($request, $franchiseId, $idempotency) {
                $result = app(FranchisePermissionSyncService::class)->syncProductPermissions(
                    $franchiseId,
                    $request->input('permissions', []),
                    $idempotency->resolveKey($request),
                );

                return [200, [
                    'message' => 'تم حفظ جميع الصلاحيات بنجاح',
                    'added' => $result['added'],
                    'removed' => $result['removed'],
                    'unchanged' => $result['unchanged'],
                ]];
            },
            $franchiseId,
        );
    }

    public function getPendingProducts($id)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');
        $products = Product::with('category')
            ->where('franchise_id', $id)
            ->where('status', 'pending')
            ->select('id', 'name_ar', 'name_en', 'price', 'image', 'SKU', 'category_id')
            ->get();

        return response()->json($products);
    }

    public function handleApprovalAction(Request $request)
    {
        FranchiseDataAccess::assertGrantor(null, 'franchise::lang.fee_grantor_only');

        $request->validate([
            'product_id' => 'required|exists:product_products,id',
            'status' => 'required|in:approve,reject',
            'reason' => 'nullable|string',
        ]);

        $idempotency = app(FranchiseIdempotency::class);
        $product = Product::findOrFail($request->product_id);

        return $idempotency->run(
            $request,
            'franchise.product.approval',
            function () use ($request, $product, $idempotency) {
                $before = [
                    'status' => $product->status,
                    'active' => (int) $product->active,
                    'rejection_reason' => $product->rejection_reason,
                ];

                if ($request->status == 'approve') {
                    // Already approved with same outcome — idempotent no-op
                    if ($product->status === 'approved' && (int) $product->active === 1) {
                        return [200, [
                            'success' => true,
                            'message' => 'تم قبول المنتج وتفعيله بنجاح',
                            'replay' => true,
                        ]];
                    }

                    $product->update([
                        'status' => 'approved',
                        'active' => 1,
                        'rejection_reason' => null,
                    ]);

                    app(FranchiseAuditLogger::class)->record(
                        entityType: 'product_products',
                        event: FranchiseAuditEvents::APPROVED,
                        entityId: $product->id,
                        oldValues: $before,
                        newValues: [
                            'status' => 'approved',
                            'active' => 1,
                            'rejection_reason' => null,
                        ],
                        franchiseId: $product->franchise_id ? (int) $product->franchise_id : null,
                        idempotencyKey: $idempotency->resolveKey($request),
                    );

                    return [200, [
                        'success' => true,
                        'message' => 'تم قبول المنتج وتفعيله بنجاح',
                    ]];
                }

                if ($product->status === 'rejected' && (int) $product->active === 0
                    && (string) $product->rejection_reason === (string) $request->reason) {
                    return [200, [
                        'success' => true,
                        'message' => 'تم رفض المنتج وإبلاغ الفرع',
                        'replay' => true,
                    ]];
                }

                $product->update([
                    'status' => 'rejected',
                    'active' => 0,
                    'rejection_reason' => $request->reason,
                ]);

                app(FranchiseAuditLogger::class)->record(
                    entityType: 'product_products',
                    event: FranchiseAuditEvents::REJECTED,
                    entityId: $product->id,
                    oldValues: $before,
                    newValues: [
                        'status' => 'rejected',
                        'active' => 0,
                        'rejection_reason' => $request->reason,
                    ],
                    franchiseId: $product->franchise_id ? (int) $product->franchise_id : null,
                    idempotencyKey: $idempotency->resolveKey($request),
                );

                return [200, [
                    'success' => true,
                    'message' => 'تم رفض المنتج وإبلاغ الفرع',
                ]];
            },
            $product->franchise_id ? (int) $product->franchise_id : null,
        );
    }
}

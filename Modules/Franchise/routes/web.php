<?php

use Illuminate\Support\Facades\Route;
use Modules\Franchise\Http\Controllers\FranchiseBranchController;
use Modules\Franchise\Http\Controllers\FranchiseCompanyController;
use Modules\Franchise\Http\Controllers\FranchiseContractController;
use Modules\Franchise\Http\Controllers\FranchiseCustomMenuController;
use Modules\Franchise\Http\Controllers\FranchiseProductsController;
use Modules\Franchise\Http\Controllers\FranchiseFeeController;
use Modules\Franchise\Http\Controllers\FranchiseSupplyOrderController;
use Modules\Franchise\Http\Controllers\FranchiseOpsVisitController;
use Modules\Franchise\Http\Controllers\FranchiseReportController;
use Modules\Franchise\Http\Controllers\FranchiseVisitController;
use Modules\Franchise\Support\FranchisePermissions;
use Stancl\Tenancy\Middleware\InitializeTenancyByDomain;
use Stancl\Tenancy\Middleware\PreventAccessFromCentralDomains;

Route::middleware([
    'web',
    InitializeTenancyByDomain::class,
    PreventAccessFromCentralDomains::class,
])->group(function () {

    Route::middleware(['auth'])->prefix('franchise')->name('franchise.')->group(function () {
        $perm = fn (string ...$names) => 'dashboard.perm:'.implode(',', $names);

        Route::post('contracts/{id}/extend', [FranchiseContractController::class, 'extend'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'update')))
            ->name('franchise.contracts.extend');
        Route::get('contracts/{id}/extension-history', [FranchiseContractController::class, 'getExtensionHistory'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'show')))
            ->name('franchise.contracts.extend-history');

        Route::get('products/pending/{id}', [FranchiseProductsController::class, 'getPendingProducts'])
            ->middleware($perm(...FranchisePermissions::for('Products', 'show')));

        Route::post('products/approve-action', [FranchiseProductsController::class, 'handleApprovalAction'])
            ->middleware($perm(...FranchisePermissions::for('Products', 'update')))
            ->name('approve-action');
        Route::get('branches', [FranchiseBranchController::class, 'index'])
            ->middleware($perm(...FranchisePermissions::for('Branches', 'show')))
            ->name('branches.index');
        Route::get('branches/create', [FranchiseBranchController::class, 'create'])
            ->middleware($perm(...FranchisePermissions::for('Branches', 'create')))
            ->name('branches.create');
        Route::post('branches', [FranchiseBranchController::class, 'store'])
            ->middleware($perm(...FranchisePermissions::for('Branches', 'create')))
            ->name('branches.store');
        Route::get('branches/{id}/edit', [FranchiseBranchController::class, 'edit'])
            ->middleware($perm(...FranchisePermissions::for('Branches', 'update')))
            ->name('branches.edit');
        Route::put('branches/{id}', [FranchiseBranchController::class, 'update'])
            ->middleware($perm(...FranchisePermissions::for('Branches', 'update')))
            ->name('branches.update');
        Route::delete('branches/{id}', [FranchiseBranchController::class, 'destroy'])
            ->middleware($perm(...FranchisePermissions::for('Branches', 'delete')))
            ->name('branches.destroy');

        Route::get('products-management', [FranchiseProductsController::class, 'index'])
            ->middleware($perm(...FranchisePermissions::for('Products', 'show')))
            ->name('products.index');
        Route::get('products/permissions/{id}', [FranchiseProductsController::class, 'getFranchiseProducts'])
            ->middleware($perm(...FranchisePermissions::for('Products', 'show')))
            ->name('products.permissions');
        Route::post('products/update', [FranchiseProductsController::class, 'update'])
            ->middleware($perm(...FranchisePermissions::for('Products', 'update')))
            ->name('products.update');

        Route::prefix('/custom-menus')->group(function () use ($perm) {
            Route::get('/', [FranchiseCustomMenuController::class, 'index'])
                ->middleware($perm(...FranchisePermissions::for('Menus', 'show')))
                ->name('franchise.custom_menus.index');
            Route::get('/get-data/{id}', [FranchiseCustomMenuController::class, 'getFranchiseData'])
                ->middleware($perm(...FranchisePermissions::for('Menus', 'show')));
            Route::post('/update', [FranchiseCustomMenuController::class, 'update'])
                ->middleware($perm(...FranchisePermissions::for('Menus', 'update')))
                ->name('custom_menus.update');
        });

        Route::prefix('supply')->name('supply.')->group(function () use ($perm) {
            Route::get('/', [FranchiseSupplyOrderController::class, 'index'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'show')))
                ->name('index');
            Route::get('/create', [FranchiseSupplyOrderController::class, 'create'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'create')))
                ->name('create');
            Route::get('/companies', [FranchiseSupplyOrderController::class, 'companies'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'show')))
                ->name('companies');
            Route::get('/establishments', [FranchiseSupplyOrderController::class, 'establishments'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'show')))
                ->name('establishments');
            Route::get('/products', [FranchiseSupplyOrderController::class, 'products'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'show')))
                ->name('products');
            Route::post('/', [FranchiseSupplyOrderController::class, 'store'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'create')))
                ->name('store');
            Route::get('/{id}', [FranchiseSupplyOrderController::class, 'show'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'show')))
                ->name('show');
            Route::put('/{id}', [FranchiseSupplyOrderController::class, 'update'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'update')))
                ->name('update');
            Route::post('/{id}/submit', [FranchiseSupplyOrderController::class, 'submit'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'create')))
                ->name('submit');
            Route::post('/{id}/approve', [FranchiseSupplyOrderController::class, 'approve'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'update')))
                ->name('approve');
            Route::post('/{id}/prepare', [FranchiseSupplyOrderController::class, 'prepare'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'update')))
                ->name('prepare');
            Route::post('/{id}/ship', [FranchiseSupplyOrderController::class, 'ship'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'update')))
                ->name('ship');
            Route::post('/{id}/receive', [FranchiseSupplyOrderController::class, 'receive'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'update')))
                ->name('receive');
            Route::post('/{id}/close', [FranchiseSupplyOrderController::class, 'close'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'update')))
                ->name('close');
            Route::post('/{id}/cancel', [FranchiseSupplyOrderController::class, 'cancel'])
                ->middleware($perm(...FranchisePermissions::for('Supply', 'delete')))
                ->name('cancel');
        });

        Route::prefix('visits')->name('visits.')->group(function () use ($perm) {
            Route::get('/', [FranchiseVisitController::class, 'index'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'show')))
                ->name('index');
            Route::get('/create', [FranchiseVisitController::class, 'create'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'create')))
                ->name('create');
            Route::get('/establishments', [FranchiseVisitController::class, 'establishments'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'show')))
                ->name('establishments');
            Route::post('/', [FranchiseVisitController::class, 'store'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'create')))
                ->name('store');
            Route::get('/{id}/edit', [FranchiseVisitController::class, 'edit'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->name('edit');
            Route::put('/{id}', [FranchiseVisitController::class, 'update'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->name('update');
            Route::post('/{id}/custom-lists', [FranchiseVisitController::class, 'storeCustomList'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->name('custom-lists.store');
            Route::post('/{id}/custom-lists/apply', [FranchiseVisitController::class, 'applyCustomList'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->name('custom-lists.apply');
            Route::post('/{id}/custom-lists/{listId}/items', [FranchiseVisitController::class, 'storeCustomItem'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->where('listId', '[A-Za-z][A-Za-z0-9_]*')
                ->name('custom-items.store');
            Route::delete('/{id}/custom-lists/{listId}', [FranchiseVisitController::class, 'destroyCustomList'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->where('listId', 'c[0-9]+')
                ->name('custom-lists.destroy');
            Route::delete('/{id}/custom-items/{itemKey}', [FranchiseVisitController::class, 'destroyCustomItem'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->where('itemKey', 'c[0-9]+i[0-9]+')
                ->name('custom-items.destroy');
            Route::get('/{id}', [FranchiseVisitController::class, 'show'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'show')))
                ->name('show');
            Route::post('/{id}/approve', [FranchiseVisitController::class, 'approve'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'update')))
                ->name('approve');
            Route::delete('/{id}', [FranchiseVisitController::class, 'destroy'])
                ->middleware($perm(...FranchisePermissions::for('Visits', 'delete')))
                ->name('destroy');
        });

        Route::prefix('ops-visits')->name('ops-visits.')->group(function () use ($perm) {
            $show = $perm(...FranchisePermissions::for('OpsVisits', 'show'));
            Route::get('/', [FranchiseOpsVisitController::class, 'index'])->middleware($show)->name('index');
            Route::get('/create', [FranchiseOpsVisitController::class, 'create'])->middleware($show)->name('create');
            Route::get('/establishments', [FranchiseOpsVisitController::class, 'establishments'])->middleware($show)->name('establishments');
            Route::get('/employees', [FranchiseOpsVisitController::class, 'employees'])->middleware($show)->name('employees');
            Route::post('/', [FranchiseOpsVisitController::class, 'store'])->middleware($show)->name('store');
            Route::post('/assign', [FranchiseOpsVisitController::class, 'assign'])
                ->middleware($perm(...FranchisePermissions::for('OpsVisits', 'update')))
                ->name('assign');
            Route::delete('/assign/{id}', [FranchiseOpsVisitController::class, 'unassign'])
                ->middleware($perm(...FranchisePermissions::for('OpsVisits', 'update')))
                ->name('unassign');
            Route::get('/{id}/edit', [FranchiseOpsVisitController::class, 'edit'])->middleware($show)->name('edit');
            Route::put('/{id}', [FranchiseOpsVisitController::class, 'update'])->middleware($show)->name('update');
            Route::post('/{id}/custom-lists', [FranchiseOpsVisitController::class, 'storeCustomList'])->middleware($show)->name('custom-lists.store');
            Route::post('/{id}/custom-lists/apply', [FranchiseOpsVisitController::class, 'applyCustomList'])->middleware($show)->name('custom-lists.apply');
            Route::post('/{id}/custom-lists/{listId}/items', [FranchiseOpsVisitController::class, 'storeCustomItem'])
                ->middleware($show)
                ->where('listId', '[A-Za-z][A-Za-z0-9_]*')
                ->name('custom-items.store');
            Route::delete('/{id}/custom-lists/{listId}', [FranchiseOpsVisitController::class, 'destroyCustomList'])
                ->middleware($show)
                ->where('listId', 'c[0-9]+')
                ->name('custom-lists.destroy');
            Route::delete('/{id}/custom-items/{itemKey}', [FranchiseOpsVisitController::class, 'destroyCustomItem'])
                ->middleware($show)
                ->where('itemKey', 'c[0-9]+i[0-9]+')
                ->name('custom-items.destroy');
            Route::get('/{id}', [FranchiseOpsVisitController::class, 'show'])->middleware($show)->name('show');
            Route::post('/{id}/approve', [FranchiseOpsVisitController::class, 'approve'])->middleware($show)->name('approve');
            Route::delete('/{id}', [FranchiseOpsVisitController::class, 'destroy'])->middleware($show)->name('destroy');
        });

        Route::prefix('reports')->name('reports.')->group(function () use ($perm) {
            Route::get('/', [FranchiseReportController::class, 'index'])
                ->middleware($perm(...FranchisePermissions::for('Reports', 'show')))
                ->name('index');
            Route::post('/track', [FranchiseReportController::class, 'track'])
                ->middleware($perm(...FranchisePermissions::for('Reports', 'show')))
                ->name('track');
            Route::get('/{report}', [FranchiseReportController::class, 'show'])
                ->middleware($perm(...FranchisePermissions::for('Reports', 'show')))
                ->where('report', 'sales|royalty|outstanding-fees|franchisee-performance|branch-comparison|contracts-expiry|sales-growth|profitability')
                ->name('show');
        });

        Route::prefix('fees')->name('fees.')->group(function () use ($perm) {
            Route::get('/', [FranchiseFeeController::class, 'index'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'show')))
                ->name('index');
            Route::get('/accruals/{id}', [FranchiseFeeController::class, 'showAccrual'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'show')))
                ->name('accruals.show');
            Route::post('/rules', [FranchiseFeeController::class, 'storeRule'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'create')))
                ->name('rules.store');
            Route::put('/rules/{id}', [FranchiseFeeController::class, 'updateRule'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'update')))
                ->name('rules.update');
            Route::post('/calculate', [FranchiseFeeController::class, 'calculate'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'create')))
                ->name('calculate');
            Route::post('/accruals/{id}/submit', [FranchiseFeeController::class, 'submit'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'update')))
                ->name('submit');
            Route::post('/accruals/{id}/approve', [FranchiseFeeController::class, 'approve'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'update')))
                ->name('approve');
            Route::post('/accruals/{id}/cancel', [FranchiseFeeController::class, 'cancel'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'delete')))
                ->name('cancel');
            Route::post('/accruals/{id}/adjust', [FranchiseFeeController::class, 'adjust'])
                ->middleware($perm(...FranchisePermissions::for('Fees', 'update')))
                ->name('adjust');
        });

        Route::get('companies', [FranchiseCompanyController::class, 'index'])
            ->middleware($perm(...FranchisePermissions::menuShowAny()))
            ->name('companies.index');
        Route::get('companies/create', [FranchiseCompanyController::class, 'create'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'create')))
            ->name('companies.create');
        Route::post('companies', [FranchiseCompanyController::class, 'store'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'create')))
            ->name('companies.store');
        Route::get('companies/{company}/edit', [FranchiseCompanyController::class, 'edit'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'update')))
            ->name('companies.edit');
        Route::get('companies/{company}', [FranchiseCompanyController::class, 'show'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'show')))
            ->name('companies.show');
        Route::put('companies/{company}', [FranchiseCompanyController::class, 'update'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'update')))
            ->name('companies.update');
        Route::patch('companies/{company}', [FranchiseCompanyController::class, 'update'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'update')));
        Route::delete('companies/{company}', [FranchiseCompanyController::class, 'destroy'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'delete')))
            ->name('companies.destroy');

        Route::get('companies/{company}/contracts/create', [FranchiseContractController::class, 'create'])
            ->middleware($perm(...FranchisePermissions::for('Companies', 'create')))
            ->name('contracts.create');

        Route::prefix('contracts')->name('contracts.')->group(function () use ($perm) {
            Route::post('/store', [FranchiseContractController::class, 'store'])
                ->middleware($perm(...FranchisePermissions::for('Companies', 'create')))
                ->name('store');
            Route::delete('/{id}', [FranchiseContractController::class, 'destroy'])
                ->middleware($perm(...FranchisePermissions::for('Companies', 'delete')))
                ->name('destroy');

            Route::get('/{id}/edit', [FranchiseContractController::class, 'edit'])
                ->middleware($perm(...FranchisePermissions::for('Companies', 'update')))
                ->name('edit');
            Route::put('/{id}', [FranchiseContractController::class, 'update'])
                ->middleware($perm(...FranchisePermissions::for('Companies', 'update')))
                ->name('update');
        });
    });
});

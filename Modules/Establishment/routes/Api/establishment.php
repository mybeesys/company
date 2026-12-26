<?php

use Illuminate\Support\Facades\Route;
use Modules\Establishment\Http\Controllers\Api\CashierOrderSettingsApiController;
use Modules\Establishment\Http\Controllers\Api\EstablishmentController;

// Route::controller(EstablishmentController::class)->middleware(['auth-central'])->group(function () {
//     Route::get('/establishments', 'index');
// });

Route::controller(EstablishmentController::class)->group(function () {
    Route::get('/establishments', 'index');
    Route::post('/devices', 'devices');
    Route::post('/assignDeviceToken', 'assignDeviceToken');
});

Route::controller(CashierOrderSettingsApiController::class)->group(function () {
    Route::get('/cashier-order-settings', 'show');
    Route::get('/cashier-orders/search', 'search');
});

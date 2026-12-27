<?php

use Illuminate\Support\Facades\Route;
use Modules\Establishment\Http\Controllers\Api\CashierOrderSettingsApiController;
use Modules\Establishment\Http\Controllers\Api\EstablishmentController;
use Modules\Establishment\Http\Controllers\Api\PosSettingsApiController;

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
    Route::post('/cashier-order-settings/save', 'update');
    Route::patch('/cashier-order-settings/save', 'update');
    Route::get('/cashier-orders/search', 'search');
});

Route::controller(PosSettingsApiController::class)->group(function () {
    Route::get('/pos-settings', 'show');
    Route::post('/pos-day/open', 'open');
    Route::post('/pos-day/close', 'close');
});

<?php

use Illuminate\Support\Facades\Route;

/*
 *--------------------------------------------------------------------------
 * API Routes
 *--------------------------------------------------------------------------
 *
 * Franchise API resource is intentionally disabled (stub controllers only).
 * Use the authenticated web franchise hub under /franchise/* instead.
 *
*/

Route::middleware(['auth:sanctum'])->prefix('v1')->group(function () {
    Route::any('franchise/{any?}', function () {
        return response()->json([
            'message' => 'Franchise API is not available. Use the dashboard franchise module.',
        ], 404);
    })->where('any', '.*');
});

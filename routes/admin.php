<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use Reseller\AdminController;

// /api/admin/extensions/reseller, for administrators only.
Route::whereNumber('id')->group(function (): void {
    Route::get('/', [AdminController::class, 'overview']);
    Route::get('/people', [AdminController::class, 'people']);
    Route::get('/addresses', [AdminController::class, 'addresses']);
    Route::get('/extensions', [AdminController::class, 'extensions']);
    Route::get('/sellers/{id}', [AdminController::class, 'seller']);
    Route::middleware(RequireSessionAuthentication::class)->group(function (): void {
        Route::post('/sellers', [AdminController::class, 'give']);
        Route::put('/sellers/{id}', [AdminController::class, 'change']);
        Route::post('/sellers/{id}/state', [AdminController::class, 'state']);
        Route::put('/sellers/{id}/servers/{sold}', [AdminController::class, 'hold'])->whereNumber('sold');
        Route::put('/sellers/{id}/domain', [AdminController::class, 'approve']);
        Route::delete('/sellers/{id}', [AdminController::class, 'end']);
        Route::put('/options', [AdminController::class, 'save']);
    });
});

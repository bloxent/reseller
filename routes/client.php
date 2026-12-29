<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Pterodactyl\Http\Middleware\Api\Admin\RequireSessionAuthentication;
use Pterodactyl\Http\Middleware\Api\Client\Server\AuthenticateServerParameterAccess;
use Pterodactyl\Http\Middleware\RequireTwoFactorAuthentication;
use Reseller\Address;
use Reseller\SellerController;

// /api/client/extensions/reseller. Every one of these looks up the seller by who asks.
Route::get('/role', [SellerController::class, 'role']);
Route::get('/help', [SellerController::class, 'help']);
Route::get('/', [SellerController::class, 'front']);
Route::get('/use', [SellerController::class, 'use']);
Route::get('/log', [SellerController::class, 'log']);
Route::get('/messages', [SellerController::class, 'messages']);
Route::middleware(RequireSessionAuthentication::class)->whereNumber('id')->group(function (): void {
    Route::post('/people', [SellerController::class, 'invite']);
    Route::post('/invitations/{id}/again', [SellerController::class, 'remind']);
    Route::delete('/invitations/{id}', [SellerController::class, 'withdraw']);
    Route::post('/people/{id}/again', [SellerController::class, 'again']);
    Route::put('/people/{id}', [SellerController::class, 'note']);
    Route::delete('/people/{id}', [SellerController::class, 'remove']);
    Route::post('/servers', [SellerController::class, 'make']);
    Route::put('/servers/{id}', [SellerController::class, 'change']);
    Route::post('/servers/{id}/pause', [SellerController::class, 'pause']);
    Route::post('/servers/{id}/open', [SellerController::class, 'open']);
    Route::delete('/servers/{id}', [SellerController::class, 'delete']);
    Route::post('/plans', [SellerController::class, 'plan']);
    Route::put('/plans/{id}', [SellerController::class, 'plan']);
    Route::delete('/plans/{id}', [SellerController::class, 'dropPlan']);
    Route::put('/look', [SellerController::class, 'look']);
    Route::post('/look/picture', [SellerController::class, 'picture']);
    Route::post('/look/letter', [SellerController::class, 'letter']);
    Route::put('/domain', [SellerController::class, 'domain']);
    Route::post('/domain/look', [SellerController::class, 'lookAtDomain']);
    Route::delete('/domain', [SellerController::class, 'dropDomain']);
    Route::post('/messages', [SellerController::class, 'write']);
    Route::delete('/messages/{id}', [SellerController::class, 'dropMessage']);
});

// The web server of the owner asks here before it gets a certificate, without signing in. Only yes or no: whose address it is stands nowhere.
// It lies below /api on purpose. For any other path the panel answers 200 with its page when nobody has that route, and with this extension switched
// off the web server would take that for a yes to every name in the world.
// No limit either: all names come through the one address of the web server, and strangers would use it up for the names that are good. An answer costs
// one look into an index.
Route::get('/ask', static function (Request $request): Response {
    $name = $request->query('domain');

    return new Response('', is_string($name) && Address::known($name) ? 200 : 404, ['Cache-Control' => 'no-store']);
})->withoutMiddleware(['api', RequireTwoFactorAuthentication::class, 'client-api', 'throttle:api.client', AuthenticateServerParameterAccess::class]);

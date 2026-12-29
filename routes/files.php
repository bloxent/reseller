<?php

declare(strict_types=1);

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Route;
use Reseller\Address;
use Reseller\Pictures;

// /look-files, for everybody: the sign-in page needs the logo before anybody is signed in. Without a session, like the public files of the panel
// itself: a cookie beside "public, immutable" would be kept by a proxy and handed to everybody.
Route::withoutMiddleware(['web', 'auth.session'])->group(static function (): void {
    Route::get('/hello', static function (Request $request): Response {
        $word = $request->query('word');

        // Proves to ourselves that this address opens this panel.
        return new Response(is_string($word) && preg_match('/^[a-f0-9]{16}$/D', $word) === 1 ? Address::answer(strtolower($request->getHost()), $word) : '', 200, ['Content-Type' => 'text/plain', 'Cache-Control' => 'no-store']);
    });
    Route::get('/{id}', Pictures::class)->where('id', '[a-f0-9]{40}');
});

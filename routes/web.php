<?php

declare(strict_types=1);

use Core45\IngPay\Http\Controllers\IngPayReturnController;
use Core45\IngPay\Http\Controllers\IngPaySelectController;
use Core45\IngPay\Http\Controllers\IngPayWebhookController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| ING Pay routes
|--------------------------------------------------------------------------
|
| Middleware is the trap here, not the path, and it runs in both directions.
| loadRoutesFrom() registers routes with NO middleware group at all.
|
| Registered unconditionally, never behind config('ingpay.enabled'): with
| route:cache, flipping the flag on in production would not add the webhook route,
| and payments would initiate but never confirm. The METHOD is gated instead, via
| the registry's `active` flag.
|
*/

// The webhook is server-to-server and signature-authenticated. Bare-loaded, so it
// never reaches ValidateCsrfToken — no `api/` prefix and no exemption needed. Do not
// add the `web` group here: it would demand a CSRF token ING has no way to send.
//
// Keep this URI in sync with the `ingpay.webhook_path` config default.
Route::post('payment/ingpay/webhook', IngPayWebhookController::class)->name('ingpay.webhook');

// Everything the customer's browser touches needs `web` explicitly. The selection page
// posts a form (CSRF token) and the flow relies on the session; without this group
// there is no session, no cookie and no token, and both break silently.
Route::middleware('web')->group(function (): void {
    Route::get('payment/ingpay/select/{order}', [IngPaySelectController::class, 'show'])->name('ingpay.select');
    Route::post('payment/ingpay/select/{order}', [IngPaySelectController::class, 'submit'])->name('ingpay.select.submit');
    Route::get('payment/ingpay/success', [IngPayReturnController::class, 'success'])->name('ingpay.return.success');
    Route::get('payment/ingpay/cancel', [IngPayReturnController::class, 'cancel'])->name('ingpay.return.cancel');
});

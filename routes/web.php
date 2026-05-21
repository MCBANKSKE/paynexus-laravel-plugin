<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use PayNexus\Http\Controllers\PaymentPageController;
use PayNexus\Http\Controllers\WebhookController;

$prefix = config('paynexus.payment_page.route_prefix', 'paynexus');

// Webhook endpoint (no CSRF)
Route::post("{$prefix}/webhook", [WebhookController::class, 'handle'])
    ->middleware('api')
    ->name('paynexus.webhook');

// Payment page routes (optional)
if (config('paynexus.payment_page.enabled', true)) {
    Route::prefix($prefix)->name('paynexus.')->middleware('web')->group(function () {
        Route::get('/pay', [PaymentPageController::class, 'show'])->name('pay');
        Route::post('/pay/initiate', [PaymentPageController::class, 'initiate'])->name('pay.initiate');
        Route::get('/pay/status', [PaymentPageController::class, 'status'])->name('pay.status');
    });
}

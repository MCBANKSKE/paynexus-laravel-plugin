<?php

use Illuminate\Support\Facades\Route;
use PayNexus\Http\Controllers\WebhookController;

$path = config('paynexus.webhook.path', '/paynexus/webhook');

Route::post($path, [WebhookController::class, 'handle'])
    ->middleware('paynexus.webhook')
    ->withoutMiddleware([\Illuminate\Foundation\Http\Middleware\VerifyCsrfToken::class])
    ->name('paynexus.webhook');

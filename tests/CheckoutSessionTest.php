<?php

namespace PayNexus\Tests;

use Illuminate\Support\Facades\Http;
use PayNexus\Facades\PayNexus;
use PayNexus\Models\PaynexusCheckoutSession;

it('can create a checkout session', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                'id' => 1,
                'session_id' => 'sess_123',
                'reference' => 'REF-001',
                'status' => 'active',
                'amount' => 2500.00,
                'currency' => 'KES',
                'checkout_url' => 'https://paynexus.co.ke/checkout/sess_123',
                'customer_email' => 'customer@example.com',
                'expires_at' => now()->addHours(2)->toIso8601String(),
            ],
        ]),
    ]);

    $result = PayNexus::createCheckoutSession([
        'amount' => 2500.00,
        'customer_email' => 'customer@example.com',
        'success_url' => 'https://yourapp.com/success',
        'cancel_url' => 'https://yourapp.com/cancel',
    ]);

    expect($result['success'])->toBeTrue();
    expect($result['data']['session_id'])->toBe('sess_123');
    expect($result['data']['checkout_url'])->toContain('paynexus.co.ke');
});

it('can create a payment page and get redirect URL', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                'id' => 1,
                'session_id' => 'sess_123',
                'checkout_url' => 'https://paynexus.co.ke/checkout/sess_123',
            ],
        ]),
    ]);

    $url = PayNexus::paymentPage([
        'amount' => 2500.00,
        'customer_email' => 'customer@example.com',
    ]);

    expect($url)->toBe('https://paynexus.co.ke/checkout/sess_123');
});

it('paymentPage throws exception on failure', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => false,
            'message' => 'Invalid amount',
        ]),
    ]);

    expect(fn () => PayNexus::paymentPage([
        'amount' => -100,
        'customer_email' => 'customer@example.com',
    ]))->toThrow(\RuntimeException::class, 'Invalid amount');
});
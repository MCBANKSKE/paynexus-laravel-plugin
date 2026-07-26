<?php

namespace PayNexus\Tests;

use Illuminate\Support\Facades\Http;
use PayNexus\Facades\PayNexus;
use PayNexus\Models\PaynexusReceipt;

it('can get a receipt', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                'id' => 1,
                'receipt_number' => 'RCP-001',
                'reference' => 'REF-001',
                'payment_id' => 123,
                'amount' => 1000.00,
                'currency' => 'KES',
                'transaction_id' => 'TXN123',
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'items' => [
                    ['description' => 'Payment', 'amount' => 1000.00],
                ],
            ],
        ]),
    ]);

    $result = PayNexus::getReceipt(1);

    expect($result['success'])->toBeTrue();
    expect($result['data']['receipt_number'])->toBe('RCP-001');
});

it('can list receipts', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                ['id' => 1, 'receipt_number' => 'RCP-001'],
                ['id' => 2, 'receipt_number' => 'RCP-002'],
            ],
        ]),
    ]);

    $result = PayNexus::listReceipts(['payment_id' => 123]);

    expect($result['success'])->toBeTrue();
    expect($result['data'])->toHaveCount(2);
});

it('can resend a receipt', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'message' => 'Receipt resent',
        ]),
    ]);

    $result = PayNexus::resendReceipt(1);

    expect($result['success'])->toBeTrue();
});
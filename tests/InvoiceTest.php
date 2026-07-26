<?php

namespace PayNexus\Tests;

use Illuminate\Support\Facades\Http;
use PayNexus\Facades\PayNexus;
use PayNexus\Models\PaynexusInvoice;

it('can create an invoice', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                'id' => 1,
                'invoice_number' => 'INV-001',
                'reference' => 'INV-2026-001',
                'status' => 'pending',
                'amount' => 5000.00,
                'currency' => 'KES',
                'customer_name' => 'John Doe',
                'customer_email' => 'john@example.com',
                'line_items' => [
                    ['description' => 'Consulting', 'amount' => 5000.00],
                ],
            ],
        ]),
    ]);

    $result = PayNexus::createInvoice([
        'customer_name' => 'John Doe',
        'customer_email' => 'john@example.com',
        'amount' => 5000.00,
        'line_items' => [
            ['description' => 'Consulting', 'amount' => 5000.00],
        ],
    ]);

    expect($result['success'])->toBeTrue();
    expect($result['data']['invoice_number'])->toBe('INV-001');
});

it('can get an invoice', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                'id' => 1,
                'invoice_number' => 'INV-001',
                'status' => 'pending',
                'amount' => 5000.00,
            ],
        ]),
    ]);

    $result = PayNexus::getInvoice(1);

    expect($result['success'])->toBeTrue();
    expect($result['data']['invoice_number'])->toBe('INV-001');
});

it('can list invoices', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                ['id' => 1, 'invoice_number' => 'INV-001'],
                ['id' => 2, 'invoice_number' => 'INV-002'],
            ],
        ]),
    ]);

    $result = PayNexus::listInvoices(['status' => 'pending']);

    expect($result['success'])->toBeTrue();
    expect($result['data'])->toHaveCount(2);
});

it('can update an invoice', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                'id' => 1,
                'status' => 'sent',
            ],
        ]),
    ]);

    $result = PayNexus::updateInvoice(1, ['status' => 'sent']);

    expect($result['success'])->toBeTrue();
    expect($result['data']['status'])->toBe('sent');
});

it('can delete an invoice', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'message' => 'Invoice deleted',
        ]),
    ]);

    $result = PayNexus::deleteInvoice(1);

    expect($result['success'])->toBeTrue();
});

it('can send an invoice', function () {
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'message' => 'Invoice sent',
        ]),
    ]);

    $result = PayNexus::sendInvoice(1);

    expect($result['success'])->toBeTrue();
});
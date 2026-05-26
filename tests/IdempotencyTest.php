<?php

namespace PayNexus\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Orchestra\Testbench\TestCase;
use PayNexus\Facades\PayNexus;
use PayNexus\Models\PaynexusPayment;
use PayNexus\PayNexusServiceProvider;

class IdempotencyTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app)
    {
        return [PayNexusServiceProvider::class];
    }

    protected function setUp(): void
    {
        parent::setUp();

        // Set required config
        config(['paynexus.secret_key' => 'sk_test_key']);
        config(['paynexus.base_url' => 'https://paynexus.co.ke']);
    }

    /** @test */
    public function it_prevents_duplicate_payments_with_same_idempotency_key()
    {
        Http::fake([
            'paynexus.co.ke/api/merchant/payment-accounts' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'provider' => 'mpesa']],
            ]),
            'paynexus.co.ke/api/payments/initiate' => Http::response([
                'success' => true,
                'data' => [
                    'payment_id' => 123,
                    'reference' => 'PNXTEST123',
                    'checkout_request_id' => 'ws_CO_test123',
                    'merchant_request_id' => 'merchant_123',
                    'amount' => 1000,
                    'currency' => 'KES',
                    'status' => 'pending',
                ],
            ]),
        ]);

        $idempotencyKey = 'idemp_test_123';

        // First payment
        $result1 = PayNexus::initiatePayment([
            'amount' => 1000,
            'phone' => '254712345678',
            'account_reference' => 'INV-100',
            'idempotency_key' => $idempotencyKey,
        ]);

        $this->assertTrue($result1['success']);
        $this->assertEquals('PNXTEST123', $result1['data']['reference']);

        // Second payment with same idempotency key
        $result2 = PayNexus::initiatePayment([
            'amount' => 1000,
            'phone' => '254712345678',
            'account_reference' => 'INV-100',
            'idempotency_key' => $idempotencyKey,
        ]);

        $this->assertTrue($result2['success']);
        $this->assertEquals('Payment already exists (idempotent request)', $result2['message']);
        $this->assertEquals('PNXTEST123', $result2['data']['reference']);

        // Only one payment should exist in database
        $this->assertDatabaseCount('paynexus_payments', 1);
        $this->assertDatabaseHas('paynexus_payments', [
            'idempotency_key' => $idempotencyKey,
            'reference' => 'PNXTEST123',
        ]);
    }

    /** @test */
    public function it_allows_different_payments_with_different_idempotency_keys()
    {
        Http::fake([
            'paynexus.co.ke/api/merchant/payment-accounts' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'provider' => 'mpesa']],
            ]),
            'paynexus.co.ke/api/payments/initiate' => Http::response([
                'success' => true,
                'data' => [
                    'payment_id' => 123,
                    'reference' => 'PNXTEST123',
                    'checkout_request_id' => 'ws_CO_test123',
                    'merchant_request_id' => 'merchant_123',
                    'amount' => 1000,
                    'currency' => 'KES',
                    'status' => 'pending',
                ],
            ]),
        ]);

        // First payment
        $result1 = PayNexus::initiatePayment([
            'amount' => 1000,
            'phone' => '254712345678',
            'account_reference' => 'INV-100',
            'idempotency_key' => 'idemp_key_1',
        ]);

        // Second payment with different idempotency key
        Http::fake([
            'paynexus.co.ke/api/merchant/payment-accounts' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'provider' => 'mpesa']],
            ]),
            'paynexus.co.ke/api/payments/initiate' => Http::response([
                'success' => true,
                'data' => [
                    'payment_id' => 124,
                    'reference' => 'PNXTEST124',
                    'checkout_request_id' => 'ws_CO_test124',
                    'merchant_request_id' => 'merchant_124',
                    'amount' => 2000,
                    'currency' => 'KES',
                    'status' => 'pending',
                ],
            ]),
        ]);

        $result2 = PayNexus::initiatePayment([
            'amount' => 2000,
            'phone' => '254712345678',
            'account_reference' => 'INV-101',
            'idempotency_key' => 'idemp_key_2',
        ]);

        $this->assertTrue($result1['success']);
        $this->assertTrue($result2['success']);

        // Two payments should exist in database
        $this->assertDatabaseCount('paynexus_payments', 2);
    }

    /** @test */
    public function it_allows_payments_without_idempotency_key()
    {
        Http::fake([
            'paynexus.co.ke/api/merchant/payment-accounts' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'provider' => 'mpesa']],
            ]),
            'paynexus.co.ke/api/payments/initiate' => Http::response([
                'success' => true,
                'data' => [
                    'payment_id' => 123,
                    'reference' => 'PNXTEST123',
                    'checkout_request_id' => 'ws_CO_test123',
                    'merchant_request_id' => 'merchant_123',
                    'amount' => 1000,
                    'currency' => 'KES',
                    'status' => 'pending',
                ],
            ]),
        ]);

        $result = PayNexus::initiatePayment([
            'amount' => 1000,
            'phone' => '254712345678',
            'account_reference' => 'INV-100',
            // No idempotency_key provided
        ]);

        $this->assertTrue($result['success']);
        $this->assertDatabaseHas('paynexus_payments', [
            'reference' => 'PNXTEST123',
            'idempotency_key' => null,
        ]);
    }

    /** @test */
    public function it_rolls_back_transaction_on_api_failure()
    {
        Http::fake([
            'paynexus.co.ke/api/merchant/payment-accounts' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'provider' => 'mpesa']],
            ]),
            'paynexus.co.ke/api/payments/initiate' => Http::response([
                'success' => false,
                'message' => 'API Error',
            ], 500),
        ]);

        $result = PayNexus::initiatePayment([
            'amount' => 1000,
            'phone' => '254712345678',
            'account_reference' => 'INV-100',
            'idempotency_key' => 'idemp_test_rollback',
        ]);

        $this->assertFalse($result['success']);

        // No payment should be created in database due to transaction rollback
        $this->assertDatabaseCount('paynexus_payments', 0);
    }

    /** @test */
    public function it_works_with_mpesa_payment_endpoint()
    {
        Http::fake([
            'paynexus.co.ke/api/merchant/payment-accounts' => Http::response([
                'success' => true,
                'data' => [['id' => 1, 'provider' => 'mpesa']],
            ]),
            'paynexus.co.ke/api/mpesa/payment/initiate' => Http::response([
                'success' => true,
                'data' => [
                    'payment_id' => 123,
                    'reference' => 'PNXMPESA123',
                    'checkout_request_id' => 'ws_CO_mpesa123',
                    'merchant_request_id' => 'merchant_123',
                    'amount' => 1000,
                    'currency' => 'KES',
                    'status' => 'pending',
                ],
            ]),
        ]);

        $idempotencyKey = 'idemp_mpesa_123';

        // First payment
        $result1 = PayNexus::initiateMpesaPayment([
            'amount' => 1000,
            'phone' => '0712345678',
            'account_reference' => 'INV-100',
            'idempotency_key' => $idempotencyKey,
        ]);

        $this->assertTrue($result1['success']);

        // Second payment with same idempotency key
        $result2 = PayNexus::initiateMpesaPayment([
            'amount' => 1000,
            'phone' => '0712345678',
            'account_reference' => 'INV-100',
            'idempotency_key' => $idempotencyKey,
        ]);

        $this->assertTrue($result2['success']);
        $this->assertEquals('Payment already exists (idempotent request)', $result2['message']);

        // Only one payment should exist
        $this->assertDatabaseCount('paynexus_payments', 1);
    }
}

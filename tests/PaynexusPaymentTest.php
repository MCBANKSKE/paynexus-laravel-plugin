<?php

namespace PayNexus\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Orchestra\Testbench\TestCase;
use PayNexus\Models\PaynexusPayment;
use PayNexus\PayNexusServiceProvider;

class PaynexusPaymentTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app)
    {
        return [PayNexusServiceProvider::class];
    }

    /** @test */
    public function it_can_create_a_payment()
    {
        $payment = PaynexusPayment::create([
            'paynexus_payment_id' => 123,
            'reference' => 'PNXTEST123',
            'checkout_request_id' => 'ws_CO_test123',
            'amount' => 1000.00,
            'currency' => 'KES',
            'phone' => '254712345678',
            'status' => 'pending',
        ]);

        $this->assertDatabaseHas('paynexus_payments', [
            'reference' => 'PNXTEST123',
            'amount' => 1000.00,
        ]);
    }

    /** @test */
    public function it_can_check_payment_status()
    {
        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'amount' => 1000.00,
            'status' => 'pending',
        ]);

        $this->assertTrue($payment->isPending());
        $this->assertFalse($payment->isCompleted());
        $this->assertFalse($payment->isFailed());
    }

    /** @test */
    public function it_can_mark_payment_as_completed()
    {
        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'amount' => 1000.00,
            'status' => 'pending',
        ]);

        $payment->markCompleted('TXN12345', 'MPESA123');

        $this->assertEquals('completed', $payment->fresh()->status);
        $this->assertEquals('TXN12345', $payment->fresh()->transaction_id);
    }

    /** @test */
    public function it_can_mark_payment_as_failed()
    {
        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'amount' => 1000.00,
            'status' => 'pending',
        ]);

        $payment->markFailed('Insufficient funds');

        $this->assertEquals('failed', $payment->fresh()->status);
        $this->assertEquals('Insufficient funds', $payment->fresh()->failure_reason);
    }

    /** @test */
    public function it_can_mark_payment_as_verified()
    {
        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'amount' => 1000.00,
            'status' => 'completed',
        ]);

        $payment->markVerified(1000.00, '254712345678', 'mpesa_callback');

        $this->assertTrue($payment->fresh()->isVerified());
        $this->assertEquals(1000.00, $payment->fresh()->verified_amount);
        $this->assertEquals('254712345678', $payment->fresh()->verified_phone);
        $this->assertEquals('mpesa_callback', $payment->fresh()->verification_method);
    }

    /** @test */
    public function it_can_mark_payment_as_manually_confirmed()
    {
        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'amount' => 1000.00,
            'status' => 'completed',
        ]);

        $payment->markManuallyConfirmed('admin@example.com');

        $this->assertTrue($payment->fresh()->isManuallyConfirmed());
        $this->assertEquals('admin@example.com', $payment->fresh()->confirmed_by);
        $this->assertNotNull($payment->fresh()->confirmed_at);
    }

    /** @test */
    public function it_can_check_if_payment_can_be_retried()
    {
        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'amount' => 1000.00,
            'status' => 'failed',
            'retry_possible' => true,
        ]);

        $this->assertTrue($payment->canRetry());

        $payment->update(['retry_possible' => false]);
        $this->assertFalse($payment->fresh()->canRetry());
    }

    /** @test */
    public function it_has_pending_scope()
    {
        PaynexusPayment::create([
            'reference' => 'PNX1',
            'amount' => 1000.00,
            'status' => 'pending',
        ]);

        PaynexusPayment::create([
            'reference' => 'PNX2',
            'amount' => 1000.00,
            'status' => 'completed',
        ]);

        $pendingPayments = PaynexusPayment::pending()->get();

        $this->assertCount(1, $pendingPayments);
        $this->assertEquals('PNX1', $pendingPayments->first()->reference);
    }

    /** @test */
    public function it_has_completed_scope()
    {
        PaynexusPayment::create([
            'reference' => 'PNX1',
            'amount' => 1000.00,
            'status' => 'pending',
        ]);

        PaynexusPayment::create([
            'reference' => 'PNX2',
            'amount' => 1000.00,
            'status' => 'completed',
        ]);

        $completedPayments = PaynexusPayment::completed()->get();

        $this->assertCount(1, $completedPayments);
        $this->assertEquals('PNX2', $completedPayments->first()->reference);
    }

    /** @test */
    public function it_has_failed_scope()
    {
        PaynexusPayment::create([
            'reference' => 'PNX1',
            'amount' => 1000.00,
            'status' => 'pending',
        ]);

        PaynexusPayment::create([
            'reference' => 'PNX2',
            'amount' => 1000.00,
            'status' => 'failed',
        ]);

        $failedPayments = PaynexusPayment::failed()->get();

        $this->assertCount(1, $failedPayments);
        $this->assertEquals('PNX2', $failedPayments->first()->reference);
    }

    /** @test */
    public function it_can_check_terminal_status()
    {
        $pending = PaynexusPayment::create([
            'reference' => 'PNX1',
            'amount' => 1000.00,
            'status' => 'pending',
        ]);

        $completed = PaynexusPayment::create([
            'reference' => 'PNX2',
            'amount' => 1000.00,
            'status' => 'completed',
        ]);

        $failed = PaynexusPayment::create([
            'reference' => 'PNX3',
            'amount' => 1000.00,
            'status' => 'failed',
        ]);

        $this->assertFalse($pending->isTerminal());
        $this->assertTrue($completed->isTerminal());
        $this->assertTrue($failed->isTerminal());
    }
}

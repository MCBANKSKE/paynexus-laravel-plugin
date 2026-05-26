<?php

namespace PayNexus\Tests;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Orchestra\Testbench\TestCase;
use PayNexus\Events\PaymentCompleted;
use PayNexus\Events\PaymentFailed;
use PayNexus\Events\WebhookProcessingFailed;
use PayNexus\Jobs\ProcessPayNexusWebhook;
use PayNexus\Models\PaynexusPayment;
use PayNexus\PayNexusServiceProvider;

class WebhookJobTest extends TestCase
{
    use RefreshDatabase;

    protected function getPackageProviders($app)
    {
        return [PayNexusServiceProvider::class];
    }

    /** @test */
    public function it_processes_payment_completed_webhook()
    {
        Event::fake();

        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'checkout_request_id' => 'ws_CO_test123',
            'amount' => 1000.00,
            'currency' => 'KES',
            'phone' => '254712345678',
            'status' => 'pending',
        ]);

        $payload = [
            'event' => 'payment.completed',
            'data' => [
                'reference' => 'PNXTEST123',
                'checkout_request_id' => 'ws_CO_test123',
                'transaction_id' => 'TXN12345',
                'provider_reference' => 'MPESA123',
                'payer_name' => 'John Doe',
            ],
        ];

        $job = new ProcessPayNexusWebhook($payload, 'payment.completed', $payload['data']);
        $job->handle();

        $payment->refresh();
        $this->assertEquals('completed', $payment->status);
        $this->assertEquals('TXN12345', $payment->transaction_id);
        $this->assertEquals('MPESA123', $payment->provider_reference);
        $this->assertEquals('John Doe', $payment->payer_name);

        Event::assertDispatched(PaymentCompleted::class);
    }

    /** @test */
    public function it_processes_payment_failed_webhook()
    {
        Event::fake();

        $payment = PaynexusPayment::create([
            'reference' => 'PNXTEST123',
            'checkout_request_id' => 'ws_CO_test123',
            'amount' => 1000.00,
            'currency' => 'KES',
            'phone' => '254712345678',
            'status' => 'pending',
        ]);

        $payload = [
            'event' => 'payment.failed',
            'data' => [
                'reference' => 'PNXTEST123',
                'checkout_request_id' => 'ws_CO_test123',
                'failure_reason' => 'Insufficient funds',
            ],
        ];

        $job = new ProcessPayNexusWebhook($payload, 'payment.failed', $payload['data']);
        $job->handle();

        $payment->refresh();
        $this->assertEquals('failed', $payment->status);
        $this->assertEquals('Insufficient funds', $payment->failure_reason);

        Event::assertDispatched(PaymentFailed::class);
    }

    /** @test */
    public function it_creates_payment_if_not_exists()
    {
        Event::fake();

        $payload = [
            'event' => 'payment.completed',
            'data' => [
                'payment_id' => 123,
                'reference' => 'PNXNEW123',
                'checkout_request_id' => 'ws_CO_new123',
                'transaction_id' => 'TXN12345',
                'amount' => '1500.00',
                'currency' => 'KES',
                'phone' => '254712345678',
                'provider_reference' => 'MPESA123',
                'payer_name' => 'Jane Doe',
                'account_reference' => 'INV-100',
            ],
        ];

        $job = new ProcessPayNexusWebhook($payload, 'payment.completed', $payload['data']);
        $job->handle();

        $this->assertDatabaseHas('paynexus_payments', [
            'reference' => 'PNXNEW123',
            'amount' => 1500.00,
            'status' => 'completed',
        ]);

        Event::assertDispatched(PaymentCompleted::class);
    }

    /** @test */
    public function it_dispatches_webhook_processing_failed_event_on_failure()
    {
        Event::fake();

        $payload = [
            'event' => 'payment.completed',
            'data' => [
                'reference' => 'PNXTEST123',
            ],
        ];

        $job = new ProcessPayNexusWebhook($payload, 'payment.completed', $payload['data']);
        
        // Simulate a failure by calling failed method
        $exception = new \Exception('Test failure');
        $job->failed($exception);

        Event::assertDispatched(WebhookProcessingFailed::class, function ($event) use ($payload, $exception) {
            return $event->payload === $payload && $event->exception === $exception;
        });
    }

    /** @test */
    public function it_calculates_exponential_backoff()
    {
        config(['paynexus.retry.webhook_backoff' => 'exponential']);
        config(['paynexus.retry.webhook_base_delay' => 1000]);

        $payload = [
            'event' => 'payment.completed',
            'data' => ['reference' => 'PNXTEST123'],
        ];

        $job = new ProcessPayNexusWebhook($payload, 'payment.completed', $payload['data']);
        
        // Simulate retry attempts
        $job->attempts = 1;
        $backoff1 = $job->calculateBackoff();
        
        $job->attempts = 2;
        $backoff2 = $job->calculateBackoff();
        
        $job->attempts = 3;
        $backoff3 = $job->calculateBackoff();

        // Exponential: 1000, 2000, 4000
        $this->assertEquals(1000, $backoff1);
        $this->assertEquals(2000, $backoff2);
        $this->assertEquals(4000, $backoff3);
    }

    /** @test */
    public function it_calculates_linear_backoff()
    {
        config(['paynexus.retry.webhook_backoff' => 'linear']);
        config(['paynexus.retry.webhook_base_delay' => 1000]);

        $payload = [
            'event' => 'payment.completed',
            'data' => ['reference' => 'PNXTEST123'],
        ];

        $job = new ProcessPayNexusWebhook($payload, 'payment.completed', $payload['data']);
        
        $job->attempts = 1;
        $backoff1 = $job->calculateBackoff();
        
        $job->attempts = 2;
        $backoff2 = $job->calculateBackoff();

        // Linear: always 1000
        $this->assertEquals(1000, $backoff1);
        $this->assertEquals(1000, $backoff2);
    }

    /** @test */
    public function it_calculates_constant_backoff()
    {
        config(['paynexus.retry.webhook_backoff' => 'constant']);
        config(['paynexus.retry.webhook_base_delay' => 2000]);

        $payload = [
            'event' => 'payment.completed',
            'data' => ['reference' => 'PNXTEST123'],
        ];

        $job = new ProcessPayNexusWebhook($payload, 'payment.completed', $payload['data']);
        
        $job->attempts = 1;
        $backoff1 = $job->calculateBackoff();
        
        $job->attempts = 2;
        $backoff2 = $job->calculateBackoff();

        // Constant: always 2000
        $this->assertEquals(2000, $backoff1);
        $this->assertEquals(2000, $backoff2);
    }
}

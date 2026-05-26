<?php

namespace PayNexus\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use PayNexus\Events\PaymentCompleted;
use PayNexus\Events\PaymentFailed;
use PayNexus\Events\WebhookProcessingFailed;
use PayNexus\Models\PaynexusPayment;

class ProcessPayNexusWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries;

    public int $backoff;

    /**
     * Create a new job instance.
     */
    public function __construct(
        protected array $payload,
        protected string $event,
        protected array $data
    ) {
        $this->tries = (int) config('paynexus.retry.webhook_max_attempts', 3);
        $this->backoff = $this->calculateBackoff();
    }

    /**
     * Calculate backoff delay based on strategy.
     */
    protected function calculateBackoff(): int
    {
        $strategy = config('paynexus.retry.webhook_backoff', 'exponential');
        $baseDelay = (int) config('paynexus.retry.webhook_base_delay', 1000);

        return match ($strategy) {
            'linear' => $baseDelay,
            'constant' => $baseDelay,
            'exponential' => $baseDelay * (1 << $this->attempts()),
            default => $baseDelay,
        };
    }

    /**
     * Execute the job.
     */
    public function handle(): void
    {
        $reference = $this->data['reference'] ?? null;
        $checkoutRequestId = $this->data['checkout_request_id'] ?? null;
        $paymentId = $this->data['payment_id'] ?? null;

        $local = $this->findLocalPayment($reference, $checkoutRequestId, $paymentId);

        if (!$local) {
            Log::info('[PayNexus Webhook Job] No local record found, creating one', [
                'reference' => $reference,
                'event' => $this->event,
            ]);

            $local = PaynexusPayment::create([
                'paynexus_payment_id' => $paymentId,
                'reference' => $reference,
                'checkout_request_id' => $checkoutRequestId,
                'transaction_id' => $this->data['transaction_id'] ?? $this->data['provider_transaction_id'] ?? null,
                'amount' => $this->data['amount'] ?? 0,
                'currency' => $this->data['currency'] ?? 'KES',
                'phone' => $this->data['phone'] ?? null,
                'status' => $this->resolveStatus($this->event),
                'provider_reference' => $this->data['provider_reference'] ?? null,
                'failure_reason' => $this->data['failure_reason'] ?? null,
                'payer_name' => $this->data['payer_name'] ?? null,
                'account_reference' => $this->data['account_reference'] ?? null,
            ]);
        }

        match (true) {
            in_array($this->event, ['payment.completed', 'completed']) => $this->handleCompleted($local, $this->data),
            in_array($this->event, ['payment.failed', 'failed']) => $this->handleFailed($local, $this->data),
            default => null,
        };
    }

    /**
     * Handle the job failure.
     */
    public function failed(\Throwable $exception): void
    {
        Log::error('[PayNexus Webhook Job] Failed to process webhook', [
            'event' => $this->event,
            'error' => $exception->getMessage(),
            'attempts' => $this->attempts(),
        ]);

        WebhookProcessingFailed::dispatch($this->payload, $exception);
    }

    protected function handleCompleted(PaynexusPayment $payment, array $data): void
    {
        $payment->update([
            'status' => 'completed',
            'transaction_id' => $data['transaction_id'] ?? $data['provider_transaction_id'] ?? $payment->transaction_id,
            'provider_reference' => $data['provider_reference'] ?? $payment->provider_reference,
            'payer_name' => $data['payer_name'] ?? $payment->payer_name,
        ]);

        PaymentCompleted::dispatch($payment->fresh(), $data);
    }

    protected function handleFailed(PaynexusPayment $payment, array $data): void
    {
        $reason = $data['failure_reason']
            ?? $data['reason']
            ?? $data['provider_reference']
            ?? 'Unknown';

        $payment->update([
            'status' => 'failed',
            'failure_reason' => $reason,
        ]);

        PaymentFailed::dispatch($payment->fresh(), $data, $reason);
    }

    protected function findLocalPayment(?string $reference, ?string $checkoutRequestId, $paymentId): ?PaynexusPayment
    {
        if ($reference) {
            $record = PaynexusPayment::where('reference', $reference)->first();
            if ($record) {
                return $record;
            }
        }

        if ($checkoutRequestId) {
            $record = PaynexusPayment::where('checkout_request_id', $checkoutRequestId)->first();
            if ($record) {
                return $record;
            }
        }

        if ($paymentId) {
            $record = PaynexusPayment::where('paynexus_payment_id', $paymentId)->first();
            if ($record) {
                return $record;
            }
        }

        return null;
    }

    protected function resolveStatus(string $event): string
    {
        return match (true) {
            str_contains($event, 'completed') => 'completed',
            str_contains($event, 'failed') => 'failed',
            default => 'pending',
        };
    }
}

<?php

namespace PayNexus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use PayNexus\Events\PaymentCompleted;
use PayNexus\Events\PaymentFailed;
use PayNexus\Jobs\ProcessPayNexusWebhook;
use PayNexus\Models\PaynexusPayment;

class WebhookController extends Controller
{
    /**
     * Handle incoming PayNexus webhook.
     *
     * PayNexus sends:
     * {
     *   "event": "payment.completed",
     *   "timestamp": "2026-05-22T10:00:00.000000Z",
     *   "data": {
     *     "payment_id": 42,
     *     "merchant_id": 1,
     *     "reference": "PNX…",
     *     "amount": "1000.00",
     *     "currency": "KES",
     *     "phone": "254…",
     *     "status": "completed",
     *     "account_reference": "…",
     *     "checkout_request_id": "ws_CO_…",
     *     "transaction_id": "SH1234ABCDE",
     *     "provider_transaction_id": "SH1234ABCDE",
     *     "provider_reference": "…",
     *     "payer_name": "JOHN DOE",
     *     "created_at": "…",
     *     "updated_at": "…"
     *   }
     * }
     *
     * Headers:
     *   X-PayNexus-Signature: HMAC-SHA256 of JSON body
     *   X-PayNexus-Timestamp: Unix timestamp for replay protection
     */
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();

        $event = $payload['event'] ?? $payload['status'] ?? 'unknown';
        $data  = $payload['data'] ?? $payload;

        // Dispatch to queue if enabled, otherwise process synchronously
        if (config('paynexus.queue.webhooks', false)) {
            $queue = config('paynexus.queue.queue', 'default');
            $connection = config('paynexus.queue.connection', 'default');

            ProcessPayNexusWebhook::dispatch($payload, $event, $data)
                ->onConnection($connection)
                ->onQueue($queue);

            Log::info('[PayNexus Webhook] Dispatched to queue', [
                'event' => $event,
                'queue' => $queue,
            ]);

            return response()->json(['received' => true, 'queued' => true]);
        }

        // Synchronous processing (backwards compatible)
        $reference         = $data['reference'] ?? null;
        $checkoutRequestId = $data['checkout_request_id'] ?? null;
        $paymentId         = $data['payment_id'] ?? null;

        $local = $this->findLocalPayment($reference, $checkoutRequestId, $paymentId);

        if (!$local) {
            Log::info('[PayNexus Webhook] No local record found, creating one', [
                'reference' => $reference,
                'event'     => $event,
            ]);

            $local = PaynexusPayment::create([
                'paynexus_payment_id' => $paymentId,
                'reference'           => $reference,
                'checkout_request_id' => $checkoutRequestId,
                'transaction_id'      => $data['transaction_id'] ?? $data['provider_transaction_id'] ?? null,
                'amount'              => $data['amount'] ?? 0,
                'currency'            => $data['currency'] ?? 'KES',
                'phone'               => $data['phone'] ?? null,
                'status'              => $this->resolveStatus($event),
                'provider_reference'  => $data['provider_reference'] ?? null,
                'failure_reason'      => $data['failure_reason'] ?? null,
                'payer_name'          => $data['payer_name'] ?? null,
                'account_reference'   => $data['account_reference'] ?? null,
            ]);
        }

        match (true) {
            in_array($event, ['payment.completed', 'completed']) => $this->handleCompleted($local, $data),
            in_array($event, ['payment.failed', 'failed'])       => $this->handleFailed($local, $data),
            default => null,
        };

        return response()->json(['received' => true]);
    }

    protected function handleCompleted(PaynexusPayment $payment, array $data): void
    {
        $payment->update([
            'status'             => 'completed',
            'transaction_id'     => $data['transaction_id'] ?? $data['provider_transaction_id'] ?? $payment->transaction_id,
            'provider_reference' => $data['provider_reference'] ?? $payment->provider_reference,
            'payer_name'         => $data['payer_name'] ?? $payment->payer_name,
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
            'status'         => 'failed',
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
            str_contains($event, 'failed')    => 'failed',
            default                            => 'pending',
        };
    }
}

<?php

declare(strict_types=1);

namespace PayNexus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use PayNexus\Events\PaymentCompleted;
use PayNexus\Events\PaymentFailed;
use PayNexus\Models\PayNexusPayment;
use PayNexus\PayNexusClient;

class WebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->all();
        $signature = $request->header('X-PayNexus-Signature', '');

        // Verify signature
        $client = app(PayNexusClient::class);
        if (config('paynexus.webhook.secret') && !$client->verifyWebhookSignature($request->getContent(), $signature)) {
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        $event = $payload['event'] ?? $payload['status'] ?? 'unknown';

        match ($event) {
            'payment.completed', 'completed' => $this->handleCompleted($payload),
            'payment.failed', 'failed' => $this->handleFailed($payload),
            default => null,
        };

        return response()->json(['received' => true]);
    }

    protected function handleCompleted(array $payload): void
    {
        $this->upsertPayment($payload, 'completed');

        PaymentCompleted::dispatch(
            payload: $payload,
            transactionId: $payload['transaction_id'] ?? '',
            amount: (float) ($payload['amount'] ?? 0),
            phone: $payload['phone'] ?? '',
            reference: $payload['reference'] ?? null,
        );
    }

    protected function handleFailed(array $payload): void
    {
        $this->upsertPayment($payload, 'failed');

        PaymentFailed::dispatch(
            payload: $payload,
            reason: $payload['reason'] ?? $payload['provider_reference'] ?? 'Unknown',
            reference: $payload['reference'] ?? null,
        );
    }

    protected function upsertPayment(array $payload, string $status): void
    {
        $checkoutRequestId = $payload['checkout_request_id'] ?? null;
        $reference = $payload['reference'] ?? null;

        $attributes = [
            'status' => $status,
            'amount' => (float) ($payload['amount'] ?? 0),
            'currency' => $payload['currency'] ?? config('paynexus.currency', 'KES'),
            'phone' => $payload['phone'] ?? null,
            'description' => $payload['description'] ?? null,
            'transaction_id' => $payload['transaction_id'] ?? $payload['provider_transaction_id'] ?? null,
            'provider_reference' => $payload['provider_reference'] ?? null,
            'metadata' => $payload,
        ];

        if ($checkoutRequestId) {
            PayNexusPayment::updateOrCreate(
                ['checkout_request_id' => $checkoutRequestId],
                array_merge($attributes, ['reference' => $reference ?? $checkoutRequestId]),
            );
        } elseif ($reference) {
            PayNexusPayment::updateOrCreate(
                ['reference' => $reference],
                $attributes,
            );
        }
    }
}

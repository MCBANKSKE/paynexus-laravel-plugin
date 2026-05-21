<?php

namespace PayNexus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use PayNexus\Events\PaymentCompleted;
use PayNexus\Events\PaymentFailed;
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
        PaymentFailed::dispatch(
            payload: $payload,
            reason: $payload['reason'] ?? $payload['provider_reference'] ?? 'Unknown',
            reference: $payload['reference'] ?? null,
        );
    }
}

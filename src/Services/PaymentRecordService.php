<?php

declare(strict_types=1);

namespace PayNexus\Services;

use PayNexus\Models\PayNexusPayment;
use Illuminate\Support\Facades\Log;

class PaymentRecordService
{
    /**
     * Create payment record on plugin side (local database)
     */
    public function createLocalPaymentRecord(array $data): PayNexusPayment
    {
        Log::info('PayNexus creating local payment record', [
            'reference' => $data['reference'] ?? null,
            'checkout_request_id' => $data['checkout_request_id'] ?? null,
        ]);

        return PayNexusPayment::create([
            'reference' => $data['reference'] ?? null,
            'checkout_request_id' => $data['checkout_request_id'] ?? null,
            'transaction_id' => $data['transaction_id'] ?? null,
            'amount' => $data['amount'],
            'currency' => $data['currency'] ?? config('paynexus.currency', 'KES'),
            'phone' => $data['phone'],
            'description' => $data['description'] ?? 'Payment via PayNexus',
            'status' => 'pending',
            'provider_reference' => $data['provider_reference'] ?? null,
            'metadata' => $data['metadata'] ?? [],
        ]);
    }

    /**
     * Update payment record status on plugin side
     */
    public function updateLocalPaymentStatus(string $checkoutRequestId, string $status, array $data = []): bool
    {
        try {
            $payment = PayNexusPayment::where('checkout_request_id', $checkoutRequestId)->first();

            if (!$payment) {
                Log::warning('PayNexus payment record not found for status update', [
                    'checkout_request_id' => $checkoutRequestId,
                ]);
                return false;
            }

            $updateData = [
                'status' => $status,
            ];

            if (isset($data['transaction_id'])) {
                $updateData['transaction_id'] = $data['transaction_id'];
            }

            if (isset($data['provider_reference'])) {
                $updateData['provider_reference'] = $data['provider_reference'];
            }

            if (!empty($data)) {
                $updateData['metadata'] = array_merge($payment->metadata ?? [], $data);
            }

            $payment->update($updateData);

            Log::info('PayNexus payment status updated', [
                'checkout_request_id' => $checkoutRequestId,
                'status' => $status,
            ]);

            return true;
        } catch (\Exception $e) {
            Log::error('PayNexus payment status update failed', [
                'checkout_request_id' => $checkoutRequestId,
                'error' => $e->getMessage(),
            ]);

            return false;
        }
    }

    /**
     * Upsert payment record (create or update) based on checkout request ID or reference
     */
    public function upsertPaymentRecord(array $payload, string $status): void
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

        Log::info('PayNexus payment record upserted', [
            'checkout_request_id' => $checkoutRequestId,
            'reference' => $reference,
            'status' => $status,
        ]);
    }

    /**
     * Get payment record by checkout request ID
     */
    public function getPaymentByCheckoutRequestId(string $checkoutRequestId): ?PayNexusPayment
    {
        return PayNexusPayment::where('checkout_request_id', $checkoutRequestId)->first();
    }

    /**
     * Get payment record by reference
     */
    public function getPaymentByReference(string $reference): ?PayNexusPayment
    {
        return PayNexusPayment::where('reference', $reference)->first();
    }

    /**
     * Note: Payment records on the main application (PayNexus platform)
     * are created automatically when the payment is initiated via the API.
     * This service only handles the plugin-side local records for tracking purposes.
     */
}

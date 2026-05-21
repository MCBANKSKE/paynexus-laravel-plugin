<?php

declare(strict_types=1);

namespace PayNexus\Services;

use PayNexus\PayNexusClient;
use Illuminate\Support\Facades\Log;

class PaymentService
{
    protected PayNexusClient $client;

    public function __construct(PayNexusClient $client)
    {
        $this->client = $client;
    }

    /**
     * Prepare account reference based on payment account type
     */
    public function prepareAccountReference(array $mpesaAccount, ?string $customReference = null): string
    {
        if ($mpesaAccount === null) {
            return $customReference ?? 'ORDER_' . time();
        }

        if (!isset($mpesaAccount['type'])) {
            return $customReference ?? 'ORDER_' . time();
        }

        if ($mpesaAccount['type'] === 'paybill') {
            return $mpesaAccount['account_number'] ?? $customReference ?? 'ORDER_' . time();
        }

        if ($mpesaAccount['type'] === 'till') {
            return $customReference ?? 'ORDER_' . time();
        }

        return $customReference ?? 'ORDER_' . time();
    }

    /**
     * Initiate STK push payment via PayNexus API
     */
    public function initiatePayment(array $data): array
    {
        try {
            $response = $this->client->pay($data);

            Log::info('PayNexus payment initiation response', [
                'success' => $response['success'] ?? false,
                'has_data' => isset($response['data']),
            ]);

            return $response;
        } catch (\Exception $e) {
            Log::error('PayNexus payment initiation failed', [
                'error' => $e->getMessage(),
                'data' => $data,
            ]);

            throw $e;
        }
    }

    /**
     * Check payment status by checkout request ID
     */
    public function checkPaymentStatus(string $checkoutRequestId): array
    {
        try {
            $response = $this->client->status($checkoutRequestId);

            Log::info('PayNexus payment status response', [
                'checkout_request_id' => $checkoutRequestId,
                'success' => $response['success'] ?? false,
                'status' => $response['data']['status'] ?? null,
            ]);

            return $response;
        } catch (\Exception $e) {
            Log::error('PayNexus payment status check failed', [
                'checkout_request_id' => $checkoutRequestId,
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Prepare payment data for STK push
     */
    public function preparePaymentData(
        int $paymentAccountId,
        float $amount,
        string $phone,
        string $accountReference,
        ?string $description = null,
        ?string $remark = null
    ): array {
        return [
            'payment_account_id' => $paymentAccountId,
            'amount' => $amount,
            'phone' => $phone,
            'account_reference' => $accountReference,
            'description' => $description ?? 'Payment via PayNexus',
            'remark' => $remark ?? 'Website Payment',
        ];
    }

    /**
     * Handle payment response and extract relevant data
     */
    public function handlePaymentResponse(array $response): array
    {
        if (!isset($response['success']) || !$response['success']) {
            return [
                'success' => false,
                'message' => $response['message'] ?? 'Payment initiation failed',
            ];
        }

        if (!isset($response['data'])) {
            return [
                'success' => false,
                'message' => 'No payment data returned',
            ];
        }

        return [
            'success' => true,
            'data' => $response['data'],
            'checkout_request_id' => $response['data']['checkout_request_id'] ?? null,
            'transaction_id' => $response['data']['transaction_id'] ?? null,
        ];
    }
}

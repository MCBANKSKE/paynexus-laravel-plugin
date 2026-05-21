<?php

namespace PayNexus;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class PayNexusClient
{
    protected string $secretKey;
    protected string $baseUrl;

    public function __construct(string $secretKey, string $baseUrl)
    {
        $this->secretKey = $secretKey;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    /**
     * Get payment accounts.
     */
    public function getPaymentAccounts(): array
    {
        return $this->get('/api/merchant/payment-accounts');
    }

    /**
     * Validate phone number.
     */
    public function validatePhone(string $phone): array
    {
        return $this->post('/api/mpesa/validate-phone', [
            'phone' => $phone
        ]);
    }

    /**
     * Initiate an M-Pesa STK Push payment.
     */
    public function pay(array $data): array
    {
        // M-PESA requires account_reference to be max 12 characters
        $accountReference = substr($data['account_reference'], 0, 12);

        return $this->post('/api/mpesa/payment/initiate', [
            'payment_account_id' => $data['payment_account_id'],
            'amount' => $data['amount'],
            'phone' => $data['phone'],
            'account_reference' => $accountReference,
            'description' => $data['description'] ?? 'Payment via PayNexus',
            'remark' => $data['remark'] ?? 'Website Payment'
        ]);
    }

    /**
     * Check payment status.
     */
    public function status(string $checkoutRequestId): array
    {
        return $this->post('/api/mpesa/payment/status', [
            'checkout_request_id' => $checkoutRequestId,
        ]);
    }

    /**
     * Generate a hosted payment page URL.
     */
    public function paymentPage(array $data): string
    {
        $response = $this->post('/api/payment-pages/create', [
            'amount' => $data['amount'],
            'title' => $data['title'] ?? 'Payment',
            'description' => $data['description'] ?? '',
            'customer_name' => $data['customer_name'] ?? null,
            'customer_email' => $data['customer_email'] ?? null,
            'success_url' => $data['success_url'] ?? null,
            'cancel_url' => $data['cancel_url'] ?? null,
            'currency' => $data['currency'] ?? config('paynexus.currency', 'KES'),
        ]);

        return $response['payment_url'] ?? $this->baseUrl;
    }

    
    /**
     * List transactions.
     */
    public function transactions(array $filters = []): array
    {
        return $this->get('/api/payments', $filters);
    }

    /**
     * Verify a webhook signature.
     */
    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        $secret = config('paynexus.webhook.secret');
        $expected = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signature);
    }

    protected function post(string $endpoint, array $data): array
    {
        try {
            $response = Http::withHeaders($this->headers())
                ->timeout(30)
                ->post($this->baseUrl . $endpoint, $data);

            $result = $response->json() ?? ['success' => false, 'message' => 'Empty response'];
            
            // Log API response for debugging
            if (!$response->successful()) {
                $this->logError('POST', $endpoint, new \Exception("API Error: {$response->status()} - {$response->body()}"));
            }
            
            return $result;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $this->logError('POST', $endpoint, $e);
            return ['success' => false, 'message' => 'Connection error: Unable to reach PayNexus API'];
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $this->logError('POST', $endpoint, $e);
            return ['success' => false, 'message' => 'Request error: ' . $e->getMessage()];
        } catch (\Exception $e) {
            $this->logError('POST', $endpoint, $e);
            return ['success' => false, 'message' => 'Unexpected error: ' . $e->getMessage()];
        }
    }

    protected function get(string $endpoint, array $query = []): array
    {
        try {
            $response = Http::withHeaders($this->headers())
                ->timeout(30)
                ->get($this->baseUrl . $endpoint, $query);

            $result = $response->json() ?? ['success' => false, 'message' => 'Empty response'];
            
            // Log API response for debugging
            if (!$response->successful()) {
                $this->logError('GET', $endpoint, new \Exception("API Error: {$response->status()} - {$response->body()}"));
            }
            
            return $result;
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $this->logError('GET', $endpoint, $e);
            return ['success' => false, 'message' => 'Connection error: Unable to reach PayNexus API'];
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $this->logError('GET', $endpoint, $e);
            return ['success' => false, 'message' => 'Request error: ' . $e->getMessage()];
        } catch (\Exception $e) {
            $this->logError('GET', $endpoint, $e);
            return ['success' => false, 'message' => 'Unexpected error: ' . $e->getMessage()];
        }
    }

    protected function headers(): array
    {
        return [
            'X-API-Key' => $this->secretKey,
            'Accept' => 'application/json',
            'Content-Type' => 'application/json',
        ];
    }

    protected function logError(string $method, string $endpoint, \Exception $e): void
    {
        $channel = config('paynexus.log_channel');
        $logger = $channel ? Log::channel($channel) : Log::getFacadeRoot();
        $logger->error("PayNexus API Error [{$method} {$endpoint}]", [
            'message' => $e->getMessage(),
        ]);
    }
}

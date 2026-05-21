<?php

declare(strict_types=1);

namespace PayNexus;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use PayNexus\Exceptions\PayNexusApiException;
use PayNexus\Exceptions\PayNexusConnectionException;

class PayNexusClient
{
    protected string $secretKey;
    protected string $baseUrl;
    protected int $timeout;
    protected int $retryTimes;

    public function __construct(string $secretKey, string $baseUrl, int $timeout = 30, int $retryTimes = 0)
    {
        $this->secretKey = $secretKey;
        $this->baseUrl = rtrim($baseUrl, '/');
        $this->timeout = $timeout;
        $this->retryTimes = $retryTimes;
    }

    /**
     * Get payment accounts.
     */
    public function getPaymentAccounts(): array
    {
        return $this->get('/api/merchant/payment-accounts');
    }

    /**
     * Test API connection.
     */
    public function testConnection(): array
    {
        return $this->get('/api/health');
    }

    /**
     * Get merchant info.
     */
    public function getMerchant(): array
    {
        return $this->get('/api/merchant');
    }

    /**
     * Validate phone number.
     */
    public function validatePhone(string $phone): array
    {
        return $this->post('/api/mpesa/validate-phone', [
            'phone' => $phone,
        ]);
    }

    /**
     * Initiate an M-Pesa STK Push payment.
     */
    public function pay(array $data): array
    {
        return $this->post('/api/mpesa/payment/initiate', [
            'payment_account_id' => $data['payment_account_id'],
            'amount' => $data['amount'],
            'phone' => $data['phone'],
            'account_reference' => $data['account_reference'],
            'description' => $data['description'] ?? 'Payment via PayNexus',
            'remark' => $data['remark'] ?? 'Website Payment',
        ]);
    }

    /**
     * Check payment status by checkout request ID.
     */
    public function status(string $checkoutRequestId): array
    {
        return $this->post('/api/mpesa/payment/status', [
            'checkout_request_id' => $checkoutRequestId,
        ]);
    }

    /**
     * List transactions with optional filters.
     */
    public function transactions(array $filters = []): array
    {
        $response = $this->get('/api/payments', $filters);

        // Standardize the response envelope
        if (isset($response['success']) && $response['success'] === true) {
            return [
                'success' => true,
                'data' => $response['data'] ?? [],
                'pagination' => $response['pagination'] ?? null,
            ];
        }

        return [
            'success' => false,
            'message' => $response['message'] ?? 'Failed to fetch transactions',
            'data' => [],
        ];
    }

    /**
     * Generate a hosted payment page URL.
     */
    public function paymentPage(array $data): string
    {
        $required = ['amount', 'description'];
        foreach ($required as $key) {
            if (empty($data[$key])) {
                throw new \InvalidArgumentException("PayNexus paymentPage requires '{$key}'");
            }
        }

        return route('paynexus.pay', [
            'amount' => $data['amount'],
            'description' => $data['description'],
            'reference' => $data['reference'] ?? null,
            'currency' => $data['currency'] ?? config('paynexus.currency', 'KES'),
            'customer_name' => $data['customer_name'] ?? null,
            'customer_email' => $data['customer_email'] ?? null,
            'success_url' => $data['success_url'] ?? null,
            'cancel_url' => $data['cancel_url'] ?? null,
        ]);
    }

    /**
     * Verify a webhook signature.
     */
    public function verifyWebhookSignature(string $payload, string $signature): bool
    {
        $secret = config('paynexus.webhook.secret');

        if (empty($secret) || empty($signature)) {
            return false;
        }

        $expected = hash_hmac('sha256', $payload, $secret);

        return hash_equals($expected, $signature);
    }

    protected function post(string $endpoint, array $data): array
    {
        return $this->request('POST', $endpoint, $data);
    }

    protected function get(string $endpoint, array $query = []): array
    {
        return $this->request('GET', $endpoint, $query);
    }

    protected function request(string $method, string $endpoint, array $data = []): array
    {
        $http = Http::withHeaders($this->headers())
            ->timeout($this->timeout);

        if ($this->retryTimes > 0) {
            $http->retry($this->retryTimes, 100);
        }

        try {
            $url = $this->baseUrl . $endpoint;

            $response = $method === 'POST'
                ? $http->post($url, $data)
                : $http->get($url, $data);

            $result = $response->json() ?? ['success' => false, 'message' => 'Empty response'];

            if ($response->failed()) {
                $this->logError($method, $endpoint, $response->status(), $response->body(), $data);

                if ($response->status() === 401 || $response->status() === 403) {
                    throw new PayNexusApiException(
                        'Authentication failed. Check your PayNexus secret key.',
                        $response->status(),
                        null,
                        $result,
                    );
                }

                throw new PayNexusApiException(
                    "API Error: {$response->status()} - {$response->body()}",
                    $response->status(),
                    null,
                    $result,
                );
            }

            return $result;
        } catch (ConnectionException $e) {
            $this->logError($method, $endpoint, 0, $e->getMessage(), $data);
            throw new PayNexusConnectionException('Connection error: Unable to reach PayNexus API', 0, $e);
        } catch (RequestException $e) {
            $this->logError($method, $endpoint, $e->response?->status() ?? 0, $e->getMessage(), $data);
            throw new PayNexusApiException('Request error: ' . $e->getMessage(), $e->getCode(), $e);
        } catch (PayNexusApiException|PayNexusConnectionException $e) {
            throw $e;
        } catch (\Exception $e) {
            $this->logError($method, $endpoint, 0, $e->getMessage(), $data);
            throw new PayNexusApiException('Unexpected error: ' . $e->getMessage(), 0, $e);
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

    protected function logError(string $method, string $endpoint, int $status, string $body, array $payload = []): void
    {
        $channel = config('paynexus.log_channel');
        $logger = $channel ? Log::channel($channel) : Log::getFacadeRoot();

        // Sanitize payload: remove sensitive fields from logs
        $sanitized = $payload;
        if (isset($sanitized['phone'])) {
            $sanitized['phone'] = substr($sanitized['phone'], 0, 4) . '****' . substr($sanitized['phone'], -2);
        }

        $logger->error("PayNexus API Error [{$method} {$endpoint}]", [
            'status' => $status,
            'message' => $body,
            'payload' => $sanitized,
        ]);
    }
}


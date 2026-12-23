<?php

namespace PayNexus;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use PayNexus\Events\PaymentInitiated;
use PayNexus\Exceptions\PayNexusApiException;
use PayNexus\Exceptions\PayNexusAuthException;
use PayNexus\Exceptions\PayNexusConnectionException;
use PayNexus\Models\PaynexusPayment;

class PayNexusClient
{
    protected string $secretKey;
    protected string $publicKey;
    protected string $baseUrl;

    public function __construct(string $secretKey, string $baseUrl, string $publicKey = '')
    {
        $this->secretKey = $secretKey;
        $this->publicKey = $publicKey;
        $this->baseUrl = rtrim($baseUrl, '/');
    }

    // ---------------------------------------------------------------
    //  Merchant
    // ---------------------------------------------------------------

    /**
     * Get authenticated merchant information.
     */
    public function getMerchant(): array
    {
        return $this->get('/api/merchant');
    }

    /**
     * Get merchant businesses.
     */
    public function getBusinesses(): array
    {
        return $this->get('/api/merchant/businesses');
    }

    /**
     * Get merchant payment accounts.
     */
    public function getPaymentAccounts(): array
    {
        return $this->get('/api/merchant/payment-accounts');
    }

    // ---------------------------------------------------------------
    //  Payments — initiate
    // ---------------------------------------------------------------

    /**
     * Initiate an M-Pesa STK Push payment.
     *
     * This creates a payment record on PayNexus and sends an STK push
     * to the customer's phone. A local PaynexusPayment record is also
     * created so both systems stay in sync.
     *
     * If payment_account_id is not provided, the first available payment
     * account is fetched automatically via the API.
     *
     * @param array{
     *   payment_account_id?: int,
     *   amount: float|int,
     *   phone: string,
     *   country?: 'KE'|'UG'|'TZ',
     *   provider?: 'mpesa'|'airtel'|'mtn'|'vodacom',
     *   account_reference?: string,
     *   description?: string,
     *   remark?: string,
     *   metadata?: array,
     *   idempotency_key?: string
     * } $data
     */
    public function initiatePayment(array $data): array
    {
        // Check for idempotency
        $idempotencyKey = $data['idempotency_key'] ?? null;
        
        if ($idempotencyKey) {
            $existingPayment = PaynexusPayment::where('idempotency_key', $idempotencyKey)->first();
            if ($existingPayment) {
                $this->log('info', 'Returning existing payment due to idempotency key', [
                    'idempotency_key' => $idempotencyKey,
                    'reference' => $existingPayment->reference,
                ]);
                
                return [
                    'success' => true,
                    'data' => [
                        'payment_id' => $existingPayment->paynexus_payment_id,
                        'reference' => $existingPayment->reference,
                        'checkout_request_id' => $existingPayment->checkout_request_id,
                        'merchant_request_id' => $existingPayment->merchant_request_id,
                        'amount' => $existingPayment->amount,
                        'currency' => $existingPayment->currency,
                        'phone' => $existingPayment->phone,
                        'status' => $existingPayment->status,
                    ],
                    'message' => 'Payment already exists (idempotent request)',
                ];
            }
        }

        // Kenya, Uganda and Tanzania: with a country/provider, PayNexus picks the
        // matching payment account itself, so no account lookup is needed.
        $multiCountry = !empty($data['country']) || !empty($data['provider']);

        $paymentAccountId = $data['payment_account_id']
            ?? ($multiCountry ? null : $this->resolvePaymentAccountId());

        if (!$paymentAccountId && !$multiCountry) {
            return [
                'success' => false,
                'message' => 'No payment account found. Pass payment_account_id, a country (KE, UG, TZ), or ensure your merchant has at least one payment account configured in PayNexus.',
            ];
        }

        $payload = array_filter([
            'payment_account_id' => $paymentAccountId ? (int) $paymentAccountId : null,
            'country'            => isset($data['country']) ? strtoupper($data['country']) : null,
            'provider'           => $data['provider'] ?? null,
            'amount'             => $data['amount'],
            'phone'              => $data['phone'],
            'description'        => $data['description'] ?? 'Payment via PayNexus',
            'account_reference'  => $data['account_reference'] ?? null,
        ], fn ($v) => $v !== null);

        // Wrap in database transaction for atomicity
        return DB::transaction(function () use ($payload, $data, $idempotencyKey) {
            $result = $this->post('/api/payments/initiate', $payload);

            if ($result['success'] ?? false) {
                $paymentData = $result['data'] ?? [];

                $local = PaynexusPayment::create([
                    'paynexus_payment_id'  => $paymentData['payment_id'] ?? null,
                    'reference'            => $paymentData['reference'] ?? null,
                    'checkout_request_id'  => $paymentData['checkout_request_id'] ?? null,
                    'merchant_request_id'  => $paymentData['merchant_request_id'] ?? null,
                    'amount'               => $data['amount'],
                    'currency'             => $paymentData['currency'] ?? config('paynexus.currency', 'KES'),
                    'phone'                => $data['phone'],
                    'description'          => $payload['description'],
                    'status'               => 'pending',
                    'metadata'             => $data['metadata'] ?? null,
                    'idempotency_key'      => $idempotencyKey,
                ]);

                PaymentInitiated::dispatch($local);

                return $result;
            }

            // Throw exception to trigger rollback
            $this->log('error', 'Payment initiation failed, transaction will rollback', [
                'error' => $result['message'] ?? 'Unknown error',
            ]);

            throw new \RuntimeException(
                $result['message'] ?? 'Payment initiation failed'
            );
        });
    }

    /**
     * Initiate payment via the /api/mpesa/payment/initiate endpoint.
     * This endpoint also validates the phone number server-side.
     *
     * If payment_account_id is not provided, the first available payment
     * account is fetched automatically via the API.
     *
     * @param array{
     *   payment_account_id?: int,
     *   amount: float|int,
     *   phone: string,
     *   description?: string,
     *   remark?: string,
     *   metadata?: array,
     *   idempotency_key?: string
     * } $data
     */
    public function initiateMpesaPayment(array $data): array
    {
        // Check for idempotency
        $idempotencyKey = $data['idempotency_key'] ?? null;
        
        if ($idempotencyKey) {
            $existingPayment = PaynexusPayment::where('idempotency_key', $idempotencyKey)->first();
            if ($existingPayment) {
                $this->log('info', 'Returning existing payment due to idempotency key', [
                    'idempotency_key' => $idempotencyKey,
                    'reference' => $existingPayment->reference,
                ]);
                
                return [
                    'success' => true,
                    'data' => [
                        'payment_id' => $existingPayment->paynexus_payment_id,
                        'reference' => $existingPayment->reference,
                        'checkout_request_id' => $existingPayment->checkout_request_id,
                        'merchant_request_id' => $existingPayment->merchant_request_id,
                        'amount' => $existingPayment->amount,
                        'currency' => $existingPayment->currency,
                        'phone' => $existingPayment->phone,
                        'status' => $existingPayment->status,
                    ],
                    'message' => 'Payment already exists (idempotent request)',
                ];
            }
        }

        $paymentAccountId = $data['payment_account_id']
            ?? $this->resolvePaymentAccountId();

        if (!$paymentAccountId) {
            return [
                'success' => false,
                'message' => 'No payment account found. Pass payment_account_id or ensure your merchant has at least one payment account configured in PayNexus.',
            ];
        }

        $payload = [
            'payment_account_id' => (int) $paymentAccountId,
            'amount'             => $data['amount'],
            'phone'              => $data['phone'],
            'description'        => $data['description'] ?? 'Payment via PayNexus',
            'remark'             => $data['remark'] ?? 'Website Payment',
        ];

        // Wrap in database transaction for atomicity
        return DB::transaction(function () use ($payload, $data, $idempotencyKey) {
            $result = $this->post('/api/mpesa/payment/initiate', $payload);

            if ($result['success'] ?? false) {
                $paymentData = $result['data'] ?? $result;

                $local = PaynexusPayment::create([
                    'paynexus_payment_id'  => $paymentData['payment_id'] ?? null,
                    'reference'            => $paymentData['reference'] ?? null,
                    'checkout_request_id'  => $paymentData['checkout_request_id'] ?? null,
                    'merchant_request_id'  => $paymentData['merchant_request_id'] ?? null,
                    'amount'               => $data['amount'],
                    'currency'             => config('paynexus.currency', 'KES'),
                    'phone'                => $data['phone'],
                    'description'          => $payload['description'],
                    'status'               => 'pending',
                    'metadata'             => $data['metadata'] ?? null,
                    'idempotency_key'      => $idempotencyKey,
                ]);

                PaymentInitiated::dispatch($local);

                return $result;
            }

            // Throw exception to trigger rollback
            $this->log('error', 'M-Pesa payment initiation failed, transaction will rollback', [
                'error' => $result['message'] ?? 'Unknown error',
            ]);

            throw new \RuntimeException(
                $result['message'] ?? 'Payment initiation failed'
            );
        });
    }

    // ---------------------------------------------------------------
    //  Payments — status
    // ---------------------------------------------------------------

    /**
     * Get payment status by PayNexus reference (e.g. PNX…).
     */
    public function getPaymentByReference(string $reference): array
    {
        return $this->get("/api/payments/{$reference}");
    }

    /**
     * Get payment status by PayNexus payment ID.
     */
    public function getPaymentById(int $id): array
    {
        return $this->get("/api/payments/{$id}/status-by-id");
    }

    /**
     * Get payment status by checkout request ID (M-Pesa).
     * Also updates the local PaynexusPayment record.
     */
    public function getPaymentByCheckoutId(string $checkoutRequestId): array
    {
        $result = $this->postRead('/api/payments/status-by-checkout-id', [
            'checkout_request_id' => $checkoutRequestId,
        ]);

        $this->syncLocalRecord($result);

        return $result;
    }

    /**
     * Query real-time M-Pesa transaction status via PayNexus.
     * This calls into M-Pesa Daraja to get the latest status.
     */
    public function checkMpesaStatus(string $checkoutRequestId): array
    {
        $result = $this->postRead('/api/mpesa/payment/status', [
            'checkout_request_id' => $checkoutRequestId,
        ]);

        $this->syncLocalRecord($result);

        return $result;
    }

    /**
     * Poll for payment completion.
     *
     * Keeps querying PayNexus until the payment reaches a terminal
     * status (completed / failed) or the timeout is reached.
     *
     * @return array Final status response from PayNexus.
     */
    public function pollStatus(string $checkoutRequestId, ?int $intervalSeconds = null, ?int $timeoutSeconds = null): array
    {
        $interval = $intervalSeconds ?? (int) config('paynexus.polling.interval', 3);
        $timeout  = $timeoutSeconds ?? (int) config('paynexus.polling.timeout', 120);
        $start    = time();

        while (true) {
            $result = $this->getPaymentByCheckoutId($checkoutRequestId);

            $status = $result['data']['status'] ?? $result['status'] ?? null;

            if (in_array($status, ['completed', 'failed', 'timeout'], true)) {
                return $result;
            }

            if ((time() - $start) >= $timeout) {
                return [
                    'success' => false,
                    'message' => 'Polling timed out after ' . $timeout . ' seconds',
                    'last_status' => $status,
                    'data' => $result['data'] ?? [],
                ];
            }

            sleep($interval);
        }
    }

    // ---------------------------------------------------------------
    //  Payments — list
    // ---------------------------------------------------------------

    /**
     * List payments with optional filters.
     *
     * @param array{
     *   status?: string,
     *   payment_method?: string,
     *   from_date?: string,
     *   to_date?: string,
     *   per_page?: int,
     *   page?: int
     * } $filters
     */
    public function listPayments(array $filters = []): array
    {
        return $this->get('/api/payments', $filters);
    }

    // ---------------------------------------------------------------
    //  Webhooks
    // ---------------------------------------------------------------

    /**
     * Register a webhook endpoint with PayNexus.
     */
    public function registerWebhook(string $name, string $url, array $events = []): array
    {
        return $this->post('/api/webhooks/register', [
            'name'   => $name,
            'url'    => $url,
            'events' => $events,
        ]);
    }

    /**
     * List registered webhooks.
     */
    public function listWebhooks(): array
    {
        return $this->get('/api/webhooks');
    }

    /**
     * Update a webhook.
     */
    public function updateWebhook(int $id, array $data): array
    {
        return $this->put("/api/webhooks/{$id}", $data);
    }

    /**
     * Delete a webhook.
     */
    public function deleteWebhook(int $id): array
    {
        return $this->delete("/api/webhooks/{$id}");
    }

    /**
     * Verify a PayNexus webhook signature.
     */
    public function verifyWebhookSignature(string $payload, string $signature, ?string $secret = null, ?string $signatureV2 = null, ?string $timestamp = null): bool
    {
        return \PayNexus\Support\WebhookSignature::verify($payload, $signature, $secret ?? config('paynexus.webhook.secret'), $signatureV2, $timestamp);
    }

    /**
     * Countries and providers PayNexus supports.
     */
    public function countries(): array
    {
        return $this->get('/api/countries');
    }

    // ---------------------------------------------------------------
    //  Phone validation
    // ---------------------------------------------------------------

    /**
     * Validate and normalise a phone number via PayNexus.
     */
    public function validatePhone(string $phone): array
    {
        return $this->postRead('/api/mpesa/validate-phone', [
            'phone' => $phone,
        ]);
    }

    // ---------------------------------------------------------------
    //  API Keys
    // ---------------------------------------------------------------

    /**
     * List API keys for the authenticated merchant.
     */
    public function listApiKeys(): array
    {
        return $this->get('/api/api-keys');
    }

    // ---------------------------------------------------------------
    //  Invoices
    // ---------------------------------------------------------------

    /**
     * Create a new invoice.
     */
    public function createInvoice(array $data): array
    {
        return $this->post('/api/invoices', $data);
    }

    /**
     * Get invoice details.
     */
    public function getInvoice(int $id): array
    {
        return $this->get("/api/invoices/{$id}");
    }

    /**
     * List invoices with optional filters.
     */
    public function listInvoices(array $filters = []): array
    {
        return $this->get('/api/invoices', $filters);
    }

    /**
     * Update an invoice.
     */
    public function updateInvoice(int $id, array $data): array
    {
        return $this->put("/api/invoices/{$id}", $data);
    }

    /**
     * Delete an invoice.
     */
    public function deleteInvoice(int $id): array
    {
        return $this->delete("/api/invoices/{$id}");
    }

    /**
     * Send an invoice to the customer.
     */
    public function sendInvoice(int $id): array
    {
        return $this->post("/api/invoices/{$id}/send");
    }

    // ---------------------------------------------------------------
    //  Receipts
    // ---------------------------------------------------------------

    /**
     * Get receipt details.
     */
    public function getReceipt(int $id): array
    {
        return $this->get("/api/receipts/{$id}");
    }

    /**
     * List receipts with optional filters.
     */
    public function listReceipts(array $filters = []): array
    {
        return $this->get('/api/receipts', $filters);
    }

    /**
     * Resend a receipt to the customer.
     */
    public function resendReceipt(int $id): array
    {
        return $this->post("/api/receipts/{$id}/resend");
    }

    // ---------------------------------------------------------------
    //  Checkout Sessions
    // ---------------------------------------------------------------

    /**
     * Create a checkout session.
     */
    public function createCheckoutSession(array $data): array
    {
        return $this->post('/api/checkout/sessions', $data);
    }

    /**
     * Create a hosted payment page and return the redirect URL.
     *
     * This is a convenience wrapper around createCheckoutSession() that
     * returns just the hosted checkout URL for easy redirects.
     *
     * @return string The hosted payment page URL
     * @throws \RuntimeException If the checkout session creation fails
     */
    public function paymentPage(array $data): string
    {
        $result = $this->createCheckoutSession($data);

        if (!($result['success'] ?? false)) {
            throw new \RuntimeException(
                $result['message'] ?? 'Failed to create payment page'
            );
        }

        $checkoutUrl = $result['data']['checkout_url'] ?? null;

        if (!$checkoutUrl) {
            throw new \RuntimeException('Payment page URL not found in response');
        }

        return $checkoutUrl;
    }

    // ---------------------------------------------------------------
    //  Internal helpers
    // ---------------------------------------------------------------

    /**
     * Resolve a payment account ID by fetching accounts from the API.
     *
     * Returns the ID of the first available payment account, or null
     * if the merchant has no accounts configured.
     */
    protected function resolvePaymentAccountId(): ?int
    {
        $result = $this->getPaymentAccounts();

        if (!($result['success'] ?? false)) {
            return null;
        }

        $accounts = $result['data'] ?? [];

        if (empty($accounts)) {
            return null;
        }

        return (int) $accounts[0]['id'];
    }

    /**
     * Synchronise a local PaynexusPayment record with the API response.
     */
    protected function syncLocalRecord(array $result): void
    {
        if (!($result['success'] ?? false)) {
            return;
        }

        $data = $result['data'] ?? $result;
        $checkoutId = $data['checkout_request_id']
            ?? $data['provider_request_id']
            ?? null;
        $reference = $data['reference'] ?? null;

        if (!$checkoutId && !$reference) {
            return;
        }

        $local = null;

        if ($checkoutId) {
            $local = PaynexusPayment::where('checkout_request_id', $checkoutId)->first();
        }

        if (!$local && $reference) {
            $local = PaynexusPayment::where('reference', $reference)->first();
        }

        if (!$local) {
            return;
        }

        $updates = [];

        $newStatus = $data['status'] ?? null;
        if ($newStatus && $newStatus !== $local->status) {
            $updates['status'] = $newStatus;
        }

        $txnId = $data['provider_transaction_id'] ?? $data['transaction_id'] ?? null;
        if ($txnId && !$local->transaction_id) {
            $updates['transaction_id'] = $txnId;
        }

        $providerRef = $data['provider_reference'] ?? null;
        if ($providerRef) {
            $updates['provider_reference'] = $providerRef;
        }

        $pnxId = $data['id'] ?? $data['payment_id'] ?? null;
        if ($pnxId && !$local->paynexus_payment_id) {
            $updates['paynexus_payment_id'] = $pnxId;
        }

        if (!empty($updates)) {
            $local->update($updates);
        }
    }

    // ---------------------------------------------------------------
    //  HTTP transport
    // ---------------------------------------------------------------

    protected function http(): PendingRequest
    {
        $timeout = (int) config('paynexus.http.timeout', 30);
        $retries = (int) config('paynexus.http.retry_times', 2);
        $sleep   = (int) config('paynexus.http.retry_sleep', 500);

        return Http::withHeaders([
                'X-API-Key'    => $this->secretKey,
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ])
            ->timeout($timeout)
            ->retry($retries, $sleep, function (\Exception $e) {
                return $e instanceof \Illuminate\Http\Client\ConnectionException;
            });
    }

    protected function httpWithPublicKey(): PendingRequest
    {
        $timeout = (int) config('paynexus.http.timeout', 30);
        $retries = (int) config('paynexus.http.retry_times', 2);
        $sleep   = (int) config('paynexus.http.retry_sleep', 500);

        $apiKey = $this->publicKey ?: $this->secretKey;

        return Http::withHeaders([
                'X-API-Key'    => $apiKey,
                'Accept'       => 'application/json',
                'Content-Type' => 'application/json',
            ])
            ->timeout($timeout)
            ->retry($retries, $sleep, function (\Exception $e) {
                return $e instanceof \Illuminate\Http\Client\ConnectionException;
            });
    }

    protected function get(string $endpoint, array $query = []): array
    {
        return $this->request('GET', $endpoint, query: $query, usePublicKey: true);
    }

    protected function post(string $endpoint, array $data = []): array
    {
        return $this->request('POST', $endpoint, data: $data);
    }

    protected function postRead(string $endpoint, array $data = []): array
    {
        return $this->request('POST', $endpoint, data: $data, usePublicKey: true);
    }

    protected function put(string $endpoint, array $data = []): array
    {
        return $this->request('PUT', $endpoint, data: $data);
    }

    protected function delete(string $endpoint): array
    {
        return $this->request('DELETE', $endpoint);
    }

    protected function request(string $method, string $endpoint, array $data = [], array $query = [], bool $usePublicKey = false): array
    {
        $url = $this->baseUrl . $endpoint;

        try {
            $http = $usePublicKey ? $this->httpWithPublicKey() : $this->http();

            /** @var Response $response */
            $response = match (strtoupper($method)) {
                'GET'    => $http->get($url, $query),
                'POST'   => $http->post($url, $data),
                'PUT'    => $http->put($url, $data),
                'DELETE' => $http->delete($url),
                default  => throw new \InvalidArgumentException("Unsupported HTTP method: {$method}"),
            };

            $body = $response->json() ?? [];

            if ($response->status() === 401) {
                $this->log('error', "Authentication failed on {$method} {$endpoint}");
                throw new PayNexusAuthException(
                    $body['message'] ?? 'Authentication failed — check your API key.',
                    401
                );
            }

            if (!$response->successful()) {
                $this->log('error', "API error on {$method} {$endpoint}", [
                    'status' => $response->status(),
                    'body'   => $body,
                ]);
                throw new PayNexusApiException(
                    $body['message'] ?? $body['error'] ?? "API error ({$response->status()})",
                    $response->status()
                );
            }

            return $body;

        } catch (PayNexusAuthException|PayNexusApiException $e) {
            return [
                'success' => false,
                'message' => $e->getMessage(),
                'code'    => $e->getCode(),
            ];
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $this->log('error', "Connection error on {$method} {$endpoint}", [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Unable to reach PayNexus API. Check your network and base_url configuration.',
            ];
        } catch (\Exception $e) {
            $this->log('error', "Unexpected error on {$method} {$endpoint}", [
                'error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Unexpected error: ' . $e->getMessage(),
            ];
        }
    }

    protected function log(string $level, string $message, array $context = []): void
    {
        $channel = config('paynexus.log_channel');

        if ($channel) {
            Log::channel($channel)->{$level}("[PayNexus] {$message}", $context);
        } else {
            Log::{$level}("[PayNexus] {$message}", $context);
        }
    }
}

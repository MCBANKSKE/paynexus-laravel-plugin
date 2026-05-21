<?php

declare(strict_types=1);

namespace PayNexus\Services;

use PayNexus\PayNexusClient;
use Illuminate\Support\Facades\Log;

class MerchantService
{
    protected PayNexusClient $client;

    public function __construct(PayNexusClient $client)
    {
        $this->client = $client;
    }

    /**
     * Get merchant details from PayNexus API
     */
    public function getMerchantDetails(): array
    {
        try {
            $response = $this->client->getMerchant();

            Log::info('PayNexus merchant details retrieved', [
                'success' => $response['success'] ?? false,
            ]);

            return $response;
        } catch (\Exception $e) {
            Log::error('PayNexus merchant details API call failed', [
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Get merchant payment accounts from PayNexus API
     */
    public function getPaymentAccounts(): array
    {
        try {
            $response = $this->client->getPaymentAccounts();

            Log::info('PayNexus payment accounts retrieved', [
                'success' => $response['success'] ?? false,
                'has_data' => isset($response['data']),
            ]);

            return $response;
        } catch (\Exception $e) {
            Log::error('PayNexus payment accounts API call failed', [
                'error' => $e->getMessage(),
            ]);

            throw $e;
        }
    }

    /**
     * Find M-Pesa payment account from payment accounts list
     */
    public function findMpesaAccount(array $accountsResponse): ?array
    {
        if (!isset($accountsResponse['success']) || !$accountsResponse['success']) {
            return null;
        }

        if (!isset($accountsResponse['data'])) {
            return null;
        }

        foreach ($accountsResponse['data'] as $account) {
            if (isset($account['provider']) && $account['provider'] === 'mpesa') {
                Log::info('PayNexus found MPESA account', [
                    'account_id' => $account['id'],
                    'account_name' => $account['account_name'] ?? null,
                ]);

                return $account;
            }
        }

        return null;
    }
}

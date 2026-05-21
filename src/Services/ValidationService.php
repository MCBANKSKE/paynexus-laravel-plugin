<?php

declare(strict_types=1);

namespace PayNexus\Services;

use PayNexus\PayNexusClient;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

class ValidationService
{
    protected PayNexusClient $client;

    public function __construct(PayNexusClient $client)
    {
        $this->client = $client;
    }

    /**
     * Validate payment amount
     */
    public function validateAmount(float $amount): array
    {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => ['Amount must be greater than 0'],
            ]);
        }

        if ($amount > 1000000) {
            throw ValidationException::withMessages([
                'amount' => ['Amount exceeds maximum limit of 1,000,000'],
            ]);
        }

        Log::info('PayNexus amount validated', [
            'amount' => $amount,
        ]);

        return [
            'success' => true,
            'valid' => true,
            'amount' => $amount,
        ];
    }

    /**
     * Validate and normalize phone number via PayNexus API
     */
    public function validatePhone(string $phone): array
    {
        try {
            $response = $this->client->validatePhone($phone);

            Log::info('PayNexus phone validation result', [
                'phone' => $phone,
                'response' => $response,
            ]);

            if (!isset($response['success']) || !$response['success']) {
                throw ValidationException::withMessages([
                    'phone' => [$response['message'] ?? 'Phone validation failed'],
                ]);
            }

            if (!isset($response['data']) || !isset($response['data']['valid']) || !$response['data']['valid']) {
                throw ValidationException::withMessages([
                    'phone' => ['Invalid phone number'],
                ]);
            }

            return $response;
        } catch (ValidationException $e) {
            throw $e;
        } catch (\Exception $e) {
            Log::error('PayNexus phone validation API call failed', [
                'error' => $e->getMessage(),
            ]);

            throw ValidationException::withMessages([
                'phone' => ['Phone validation service unavailable'],
            ]);
        }
    }

    /**
     * Get normalized phone number from validation response
     */
    public function getNormalizedPhone(array $validationResponse, string $fallback): string
    {
        if (isset($validationResponse['data']['normalized'])) {
            return $validationResponse['data']['normalized'];
        }

        return $fallback;
    }

    /**
     * Validate payment data before initiation
     */
    public function validatePaymentData(array $data): array
    {
        $errors = [];

        // Validate amount
        if (!isset($data['amount']) || !is_numeric($data['amount'])) {
            $errors['amount'] = ['Amount is required and must be numeric'];
        } else {
            try {
                $this->validateAmount((float) $data['amount']);
            } catch (ValidationException $e) {
                $errors['amount'] = $e->errors()['amount'];
            }
        }

        // Validate phone
        if (!isset($data['phone']) || empty($data['phone'])) {
            $errors['phone'] = ['Phone number is required'];
        }

        if (!empty($errors)) {
            throw ValidationException::withMessages($errors);
        }

        return [
            'success' => true,
            'valid' => true,
        ];
    }
}

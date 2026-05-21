<?php

declare(strict_types=1);

namespace PayNexus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use PayNexus\Models\PayNexusPayment;
use PayNexus\PayNexusClient;

class PaymentPageController extends Controller
{
    public function show(Request $request): View
    {
        return view('paynexus::payment-page', [
            'amount' => $request->query('amount'),
            'description' => $request->query('description', 'Payment'),
            'reference' => $request->query('reference'),
            'currency' => $request->query('currency', config('paynexus.currency', 'KES')),
            'customer_name' => $request->query('customer_name'),
            'customer_email' => $request->query('customer_email'),
        ]);
    }

    public function initiate(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'phone' => 'required|string',
        ]);

        \Log::info('PayNexus payment initiation started', [
            'secret_key_configured' => !empty(config('paynexus.secret_key')),
            'secret_key_prefix' => substr(config('paynexus.secret_key', ''), 0, 3),
            'payment_account_id_configured' => !empty(config('paynexus.payment_account_id')),
            'base_url' => config('paynexus.base_url'),
        ]);

        $client = app(PayNexusClient::class);

        $paymentAccountId = config('paynexus.payment_account_id');
        $mpesaAccount = null;

        // Try to discover payment account via API if not configured locally
        if (empty($paymentAccountId)) {
            try {
                $accountsResponse = $client->getPaymentAccounts();

                \Log::info('PayNexus payment accounts API response', [
                    'response' => $accountsResponse,
                    'has_success' => isset($accountsResponse['success']),
                    'success_value' => $accountsResponse['success'] ?? null,
                    'has_data' => isset($accountsResponse['data']),
                ]);

                if (isset($accountsResponse['success']) && $accountsResponse['success'] && isset($accountsResponse['data'])) {
                    foreach ($accountsResponse['data'] as $account) {
                        \Log::info('PayNexus checking account', [
                            'account' => $account,
                            'provider' => $account['provider'] ?? null,
                        ]);
                        if (isset($account['provider']) && $account['provider'] === 'mpesa') {
                            $mpesaAccount = $account;
                            $paymentAccountId = $account['id'];
                            \Log::info('PayNexus found MPESA account', [
                                'account_id' => $paymentAccountId,
                                'account' => $mpesaAccount,
                            ]);
                            break;
                        }
                    }
                }
            } catch (\Exception $e) {
                \Log::error('PayNexus payment accounts API call failed', [
                    'error' => $e->getMessage(),
                    'trace' => $e->getTraceAsString(),
                ]);
                // API call failed — will fall through to check local config below
            }
        }

        if (empty($paymentAccountId)) {
            return response()->json([
                'success' => false,
                'message' => 'No M-Pesa payment account found. Ensure your API key has access to payment accounts and you have configured an M-Pesa payment account in your merchant dashboard.',
            ], 400);
        }

        // Validate phone number
        $phoneValidation = $client->validatePhone($validated['phone']);

        \Log::info('PayNexus phone validation result', [
            'phone' => $validated['phone'],
            'response' => $phoneValidation,
        ]);

        if (!isset($phoneValidation['success']) || !$phoneValidation['success']) {
            return response()->json([
                'success' => false,
                'message' => 'Phone validation failed: ' . ($phoneValidation['message'] ?? 'Unknown error'),
            ], 400);
        }

        if (!isset($phoneValidation['data']) || !isset($phoneValidation['data']['valid']) || !$phoneValidation['data']['valid']) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid phone number',
            ], 400);
        }

        $normalizedPhone = $phoneValidation['data']['normalized'] ?? $validated['phone'];

        // Determine account_reference based on account type when fetched from API
        if ($mpesaAccount !== null && isset($mpesaAccount['type'])) {
            if ($mpesaAccount['type'] === 'paybill') {
                $accountReference = $mpesaAccount['account_number'] ?? $request->input('reference', 'ORDER_' . time());
            } elseif ($mpesaAccount['type'] === 'till') {
                $accountReference = $request->input('reference', 'ORDER_' . time());
            } else {
                $accountReference = $request->input('reference', 'ORDER_' . time());
            }
        } else {
            $accountReference = $request->input('reference', 'ORDER_' . time());
        }

        $result = $client->pay([
            'payment_account_id' => (int) $paymentAccountId,
            'amount' => $validated['amount'],
            'phone' => $normalizedPhone,
            'account_reference' => $accountReference,
            'description' => $request->input('description', 'Payment via PayNexus'),
            'remark' => 'Website Payment',
        ]);

        // Persist payment locally on success
        if (isset($result['success']) && $result['success'] === true && isset($result['data'])) {
            $data = $result['data'];

            PayNexusPayment::create([
                'reference' => $data['reference'] ?? $accountReference,
                'checkout_request_id' => $data['checkout_request_id'] ?? null,
                'transaction_id' => $data['transaction_id'] ?? null,
                'amount' => $validated['amount'],
                'currency' => $data['currency'] ?? config('paynexus.currency', 'KES'),
                'phone' => $normalizedPhone,
                'description' => $request->input('description', 'Payment via PayNexus'),
                'status' => 'pending',
                'provider_reference' => $data['provider_reference'] ?? null,
                'metadata' => $data,
            ]);
        }

        return response()->json($result);
    }

    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'checkout_request_id' => 'required|string',
        ]);

        $client = app(PayNexusClient::class);
        $result = $client->status($validated['checkout_request_id']);

        // Update local record if payment reached a final state
        if (isset($result['success']) && $result['success'] === true && isset($result['data'])) {
            $data = $result['data'];
            $finalStatus = $data['status'] ?? null;

            if (in_array($finalStatus, ['completed', 'failed'], true)) {
                PayNexusPayment::where('checkout_request_id', $validated['checkout_request_id'])
                    ->update([
                        'status' => $finalStatus,
                        'transaction_id' => $data['provider_transaction_id'] ?? null,
                        'provider_reference' => $data['provider_reference'] ?? null,
                        'metadata' => $data,
                    ]);
            }
        }

        return response()->json($result);
    }
}

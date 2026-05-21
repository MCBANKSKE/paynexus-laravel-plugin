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

        $client = app(PayNexusClient::class);

        // Get payment accounts to determine account type
        $accountsResponse = $client->getPaymentAccounts();

        if (!isset($accountsResponse['success']) || !$accountsResponse['success']) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get payment accounts: ' . ($accountsResponse['message'] ?? 'Unknown error'),
            ], 400);
        }

        if (!isset($accountsResponse['data']) || !is_array($accountsResponse['data'])) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid payment accounts response format',
            ], 400);
        }

        $mpesaAccount = null;
        foreach ($accountsResponse['data'] as $account) {
            if (isset($account['provider']) && $account['provider'] === 'mpesa') {
                $mpesaAccount = $account;
                break;
            }
        }

        if (!$mpesaAccount) {
            return response()->json([
                'success' => false,
                'message' => 'No M-Pesa payment account found',
            ], 400);
        }

        // Validate phone number
        $phoneValidation = $client->validatePhone($validated['phone']);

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

        // Determine account reference based on account type
        if ($mpesaAccount['type'] === 'paybill') {
            $accountReference = $mpesaAccount['account_number'];
        } elseif ($mpesaAccount['type'] === 'till') {
            $accountReference = 'ORDER_' . time();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Unsupported payment account type: ' . $mpesaAccount['type'],
            ], 400);
        }

        $result = $client->pay([
            'payment_account_id' => $mpesaAccount['id'],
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

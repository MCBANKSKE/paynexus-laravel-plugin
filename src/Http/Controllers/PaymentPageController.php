<?php

namespace PayNexus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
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
        $request->validate([
            'amount' => 'required|numeric|min:1',
            'phone' => 'required|string',
        ]);

        $client = app(PayNexusClient::class);

        // Get payment accounts to determine account type
        $accountsResponse = $client->getPaymentAccounts();
        
        if (!isset($accountsResponse['success']) || !$accountsResponse['success']) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to get payment accounts: ' . ($accountsResponse['message'] ?? 'Unknown error')
            ], 400);
        }

        if (!isset($accountsResponse['data']) || !is_array($accountsResponse['data'])) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid payment accounts response format'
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
                'message' => 'No M-Pesa payment account found'
            ], 400);
        }

        // Validate phone number
        $phoneValidation = $client->validatePhone($request->phone);
        
        if (!isset($phoneValidation['success']) || !$phoneValidation['success']) {
            return response()->json([
                'success' => false,
                'message' => 'Phone validation failed: ' . ($phoneValidation['message'] ?? 'Unknown error')
            ], 400);
        }

        if (!isset($phoneValidation['data']) || !isset($phoneValidation['data']['valid']) || !$phoneValidation['data']['valid']) {
            return response()->json([
                'success' => false,
                'message' => 'Invalid phone number'
            ], 400);
        }
        
        $normalizedPhone = $phoneValidation['data']['normalized'] ?? $request->phone;

        // Determine account reference based on account type
        if ($mpesaAccount['type'] === 'paybill') {
            $accountReference = $mpesaAccount['account_number'];
        } elseif ($mpesaAccount['type'] === 'till') {
            $accountReference = 'ORDER_' . time();
        } else {
            return response()->json([
                'success' => false,
                'message' => 'Unsupported payment account type: ' . $mpesaAccount['type']
            ], 400);
        }

        $result = $client->pay([
            'payment_account_id' => $mpesaAccount['id'],
            'amount' => $request->amount,
            'phone' => $normalizedPhone,
            'account_reference' => $accountReference,
            'description' => $request->description ?? 'Payment via PayNexus',
            'remark' => 'Website Payment'
        ]);

        return response()->json($result);
    }

    public function status(Request $request): JsonResponse
    {
        $request->validate([
            'checkout_request_id' => 'required|string',
        ]);

        $client = app(PayNexusClient::class);
        $result = $client->status($request->checkout_request_id);

        return response()->json($result);
    }
}

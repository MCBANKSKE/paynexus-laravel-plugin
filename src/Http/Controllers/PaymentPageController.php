<?php

declare(strict_types=1);

namespace PayNexus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\View\View;
use PayNexus\Services\MerchantService;
use PayNexus\Services\ValidationService;
use PayNexus\Services\PaymentService;
use PayNexus\Services\PaymentRecordService;

class PaymentPageController extends Controller
{
    protected MerchantService $merchantService;
    protected ValidationService $validationService;
    protected PaymentService $paymentService;
    protected PaymentRecordService $paymentRecordService;

    public function __construct(
        MerchantService $merchantService,
        ValidationService $validationService,
        PaymentService $paymentService,
        PaymentRecordService $paymentRecordService
    ) {
        $this->merchantService = $merchantService;
        $this->validationService = $validationService;
        $this->paymentService = $paymentService;
        $this->paymentRecordService = $paymentRecordService;
    }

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

        // Validate amount
        $this->validationService->validateAmount((float) $validated['amount']);

        // Get or discover payment account
        $paymentAccountId = config('paynexus.payment_account_id');
        $mpesaAccount = null;

        if (empty($paymentAccountId)) {
            try {
                $accountsResponse = $this->merchantService->getPaymentAccounts();
                $mpesaAccount = $this->merchantService->findMpesaAccount($accountsResponse);

                if ($mpesaAccount !== null) {
                    $paymentAccountId = $mpesaAccount['id'];
                }
            } catch (\Exception $e) {
                \Log::error('PayNexus payment accounts API call failed', [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        if (empty($paymentAccountId)) {
            return response()->json([
                'success' => false,
                'message' => 'No M-Pesa payment account found. Ensure your API key has access to payment accounts and you have configured an M-Pesa payment account in your merchant dashboard.',
            ], 400);
        }

        // Validate phone number
        $phoneValidation = $this->validationService->validatePhone($validated['phone']);
        $normalizedPhone = $this->validationService->getNormalizedPhone($phoneValidation, $validated['phone']);

        // Prepare account reference
        $accountReference = $this->paymentService->prepareAccountReference(
            $mpesaAccount,
            $request->input('reference')
        );

        // Prepare payment data
        $paymentData = $this->paymentService->preparePaymentData(
            (int) $paymentAccountId,
            (float) $validated['amount'],
            $normalizedPhone,
            $accountReference,
            $request->input('description'),
            'Website Payment'
        );

        // Initiate payment
        $result = $this->paymentService->initiatePayment($paymentData);

        // Persist payment locally on success
        if (isset($result['success']) && $result['success'] === true && isset($result['data'])) {
            $this->paymentRecordService->createLocalPaymentRecord([
                'reference' => $result['data']['reference'] ?? $accountReference,
                'checkout_request_id' => $result['data']['checkout_request_id'] ?? null,
                'transaction_id' => $result['data']['transaction_id'] ?? null,
                'amount' => $validated['amount'],
                'currency' => $result['data']['currency'] ?? config('paynexus.currency', 'KES'),
                'phone' => $normalizedPhone,
                'description' => $request->input('description', 'Payment via PayNexus'),
                'provider_reference' => $result['data']['provider_reference'] ?? null,
                'metadata' => $result['data'],
            ]);
        }

        return response()->json($result);
    }

    public function status(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'checkout_request_id' => 'required|string',
        ]);

        $result = $this->paymentService->checkPaymentStatus($validated['checkout_request_id']);

        // Update local record if payment reached a final state
        if (isset($result['success']) && $result['success'] === true && isset($result['data'])) {
            $data = $result['data'];
            $finalStatus = $data['status'] ?? null;

            if (in_array($finalStatus, ['completed', 'failed'], true)) {
                $this->paymentRecordService->updateLocalPaymentStatus(
                    $validated['checkout_request_id'],
                    $finalStatus,
                    [
                        'transaction_id' => $data['provider_transaction_id'] ?? null,
                        'provider_reference' => $data['provider_reference'] ?? null,
                        'metadata' => $data,
                    ]
                );
            }
        }

        return response()->json($result);
    }
}

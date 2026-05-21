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

        $result = $client->pay([
            'amount' => $request->amount,
            'phone' => $request->phone,
            'description' => $request->description ?? 'Payment',
            'reference' => $request->reference ?? null,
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

<?php

namespace PayNexus\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use PayNexus\Events\CheckoutSessionCompleted;
use PayNexus\Events\InvoicePaid;
use PayNexus\Events\PaymentCompleted;
use PayNexus\Events\PaymentFailed;
use PayNexus\Events\ReceiptSent;
use PayNexus\Jobs\ProcessPayNexusWebhook;
use PayNexus\Models\PaynexusCheckoutSession;
use PayNexus\Models\PaynexusInvoice;
use PayNexus\Models\PaynexusPayment;
use PayNexus\Models\PaynexusReceipt;

class WebhookController extends Controller
{
    /**
     * Handle incoming PayNexus webhook.
     *
     * PayNexus sends:
     * {
     *   "event": "payment.completed",
     *   "timestamp": "2026-05-22T10:00:00.000000Z",
     *   "data": {
     *     "payment_id": 42,
     *     "merchant_id": 1,
     *     "reference": "PNX…",
     *     "amount": "1000.00",
     *     "currency": "KES",
     *     "phone": "254…",
     *     "status": "completed",
     *     "account_reference": "…",
     *     "checkout_request_id": "ws_CO_…",
     *     "transaction_id": "SH1234ABCDE",
     *     "provider_transaction_id": "SH1234ABCDE",
     *     "provider_reference": "…",
     *     "payer_name": "JOHN DOE",
     *     "created_at": "…",
     *     "updated_at": "…"
     *   }
     * }
     *
     * Headers:
     *   X-PayNexus-Signature: HMAC-SHA256 of JSON body
     *   X-PayNexus-Timestamp: Unix timestamp for replay protection
     */
    public function handle(Request $request): JsonResponse
    {
        // Verify signature (defense in depth - middleware also checks this)
        $signature = $request->header('X-PayNexus-Signature', '');
        $secret = config('paynexus.webhook.secret');
        
        if ($secret && !$this->verifySignature($request->getContent(), $signature, $secret)) {
            Log::warning('[PayNexus Webhook] Invalid signature', [
                'signature' => $signature,
                'ip' => $request->ip(),
            ]);
            
            return response()->json(['error' => 'Invalid signature'], 403);
        }
        
        // Verify timestamp (defense in depth - middleware also checks this)
        $timestamp = $request->header('X-PayNexus-Timestamp');
        if ($timestamp) {
            $tolerance = (int) config('paynexus.webhook.tolerance', 300);
            if (abs(time() - (int) $timestamp) > $tolerance) {
                Log::warning('[PayNexus Webhook] Timestamp outside tolerance', [
                    'timestamp' => $timestamp,
                    'ip' => $request->ip(),
                ]);
                
                return response()->json(['error' => 'Timestamp outside tolerance window'], 403);
            }
        }

        $payload = $request->all();

        $event = $payload['event'] ?? $payload['status'] ?? 'unknown';
        $data  = $payload['data'] ?? $payload;

        // Dispatch to queue if enabled, otherwise process synchronously
        if (config('paynexus.queue.webhooks', false)) {
            $queue = config('paynexus.queue.queue', 'default');
            $connection = config('paynexus.queue.connection', 'default');

            ProcessPayNexusWebhook::dispatch($payload, $event, $data)
                ->onConnection($connection)
                ->onQueue($queue);

            Log::info('[PayNexus Webhook] Dispatched to queue', [
                'event' => $event,
                'queue' => $queue,
            ]);

            return response()->json(['received' => true, 'queued' => true]);
        }

        // Synchronous processing (backwards compatible)
        $reference         = $data['reference'] ?? null;
        $checkoutRequestId = $data['checkout_request_id'] ?? null;
        $paymentId         = $data['payment_id'] ?? null;

        $local = $this->findLocalPayment($reference, $checkoutRequestId, $paymentId);

        if (!$local) {
            Log::info('[PayNexus Webhook] No local record found, creating one', [
                'reference' => $reference,
                'event'     => $event,
            ]);

            $local = PaynexusPayment::create([
                'paynexus_payment_id' => $paymentId,
                'reference'           => $reference,
                'checkout_request_id' => $checkoutRequestId,
                'transaction_id'      => $data['transaction_id'] ?? $data['provider_transaction_id'] ?? null,
                'amount'              => $data['amount'] ?? 0,
                'currency'            => $data['currency'] ?? 'KES',
                'phone'               => $data['phone'] ?? null,
                'status'              => $this->resolveStatus($event),
                'provider_reference'  => $data['provider_reference'] ?? null,
                'failure_reason'      => $data['failure_reason'] ?? null,
                'payer_name'          => $data['payer_name'] ?? null,
                'account_reference'   => $data['account_reference'] ?? null,
            ]);
        }

        match (true) {
            in_array($event, ['payment.completed', 'completed']) => $this->handleCompleted($local, $data),
            in_array($event, ['payment.failed', 'failed'])       => $this->handleFailed($local, $data),
            in_array($event, ['invoice.paid'])                   => $this->handleInvoicePaid($data),
            in_array($event, ['receipt.sent'])                    => $this->handleReceiptSent($data),
            in_array($event, ['checkout.completed'])              => $this->handleCheckoutCompleted($data),
            default => null,
        };

        return response()->json(['received' => true]);
    }

    protected function handleCompleted(PaynexusPayment $payment, array $data): void
    {
        $payment->update([
            'status'             => 'completed',
            'transaction_id'     => $data['transaction_id'] ?? $data['provider_transaction_id'] ?? $payment->transaction_id,
            'provider_reference' => $data['provider_reference'] ?? $payment->provider_reference,
            'payer_name'         => $data['payer_name'] ?? $payment->payer_name,
        ]);

        PaymentCompleted::dispatch($payment->fresh(), $data);
    }

    protected function handleFailed(PaynexusPayment $payment, array $data): void
    {
        $reason = $data['failure_reason']
            ?? $data['reason']
            ?? $data['provider_reference']
            ?? 'Unknown';

        $payment->update([
            'status'         => 'failed',
            'failure_reason' => $reason,
        ]);

        PaymentFailed::dispatch($payment->fresh(), $data, $reason);
    }

    protected function handleInvoicePaid(array $data): void
    {
        $invoiceId = $data['invoice_id'] ?? $data['id'] ?? null;

        if (!$invoiceId) {
            Log::warning('[PayNexus Webhook] Invoice paid event missing invoice_id', [
                'data' => $data,
            ]);
            return;
        }

        $invoice = PaynexusInvoice::where('paynexus_invoice_id', $invoiceId)->first();

        if (!$invoice) {
            $invoice = PaynexusInvoice::create([
                'paynexus_invoice_id' => $invoiceId,
                'invoice_number'      => $data['invoice_number'] ?? null,
                'reference'           => $data['reference'] ?? null,
                'status'              => 'paid',
                'amount'              => $data['amount'] ?? 0,
                'currency'            => $data['currency'] ?? 'KES',
                'customer_name'       => $data['customer_name'] ?? null,
                'customer_email'      => $data['customer_email'] ?? null,
                'customer_phone'      => $data['customer_phone'] ?? null,
                'line_items'          => $data['line_items'] ?? null,
                'metadata'            => $data['metadata'] ?? null,
            ]);
        } else {
            $invoice->update([
                'status' => 'paid',
            ]);
        }

        InvoicePaid::dispatch($invoice->fresh(), $data);
    }

    protected function handleReceiptSent(array $data): void
    {
        $receiptId = $data['receipt_id'] ?? $data['id'] ?? null;

        if (!$receiptId) {
            Log::warning('[PayNexus Webhook] Receipt sent event missing receipt_id', [
                'data' => $data,
            ]);
            return;
        }

        $receipt = PaynexusReceipt::where('paynexus_receipt_id', $receiptId)->first();

        if (!$receipt) {
            $receipt = PaynexusReceipt::create([
                'paynexus_receipt_id' => $receiptId,
                'receipt_number'      => $data['receipt_number'] ?? null,
                'reference'           => $data['reference'] ?? null,
                'payment_id'          => $data['payment_id'] ?? null,
                'amount'              => $data['amount'] ?? 0,
                'currency'            => $data['currency'] ?? 'KES',
                'transaction_id'      => $data['transaction_id'] ?? null,
                'customer_name'       => $data['customer_name'] ?? null,
                'customer_email'      => $data['customer_email'] ?? null,
                'items'               => $data['items'] ?? null,
                'metadata'            => $data['metadata'] ?? null,
            ]);
        }

        $receipt->update([
            'sent_at' => now(),
        ]);

        ReceiptSent::dispatch($receipt->fresh(), $data);
    }

    protected function handleCheckoutCompleted(array $data): void
    {
        $sessionId = $data['session_id'] ?? $data['id'] ?? null;

        if (!$sessionId) {
            Log::warning('[PayNexus Webhook] Checkout completed event missing session_id', [
                'data' => $data,
            ]);
            return;
        }

        $session = PaynexusCheckoutSession::where('paynexus_session_id', $sessionId)->first();

        if (!$session) {
            $session = PaynexusCheckoutSession::create([
                'paynexus_session_id' => $sessionId,
                'session_id'          => $data['session_id'] ?? null,
                'reference'           => $data['reference'] ?? null,
                'status'              => 'completed',
                'amount'              => $data['amount'] ?? 0,
                'currency'            => $data['currency'] ?? 'KES',
                'customer_email'      => $data['customer_email'] ?? null,
                'customer_phone'      => $data['customer_phone'] ?? null,
                'customer_name'       => $data['customer_name'] ?? null,
                'metadata'            => $data['metadata'] ?? null,
            ]);
        } else {
            $session->update([
                'status' => 'completed',
            ]);
        }

        CheckoutSessionCompleted::dispatch($session->fresh(), $data);
    }

    /**
     * Verify webhook signature.
     */
    protected function verifySignature(string $payload, string $signature, string $secret): bool
    {
        $request = request();

        return \PayNexus\Support\WebhookSignature::verify(
            $payload,
            $signature,
            $secret,
            $request->header('X-PayNexus-Signature-V2'),
            $request->header('X-PayNexus-Timestamp'),
        );
    }

    protected function findLocalPayment(?string $reference, ?string $checkoutRequestId, $paymentId): ?PaynexusPayment
    {
        if ($reference) {
            $record = PaynexusPayment::where('reference', $reference)->first();
            if ($record) {
                return $record;
            }
        }

        if ($checkoutRequestId) {
            $record = PaynexusPayment::where('checkout_request_id', $checkoutRequestId)->first();
            if ($record) {
                return $record;
            }
        }

        if ($paymentId) {
            $record = PaynexusPayment::where('paynexus_payment_id', $paymentId)->first();
            if ($record) {
                return $record;
            }
        }

        return null;
    }

    protected function resolveStatus(string $event): string
    {
        return match (true) {
            str_contains($event, 'completed') => 'completed',
            str_contains($event, 'failed')    => 'failed',
            default                            => 'pending',
        };
    }
}

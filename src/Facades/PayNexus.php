<?php

namespace PayNexus\Facades;

use Illuminate\Support\Facades\Facade;
use PayNexus\PayNexusClient;

/**
 * @method static array getMerchant()
 * @method static array getBusinesses()
 * @method static array getPaymentAccounts()
 * @method static array initiatePayment(array $data)
 * @method static array initiateMpesaPayment(array $data)
 * @method static array getPaymentByReference(string $reference)
 * @method static array getPaymentById(int $id)
 * @method static array getPaymentByCheckoutId(string $checkoutRequestId)
 * @method static array checkMpesaStatus(string $checkoutRequestId)
 * @method static array pollStatus(string $checkoutRequestId, ?int $intervalSeconds = null, ?int $timeoutSeconds = null)
 * @method static array listPayments(array $filters = [])
 * @method static array registerWebhook(string $name, string $url, array $events = [])
 * @method static array listWebhooks()
 * @method static array updateWebhook(int $id, array $data)
 * @method static array deleteWebhook(int $id)
 * @method static bool  verifyWebhookSignature(string $payload, string $signature, ?string $secret = null, ?string $signatureV2 = null, ?string $timestamp = null)
 * @method static array countries()
 * @method static array validatePhone(string $phone)
 * @method static array listApiKeys()
 * @method static array createInvoice(array $data)
 * @method static array getInvoice(int $id)
 * @method static array listInvoices(array $filters = [])
 * @method static array updateInvoice(int $id, array $data)
 * @method static array deleteInvoice(int $id)
 * @method static array sendInvoice(int $id)
 * @method static array getReceipt(int $id)
 * @method static array listReceipts(array $filters = [])
 * @method static array resendReceipt(int $id)
 * @method static array createCheckoutSession(array $data)
 * @method static string paymentPage(array $data)
 *
 * @see \PayNexus\PayNexusClient
 */
class PayNexus extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return PayNexusClient::class;
    }
}

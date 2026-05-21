<?php

declare(strict_types=1);

namespace PayNexus\Facades;

use Illuminate\Support\Facades\Facade;

/**
 * @method static array testConnection()
 * @method static array getMerchant()
 * @method static array getPaymentAccounts()
 * @method static array validatePhone(string $phone)
 * @method static array pay(array $data)
 * @method static array status(string $checkoutRequestId)
 * @method static string paymentPage(array $data)
 * @method static array transactions(array $filters = [])
 * @method static bool verifyWebhookSignature(string $payload, string $signature)
 *
 * @see \PayNexus\PayNexusClient
 */
class PayNexus extends Facade
{
    protected static function getFacadeAccessor(): string
    {
        return 'paynexus';
    }
}

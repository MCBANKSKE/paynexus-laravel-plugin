# Getting Started with PayNexus Laravel Plugin

Accept M-Pesa payments in your Laravel app in **5 minutes**.

## Prerequisites

- PHP 8.2+
- Laravel 11.x or 12.x
- A PayNexus merchant account ([sign up](https://paynexus.co.ke))
- API keys from your [PayNexus Dashboard](https://paynexus.co.ke/merchant/merchant-api-keys)

## Step 1: Install (30 seconds)

```bash
composer require paynexus/laravel-paynexus
```

> **⚠️ Note**: The official PayNexus documentation at `paynexus.co.ke/docs/laravel` shows an outdated package name (`paynexus/laravel`). The correct package name is `paynexus/laravel-paynexus`.

## Step 2: Configure (1 minute)

Add to your `.env` file:

```env
PAYNEXUS_SECRET_KEY=sk_your_secret_key_here
PAYNEXUS_BASE_URL=https://paynexus.co.ke
PAYNEXUS_WEBHOOK_SECRET=whsec_your_webhook_secret
```

## Step 3: Publish & Migrate (30 seconds)

```bash
php artisan vendor:publish --tag=paynexus-config
php artisan vendor:publish --tag=paynexus-migrations
php artisan migrate
```

## Step 4: Accept Your First Payment (3 minutes)

```php
use PayNexus\Facades\PayNexus;

// In your controller
public function pay(Request $request)
{
    $result = PayNexus::initiatePayment([
        'amount' => 1000,
        'phone' => '254712345678',
        'description' => 'Order #123',
    ]);

    if ($result['success']) {
        // STK Push sent! Redirect to status page
        return redirect()->route('payment.status', [
            'checkout_request_id' => $result['data']['checkout_request_id'],
        ]);
    }

    return back()->with('error', $result['message']);
}
```

## Step 5: Check Payment Status

```php
public function status(Request $request)
{
    $checkoutRequestId = $request->query('checkout_request_id');
    
    $result = PayNexus::getPaymentByCheckoutId($checkoutRequestId);
    
    return view('payment.status', [
        'status' => $result['data']['status'] ?? 'pending',
        'payment' => $result['data'],
    ]);
}
```

## Step 6: Handle Webhooks (Optional but Recommended)

The plugin automatically handles webhooks at `/paynexus/webhook`. Just register the webhook URL in your PayNexus dashboard:

**URL**: `https://yourapp.com/paynexus/webhook`

**Events to subscribe**:
- `payment.completed`
- `payment.failed`

Listen for events in your `EventServiceProvider`:

```php
use PayNexus\Events\PaymentCompleted;
use PayNexus\Events\PaymentFailed;

protected $listen = [
    PaymentCompleted::class => [
        \App\Listeners\HandlePaymentSuccess::class,
    ],
    PaymentFailed::class => [
        \App\Listeners\HandlePaymentFailure::class,
    ],
];
```

## That's It! 🎉

You're now accepting M-Pesa payments. Here's what happens:

1. **Customer initiates payment** → Your app calls `initiatePayment()`
2. **STK Push sent** → Customer receives payment prompt on phone
3. **Customer pays** → Enters M-Pesa PIN
4. **Webhook received** → Your app gets notified automatically
5. **Update your app** → Event listener marks order as paid

## Next Steps

- Read the [full README](README.md) for advanced features
- Check [EXAMPLES.md](EXAMPLES.md) for ecommerce, subscriptions, and more
- Learn about [invoices](README.md#invoices), [receipts](README.md#receipts), and [checkout sessions](README.md#checkout-sessions)

## Need Help?

- 📧 Email: support@paynexus.co.ke
- 📚 Documentation: [README.md](README.md)
- 🐛 Issues: [GitHub Issues](https://github.com/MCBANKSKE/paynexus-laravel-plugin/issues)
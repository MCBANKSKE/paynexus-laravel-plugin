# PayNexus Laravel Plugin - Integration Examples

This file provides practical examples for integrating the PayNexus Laravel plugin into your application.

## Basic Integration

### 1. Installation

```bash
composer require paynexus/laravel-paynexus
```

### 2. Configuration

Add to your `.env` file:

```env
PAYNEXUS_SECRET_KEY=sk_your_secret_key_here
PAYNEXUS_BASE_URL=https://paynexus.co.ke
PAYNEXUS_WEBHOOK_SECRET=whsec_your_webhook_secret
PAYNEXUS_CURRENCY=KES
```

Publish config and migrations:

```bash
php artisan vendor:publish --tag=paynexus-config
php artisan vendor:publish --tag=paynexus-migrations
php artisan migrate
```

### 3. Simple Payment Initiation

```php
use PayNexus\Facades\PayNexus;

// In your controller
public function initiatePayment(Request $request)
{
    $result = PayNexus::initiatePayment([
        'amount' => 1500,
        'phone' => '254712345678',
        'account_reference' => 'ORDER-123',
        'description' => 'Payment for order #123',
    ]);

    if ($result['success']) {
        $checkoutRequestId = $result['data']['checkout_request_id'];
        return response()->json([
            'success' => true,
            'checkout_request_id' => $checkoutRequestId,
        ]);
    }

    return response()->json([
        'success' => false,
        'message' => $result['message'] ?? 'Payment initiation failed',
    ], 500);
}
```

## E-commerce Integration

### Order Model with Payment Relationship

```php
// app/Models/Order.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use PayNexus\Models\PaynexusPayment;

class Order extends Model
{
    protected $fillable = [
        'user_id',
        'order_number',
        'total',
        'status',
        'customer_name',
        'customer_phone',
    ];

    public function payments()
    {
        return $this->morphMany(PaynexusPayment::class, 'payable');
    }

    public function latestPayment()
    {
        return $this->morphOne(PaynexusPayment::class, 'payable')->latestOfMany();
    }

    public function isPaid(): bool
    {
        return $this->payments()->completed()->exists();
    }

    public function markAsPaid(): void
    {
        $this->update(['status' => 'paid']);
    }
}
```

### Checkout Controller

```php
// app/Http/Controllers/CheckoutController.php
namespace App\Http\Controllers;

use App\Models\Order;
use Illuminate\Http\Request;
use PayNexus\Facades\PayNexus;
use PayNexus\Models\PaynexusPayment;

class CheckoutController extends Controller
{
    public function processPayment(Request $request)
    {
        $request->validate([
            'order_id' => 'required|exists:orders,id',
            'phone' => 'required|string',
        ]);

        $order = Order::find($request->order_id);

        // Initiate payment
        $result = PayNexus::initiatePayment([
            'amount' => $order->total,
            'phone' => $request->phone,
            'account_reference' => $order->order_number,
            'description' => "Payment for {$order->order_number}",
        ]);

        if (!$result['success']) {
            return back()->with('error', $result['message']);
        }

        // Link payment to order
        $checkoutRequestId = $result['data']['checkout_request_id'];
        $payment = PaynexusPayment::where('checkout_request_id', $checkoutRequestId)->first();

        if ($payment) {
            $payment->update([
                'payable_type' => Order::class,
                'payable_id' => $order->id,
            ]);
        }

        return redirect()->route('payment.status', [
            'checkout_request_id' => $checkoutRequestId,
        ]);
    }

    public function paymentStatus(Request $request)
    {
        $checkoutRequestId = $request->query('checkout_request_id');
        $payment = PaynexusPayment::where('checkout_request_id', $checkoutRequestId)->first();

        return view('payment.status', compact('payment'));
    }
}
```

### Event Listeners

```php
// app/Listeners/HandlePaymentSuccess.php
namespace App\Listeners;

use PayNexus\Events\PaymentCompleted;

class HandlePaymentSuccess
{
    public function handle(PaymentCompleted $event)
    {
        $payment = $event->payment;

        // Update linked order
        if ($payment->payable && method_exists($payment->payable, 'markAsPaid')) {
            $payment->payable->markAsPaid();
        }

        // Send confirmation email
        // Mail::to($payment->payable->customer_email)->send(new PaymentConfirmation($payment->payable));
    }
}
```

```php
// app/Listeners/HandlePaymentFailure.php
namespace App\Listeners;

use PayNexus\Events\PaymentFailed;

class HandlePaymentFailure
{
    public function handle(PaymentFailed $event)
    {
        $payment = $event->payment;

        // Update linked order
        if ($payment->payable) {
            $payment->payable->update(['status' => 'payment_failed']);
        }

        // Notify customer
        // Notification::send($payment->payable->user, new PaymentFailedNotification($event->reason));
    }
}
```

```php
// app/Providers/EventServiceProvider.php
protected $listen = [
    \PayNexus\Events\PaymentCompleted::class => [
        \App\Listeners\HandlePaymentSuccess::class,
    ],
    \PayNexus\Events\PaymentFailed::class => [
        \App\Listeners\HandlePaymentFailure::class,
    ],
];
```

## Subscription Integration

### Subscription Model

```php
// app/Models/Subscription.php
namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use PayNexus\Models\PaynexusPayment;

class Subscription extends Model
{
    protected $fillable = [
        'user_id',
        'plan_id',
        'status',
        'expires_at',
    ];

    public function payments()
    {
        return $this->morphMany(PaynexusPayment::class, 'payable');
    }

    public function activate()
    {
        $this->update([
            'status' => 'active',
            'expires_at' => now()->addMonth(),
        ]);
    }
}
```

### Subscription Payment

```php
// app/Http/Controllers/SubscriptionController.php
public function renew(Request $request)
{
    $subscription = $request->user()->subscription;

    $result = PayNexus::initiatePayment([
        'amount' => 1000,
        'phone' => $request->user()->phone,
        'account_reference' => "SUB-{$subscription->id}",
        'description' => 'Subscription renewal',
    ]);

    if ($result['success']) {
        $payment = PaynexusPayment::where(
            'checkout_request_id',
            $result['data']['checkout_request_id']
        )->first();

        $payment->update([
            'payable_type' => Subscription::class,
            'payable_id' => $subscription->id,
        ]);
    }

    return back();
}
```

## Manual Payment Verification

For payments that need manual verification:

```php
// app/Http/Controllers\Admin\PaymentController.php
public function verifyPayment(Request $request, $id)
{
    $payment = PaynexusPayment::findOrFail($id);

    $payment->markVerified(
        verifiedAmount: $request->verified_amount,
        verifiedPhone: $request->verified_phone,
        verificationMethod: 'manual_admin'
    );

    return back()->with('success', 'Payment verified successfully');
}

public function confirmPayment(Request $request, $id)
{
    $payment = PaynexusPayment::findOrFail($id);

    $payment->markManuallyConfirmed(auth()->user()->email);

    // Update linked order
    if ($payment->payable && method_exists($payment->payable, 'markAsPaid')) {
        $payment->payable->markAsPaid();
    }

    return back()->with('success', 'Payment confirmed successfully');
}
```

## Payment Status Polling (JavaScript)

```javascript
// resources/js/payment-status.js
function pollPaymentStatus(checkoutRequestId) {
    const interval = setInterval(async () => {
        try {
            const response = await fetch(`/api/payment/status/${checkoutRequestId}`);
            const data = await response.json();

            if (data.status === 'completed') {
                clearInterval(interval);
                window.location.href = '/payment/success';
            } else if (data.status === 'failed') {
                clearInterval(interval);
                window.location.href = '/payment/failed';
            }
        } catch (error) {
            console.error('Error checking payment status:', error);
        }
    }, 3000); // Check every 3 seconds
}

// Usage
pollPaymentStatus('ws_CO_123456789');
```

## Webhook Handler (Custom)

If you need custom webhook handling:

```php
// app/Http/Controllers/CustomWebhookController.php
namespace App\Http\Controllers;

use Illuminate\Http\Request;
use PayNexus\Facades\PayNexus;
use PayNexus\Models\PaynexusPayment;

class CustomWebhookController extends Controller
{
    public function handle(Request $request)
    {
        // Verify signature
        $signature = $request->header('X-PayNexus-Signature');
        $payload = $request->getContent();
        $secret = config('paynexus.webhook.secret');

        $expected = hash_hmac('sha256', $payload, $secret);

        if (!hash_equals($expected, $signature)) {
            return response()->json(['error' => 'Invalid signature'], 403);
        }

        $data = $request->all();
        $event = $data['event'] ?? 'unknown';

        // Find or create payment
        $payment = PaynexusPayment::where(
            'reference',
            $data['data']['reference'] ?? null
        )->first();

        if (!$payment) {
            $payment = PaynexusPayment::create([
                'reference' => $data['data']['reference'],
                'amount' => $data['data']['amount'],
                'status' => $event === 'payment.completed' ? 'completed' : 'failed',
            ]);
        }

        // Handle event
        if ($event === 'payment.completed') {
            $payment->markCompleted(
                $data['data']['transaction_id'] ?? null,
                $data['data']['provider_reference'] ?? null
            );
        }

        return response()->json(['received' => true]);
    }
}
```

## Testing

### Test Payment Initiation

```php
// tests/Feature/PaymentTest.php
use PayNexus\Facades\PayNexus;

test('payment can be initiated', function () {
    // Mock the HTTP client
    Http::fake([
        'paynexus.co.ke/*' => Http::response([
            'success' => true,
            'data' => [
                'payment_id' => 123,
                'reference' => 'PNXTEST',
                'checkout_request_id' => 'ws_CO_test',
            ],
        ]),
    ]);

    $result = PayNexus::initiatePayment([
        'amount' => 1000,
        'phone' => '254712345678',
        'account_reference' => 'TEST',
    ]);

    expect($result['success'])->toBeTrue();
    expect($result['data']['checkout_request_id'])->toBe('ws_CO_test');
});
```

## Error Handling

```php
try {
    $result = PayNexus::initiatePayment([
        'amount' => 1000,
        'phone' => '254712345678',
        'account_reference' => 'TEST',
    ]);

    if (!$result['success']) {
        Log::error('Payment initiation failed', [
            'message' => $result['message'],
            'error' => $result['error'] ?? null,
        ]);
        return back()->with('error', 'Payment failed. Please try again.');
    }

} catch (\PayNexus\Exceptions\PayNexusAuthException $e) {
    Log::error('Authentication error', ['message' => $e->getMessage()]);
    return back()->with('error', 'API authentication failed. Check your API keys.');

} catch (\PayNexus\Exceptions\PayNexusConnectionException $e) {
    Log::error('Connection error', ['message' => $e->getMessage()]);
    return back()->with('error', 'Could not connect to payment gateway. Please try again.');

} catch (\PayNexus\Exceptions\PayNexusApiException $e) {
    Log::error('API error', ['message' => $e->getMessage()]);
    return back()->with('error', 'Payment gateway error. Please try again.');
}
```

## Routes

```php
// routes/web.php
use App\Http\Controllers\CheckoutController;
use App\Http\Controllers\SubscriptionController;

Route::middleware(['auth'])->group(function () {
    Route::post('/checkout/payment', [CheckoutController::class, 'processPayment'])
        ->name('checkout.payment');
    Route::get('/payment/status', [CheckoutController::class, 'paymentStatus'])
        ->name('payment.status');
    Route::post('/subscription/renew', [SubscriptionController::class, 'renew'])
        ->name('subscription.renew');
});

// Webhook route (automatically registered by plugin at /paynexus/webhook)
// Or custom webhook:
Route::post('/webhooks/paynexus', [CustomWebhookController::class, 'handle'])
    ->withoutMiddleware([\App\Http\Middleware\VerifyCsrfToken::class]);
```

## Blade Template Example

```blade
{{-- resources/views/payment/status.blade.php --}}
@extends('layouts.app')

@section('content')
<div class="max-w-md mx-auto mt-10">
    @if ($payment->isPending())
        <div class="bg-yellow-50 border border-yellow-200 rounded-lg p-6">
            <div class="flex items-center justify-center mb-4">
                <div class="animate-spin rounded-full h-12 w-12 border-b-2 border-yellow-600"></div>
            </div>
            <h2 class="text-xl font-semibold text-yellow-800 text-center">
                Waiting for Payment
            </h2>
            <p class="text-yellow-700 text-center mt-2">
                Please check your phone and enter your M-Pesa PIN.
            </p>
        </div>
    @elseif ($payment->isCompleted())
        <div class="bg-green-50 border border-green-200 rounded-lg p-6">
            <div class="text-center mb-4">
                <svg class="w-16 h-16 text-green-600 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"></path>
                </svg>
            </div>
            <h2 class="text-xl font-semibold text-green-800 text-center">
                Payment Successful!
            </h2>
            <p class="text-green-700 text-center mt-2">
                Amount: KES {{ number_format($payment->amount, 2) }}
            </p>
            @if ($payment->transaction_id)
                <p class="text-green-700 text-center">
                    Transaction ID: {{ $payment->transaction_id }}
                </p>
            @endif
        </div>
    @elseif ($payment->isFailed())
        <div class="bg-red-50 border border-red-200 rounded-lg p-6">
            <div class="text-center mb-4">
                <svg class="w-16 h-16 text-red-600 mx-auto" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"></path>
                </svg>
            </div>
            <h2 class="text-xl font-semibold text-red-800 text-center">
                Payment Failed
            </h2>
            <p class="text-red-700 text-center mt-2">
                {{ $payment->failure_reason ?? 'Payment could not be completed' }}
            </p>
            @if ($payment->canRetry())
                <div class="text-center mt-4">
                    <a href="{{ route('checkout.payment', ['order_id' => $payment->payable_id]) }}"
                       class="inline-block bg-red-600 text-white px-6 py-2 rounded-lg">
                        Try Again
                    </a>
                </div>
            @endif
        </div>
    @endif
</div>
@endsection
```

## Configuration Options

### Custom Webhook Path

```env
PAYNEXUS_WEBHOOK_PATH=/custom/webhook/path
```

### Custom Polling Settings

```env
PAYNEXUS_POLL_INTERVAL=5  # Check every 5 seconds
PAYNEXUS_POLL_TIMEOUT=180 # Timeout after 3 minutes
```

### HTTP Client Settings

```env
PAYNEXUS_HTTP_TIMEOUT=60      # 60 second timeout
PAYNEXUS_HTTP_RETRIES=3        # Retry 3 times
PAYNEXUS_HTTP_RETRY_SLEEP=1000 # Wait 1 second between retries
```

### Custom Log Channel

```env
PAYNEXUS_LOG_CHANNEL=paynexus
```

Then in `config/logging.php`:

```php
'channels' => [
    'paynexus' => [
        'driver' => 'daily',
        'path' => storage_path('logs/paynexus.log'),
        'level' => 'info',
    ],
],
```

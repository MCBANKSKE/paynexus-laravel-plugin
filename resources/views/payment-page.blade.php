<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>Pay {{ $currency }} {{ number_format($amount ?? 0, 2) }} — PayNexus</title>
    <script src="https://cdn.tailwindcss.com"></script>
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/5.15.3/css/all.min.css">
</head>
<body class="min-h-screen bg-gray-50 flex items-center justify-center p-4">
    <div class="w-full max-w-md">
        <div class="bg-white rounded-2xl shadow-xl p-8">
            <div class="text-center mb-6">
                <div class="mx-auto mb-3 flex h-12 w-12 items-center justify-center rounded-xl bg-blue-50">
                    <i class="fas fa-credit-card text-xl text-blue-600"></i>
                </div>
                <h1 class="text-xl font-bold text-gray-900">{{ $description }}</h1>
                @if($amount)
                <p class="mt-2 text-3xl font-bold text-blue-600">{{ $currency }} {{ number_format($amount, 2) }}</p>
                @endif
            </div>

            <form id="payment-form" class="space-y-4">
                @csrf
                <input type="hidden" name="amount" value="{{ $amount }}">
                <input type="hidden" name="description" value="{{ $description }}">
                <input type="hidden" name="reference" value="{{ $reference }}">

                @if($customer_name)
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Name</label>
                    <input type="text" value="{{ $customer_name }}" readonly class="w-full rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-700">
                </div>
                @endif

                @if($customer_email)
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Email</label>
                    <input type="email" value="{{ $customer_email }}" readonly class="w-full rounded-lg border border-gray-200 bg-gray-50 px-4 py-2.5 text-sm text-gray-700">
                </div>
                @endif

                @if(!$amount)
                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">Amount ({{ $currency }})</label>
                    <input type="number" name="amount" min="1" step="0.01" required class="w-full rounded-lg border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200">
                </div>
                @endif

                <div>
                    <label class="block text-sm font-medium text-gray-700 mb-1">M-Pesa Phone Number</label>
                    <input type="tel" name="phone" placeholder="0746990866" required class="w-full rounded-lg border border-gray-300 px-4 py-2.5 text-sm focus:border-blue-500 focus:ring-2 focus:ring-blue-200">
                </div>

                <button type="submit" id="pay-btn" class="w-full rounded-lg bg-blue-600 py-3 text-sm font-semibold text-white shadow-md hover:bg-blue-700 transition disabled:opacity-50">
                    <i class="fas fa-lock mr-1"></i> Pay via M-Pesa
                </button>
            </form>

            <div id="status" class="mt-4 hidden"></div>

            <div class="mt-6 flex items-center justify-center gap-3 text-xs text-gray-400">
                <span><i class="fas fa-lock"></i> Encrypted</span>
                <span><i class="fas fa-shield-alt"></i> Secure</span>
                <span>Powered by PayNexus</span>
            </div>
        </div>
    </div>

    <script>
    document.getElementById('payment-form').addEventListener('submit', function(e) {
        e.preventDefault();
        const btn = document.getElementById('pay-btn');
        const status = document.getElementById('status');
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Sending...';

        const formData = new FormData(this);
        const data = Object.fromEntries(formData);

        fetch('{{ route("paynexus.pay.initiate") }}', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
            body: JSON.stringify(data),
        })
        .then(r => r.json())
        .then(result => {
            if (result.success) {
                btn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Processing...';
                status.className = 'mt-4 p-3 rounded-lg bg-blue-50 text-sm text-blue-700 text-center';
                status.textContent = 'Check your phone for the M-Pesa prompt.';
                if (result.checkout_request_id) pollStatus(result.checkout_request_id);
            } else {
                showError(result.message || 'Payment failed');
            }
        })
        .catch(() => showError('Network error'));

        function pollStatus(id) {
            const interval = setInterval(() => {
                fetch('{{ route("paynexus.pay.status") }}?checkout_request_id=' + id, {
                    headers: { 'Accept': 'application/json' },
                })
                .then(r => r.json())
                .then(data => {
                    if (data.status === 'completed') {
                        clearInterval(interval);
                        status.className = 'mt-4 p-3 rounded-lg bg-green-50 text-sm text-green-700 text-center';
                        status.textContent = 'Payment successful!';
                        btn.innerHTML = '<i class="fas fa-check"></i> Paid';
                    } else if (data.status === 'failed') {
                        clearInterval(interval);
                        showError(data.message || 'Payment failed');
                    }
                });
            }, 3000);
        }

        function showError(msg) {
            status.className = 'mt-4 p-3 rounded-lg bg-red-50 text-sm text-red-700 text-center';
            status.textContent = msg;
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-lock"></i> Pay via M-Pesa';
        }
    });
    </script>
</body>
</html>

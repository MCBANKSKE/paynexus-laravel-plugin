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
                status.innerHTML = '<i class="fas fa-mobile-alt mr-2"></i>Check your phone for the M-Pesa prompt.';
                status.classList.remove('hidden');
                if (result.checkout_request_id) pollStatus(result.checkout_request_id);
            } else {
                showError(result.message || 'Payment failed', result.details || '');
            }
        })
        .catch((error) => showError('Network error. Please try again.', error.message || ''));

        function pollStatus(id) {
            const interval = setInterval(() => {
                fetch('{{ route("paynexus.pay.status") }}?checkout_request_id=' + id, {
                    headers: { 'Accept': 'application/json' },
                })
                .then(r => r.json())
                .then(data => {
                    const statusData = data.data || data;
                    if (statusData.status === 'completed') {
                        clearInterval(interval);
                        showSuccess(statusData);
                    } else if (statusData.status === 'failed') {
                        clearInterval(interval);
                        showError(statusData.message || data.message || 'Payment failed', statusData.details || statusData.reason || '');
                    }
                })
                .catch((error) => {
                    clearInterval(interval);
                    showError('Error checking payment status', error.message || '');
                });
            }, 3000);
        }

        function showSuccess(data) {
            status.className = 'mt-4 p-4 rounded-lg bg-green-50 border border-green-200';
            let successHtml = '<div class="text-center">';
            successHtml += '<i class="fas fa-check-circle text-3xl text-green-600 mb-2"></i>';
            successHtml += '<p class="text-green-700 font-semibold">Payment Successful!</p>';
            if (data.amount) {
                successHtml += '<p class="text-green-600 text-sm mt-1">Amount: ' + data.currency + ' ' + parseFloat(data.amount).toFixed(2) + '</p>';
            }
            if (data.transaction_id || data.mpesa_receipt) {
                successHtml += '<p class="text-green-600 text-xs mt-1">Receipt: ' + (data.transaction_id || data.mpesa_receipt) + '</p>';
            }
            successHtml += '</div>';
            status.innerHTML = successHtml;
            status.classList.remove('hidden');
            btn.innerHTML = '<i class="fas fa-check"></i> Paid';
            btn.className = 'w-full rounded-lg bg-green-600 py-3 text-sm font-semibold text-white shadow-md';
            btn.disabled = true;
        }

        function showError(msg, details) {
            status.className = 'mt-4 p-4 rounded-lg bg-red-50 border border-red-200';
            let errorHtml = '<div class="text-center">';
            errorHtml += '<i class="fas fa-times-circle text-3xl text-red-600 mb-2"></i>';
            errorHtml += '<p class="text-red-700 font-semibold">' + msg + '</p>';
            if (details) {
                errorHtml += '<p class="text-red-600 text-xs mt-2">' + details + '</p>';
            }
            errorHtml += '</div>';
            status.innerHTML = errorHtml;
            status.classList.remove('hidden');
            btn.disabled = false;
            btn.innerHTML = '<i class="fas fa-lock"></i> Pay via M-Pesa';
            btn.className = 'w-full rounded-lg bg-blue-600 py-3 text-sm font-semibold text-white shadow-md hover:bg-blue-700 transition';
        }
    });
    </script>
</body>
</html>

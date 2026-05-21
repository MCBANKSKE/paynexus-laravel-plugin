<button
    {{ $attributes->merge(['type' => 'button', 'class' => 'paynexus-pay-btn']) }}
    onclick="window.open('{{ route('paynexus.pay') }}?amount={{ $amount }}&description={{ urlencode($description) }}&reference={{ urlencode($reference) }}&currency={{ $currency }}', '_blank', 'width=480,height=640')"
>
    {{ $slot }}
</button>

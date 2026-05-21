<?php

declare(strict_types=1);

namespace PayNexus\Views\Components;

use Illuminate\View\Component;
use Illuminate\View\View;

class PayButton extends Component
{
    public function __construct(
        public float $amount,
        public string $phone = '',
        public string $description = 'Payment',
        public string $reference = '',
        public string $currency = 'KES',
    ) {}

    public function render(): View
    {
        return view('paynexus::components.pay-button');
    }
}

<?php

namespace PayNexus\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use PayNexus\Models\PaynexusPayment;

class PaymentInitiated
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PaynexusPayment $payment,
    ) {}
}

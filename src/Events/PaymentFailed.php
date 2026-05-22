<?php

namespace PayNexus\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use PayNexus\Models\PaynexusPayment;

class PaymentFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PaynexusPayment $payment,
        public array $payload,
        public ?string $reason = null,
    ) {}
}

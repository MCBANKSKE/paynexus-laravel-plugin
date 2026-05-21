<?php

declare(strict_types=1);

namespace PayNexus\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentCompleted
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public array $payload,
        public string $transactionId,
        public float $amount,
        public string $phone,
        public ?string $reference = null,
    ) {}
}

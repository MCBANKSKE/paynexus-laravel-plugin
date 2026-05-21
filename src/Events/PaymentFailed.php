<?php

declare(strict_types=1);

namespace PayNexus\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class PaymentFailed
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public array $payload,
        public string $reason,
        public ?string $reference = null,
    ) {}
}

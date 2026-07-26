<?php

namespace PayNexus\Events;

use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;
use PayNexus\Models\PaynexusReceipt;

class ReceiptSent
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    /**
     * Create a new event instance.
     */
    public function __construct(
        public PaynexusReceipt $receipt,
        public array $payload = []
    ) {}
}
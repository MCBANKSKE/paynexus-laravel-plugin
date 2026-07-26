<?php

namespace PayNexus\Models;

use Illuminate\Database\Eloquent\Model;

class PaynexusReceipt extends Model
{
    protected $table = 'paynexus_receipts';

    protected $fillable = [
        'paynexus_receipt_id',
        'receipt_number',
        'reference',
        'payment_id',
        'amount',
        'currency',
        'payment_method',
        'transaction_id',
        'customer_name',
        'customer_email',
        'customer_phone',
        'items',
        'sent_at',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'sent_at' => 'datetime',
        'items' => 'array',
        'metadata' => 'array',
    ];

    // ---------------------------------------------------------------
    //  Scopes
    // ---------------------------------------------------------------

    public function scopeSent($query)
    {
        return $query->whereNotNull('sent_at');
    }

    public function scopeForPayment($query, int $paymentId)
    {
        return $query->where('payment_id', $paymentId);
    }

    // ---------------------------------------------------------------
    //  Helpers
    // ---------------------------------------------------------------

    public function isSent(): bool
    {
        return !is_null($this->sent_at);
    }

    public function markAsSent(): self
    {
        $this->update([
            'sent_at' => now(),
        ]);

        return $this;
    }
}
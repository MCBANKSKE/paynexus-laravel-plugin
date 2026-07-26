<?php

namespace PayNexus\Models;

use Illuminate\Database\Eloquent\Model;

class PaynexusInvoice extends Model
{
    protected $table = 'paynexus_invoices';

    protected $fillable = [
        'paynexus_invoice_id',
        'invoice_number',
        'reference',
        'status',
        'amount',
        'currency',
        'tax_amount',
        'total_amount',
        'due_date',
        'sent_at',
        'paid_at',
        'customer_name',
        'customer_email',
        'customer_phone',
        'billing_address',
        'line_items',
        'notes',
        'metadata',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'total_amount' => 'decimal:2',
        'due_date' => 'datetime',
        'sent_at' => 'datetime',
        'paid_at' => 'datetime',
        'line_items' => 'array',
        'metadata' => 'array',
    ];

    // ---------------------------------------------------------------
    //  Scopes
    // ---------------------------------------------------------------

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeSent($query)
    {
        return $query->where('status', 'sent');
    }

    public function scopePaid($query)
    {
        return $query->where('status', 'paid');
    }

    public function scopeOverdue($query)
    {
        return $query->where('status', 'overdue');
    }

    // ---------------------------------------------------------------
    //  Helpers
    // ---------------------------------------------------------------

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isSent(): bool
    {
        return $this->status === 'sent';
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function isOverdue(): bool
    {
        return $this->status === 'overdue';
    }

    public function markAsSent(): self
    {
        $this->update([
            'status' => 'sent',
            'sent_at' => now(),
        ]);

        return $this;
    }

    public function markAsPaid(): self
    {
        $this->update([
            'status' => 'paid',
            'paid_at' => now(),
        ]);

        return $this;
    }

    public function markAsOverdue(): self
    {
        $this->update([
            'status' => 'overdue',
        ]);

        return $this;
    }
}
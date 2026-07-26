<?php

namespace PayNexus\Models;

use Illuminate\Database\Eloquent\Model;

class PaynexusCheckoutSession extends Model
{
    protected $table = 'paynexus_checkout_sessions';

    protected $fillable = [
        'paynexus_session_id',
        'session_id',
        'reference',
        'status',
        'amount',
        'currency',
        'customer_email',
        'customer_phone',
        'customer_name',
        'success_url',
        'cancel_url',
        'metadata',
        'expires_at',
    ];

    protected $casts = [
        'amount' => 'decimal:2',
        'expires_at' => 'datetime',
        'metadata' => 'array',
    ];

    // ---------------------------------------------------------------
    //  Scopes
    // ---------------------------------------------------------------

    public function scopeActive($query)
    {
        return $query->where('status', 'active');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeExpired($query)
    {
        return $query->where('status', 'expired');
    }

    // ---------------------------------------------------------------
    //  Helpers
    // ---------------------------------------------------------------

    public function isActive(): bool
    {
        return $this->status === 'active';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isExpired(): bool
    {
        return $this->status === 'expired';
    }

    public function markAsCompleted(): self
    {
        $this->update([
            'status' => 'completed',
        ]);

        return $this;
    }

    public function markAsExpired(): self
    {
        $this->update([
            'status' => 'expired',
        ]);

        return $this;
    }
}
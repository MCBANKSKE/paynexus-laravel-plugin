<?php

namespace PayNexus\Models;

use Illuminate\Database\Eloquent\Model;

class PaynexusPayment extends Model
{
    protected $table = 'paynexus_payments';

    protected $fillable = [
        'paynexus_payment_id',
        'reference',
        'checkout_request_id',
        'merchant_request_id',
        'transaction_id',
        'amount',
        'currency',
        'phone',
        'description',
        'account_reference',
        'status',
        'provider_reference',
        'failure_reason',
        'payer_name',
        'verified_amount',
        'verified_phone',
        'verified_date',
        'verification_method',
        'user_message',
        'retry_possible',
        'confirmed_manually',
        'confirmed_at',
        'confirmed_by',
        'metadata',
        'payable_type',
        'payable_id',
        'idempotency_key',
    ];

    protected $casts = [
        'amount'         => 'decimal:2',
        'verified_amount' => 'decimal:2',
        'verified_date'  => 'datetime',
        'confirmed_at'   => 'datetime',
        'metadata'       => 'array',
        'retry_possible' => 'boolean',
        'confirmed_manually' => 'boolean',
    ];

    // ---------------------------------------------------------------
    //  Polymorphic relationship (optional)
    // ---------------------------------------------------------------

    /**
     * The owning model (e.g. Order, Subscription, Invoice).
     *
     * Usage:
     *   $payment = PaynexusPayment::find(1);
     *   $payment->payable; // → App\Models\Order instance
     */
    public function payable()
    {
        return $this->morphTo();
    }

    // ---------------------------------------------------------------
    //  Scopes
    // ---------------------------------------------------------------

    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    public function scopeCompleted($query)
    {
        return $query->where('status', 'completed');
    }

    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    public function scopeForPhone($query, string $phone)
    {
        return $query->where('phone', $phone);
    }

    // ---------------------------------------------------------------
    //  Helpers
    // ---------------------------------------------------------------

    public function isPending(): bool
    {
        return $this->status === 'pending';
    }

    public function isCompleted(): bool
    {
        return $this->status === 'completed';
    }

    public function isFailed(): bool
    {
        return $this->status === 'failed';
    }

    public function isTerminal(): bool
    {
        return in_array($this->status, ['completed', 'failed', 'timeout'], true);
    }

    /**
     * Mark the payment as completed.
     */
    public function markCompleted(?string $transactionId = null, ?string $providerReference = null): self
    {
        $this->update(array_filter([
            'status'             => 'completed',
            'transaction_id'     => $transactionId,
            'provider_reference' => $providerReference,
        ]));

        return $this;
    }

    /**
     * Mark the payment as failed.
     */
    public function markFailed(?string $reason = null): self
    {
        $this->update(array_filter([
            'status'         => 'failed',
            'failure_reason' => $reason,
        ]));

        return $this;
    }

    /**
     * Mark the payment as verified with provider data.
     */
    public function markVerified(
        ?float $verifiedAmount = null,
        ?string $verifiedPhone = null,
        ?string $verificationMethod = null
    ): self {
        $this->update(array_filter([
            'verified_amount'     => $verifiedAmount,
            'verified_phone'      => $verifiedPhone,
            'verified_date'        => now(),
            'verification_method'  => $verificationMethod,
        ]));

        return $this;
    }

    /**
     * Mark the payment as manually confirmed.
     */
    public function markManuallyConfirmed(string $confirmedBy): self
    {
        $this->update([
            'confirmed_manually' => true,
            'confirmed_at'       => now(),
            'confirmed_by'       => $confirmedBy,
        ]);

        return $this;
    }

    /**
     * Check if payment can be retried.
     */
    public function canRetry(): bool
    {
        return $this->retry_possible && $this->isFailed();
    }

    /**
     * Check if payment is verified.
     */
    public function isVerified(): bool
    {
        return !empty($this->verified_date);
    }

    /**
     * Check if payment was manually confirmed.
     */
    public function isManuallyConfirmed(): bool
    {
        return $this->confirmed_manually;
    }
}

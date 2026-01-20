<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Transaction extends Model
{
    protected $fillable = [
        'tenant_id',
        'reference',
        'email',
        'amount',
        'currency',
        'status',
        'channel',
        'gateway_response',
        'metadata',
        'raw_payload',
        'paid_at',
        'paystack_access_code',
        'authorization_url',
        'webhook_processed',
    ];

    protected $casts = [
        'metadata' => 'array',
        'raw_payload' => 'array',
        'paid_at' => 'datetime',
        'webhook_processed' => 'boolean',
        'amount' => 'decimal:2',
    ];

    /**
     * Get the tenant that owns this transaction
     */
    public function tenant()
    {
        return $this->belongsTo(Tenant::class);
    }

    /**
     * Scope to get successful transactions
     */
    public function scopeSuccessful($query)
    {
        return $query->where('status', 'successful');
    }

    /**
     * Scope to get pending transactions
     */
    public function scopePending($query)
    {
        return $query->where('status', 'pending');
    }

    /**
     * Scope to get failed transactions
     */
    public function scopeFailed($query)
    {
        return $query->where('status', 'failed');
    }

    /**
     * Check if transaction is successful
     */
    public function isSuccessful(): bool
    {
        return $this->status === 'successful';
    }

    /**
     * Check if transaction is pending
     */
    public function isPending(): bool
    {
        return $this->status === 'pending';
    }
}

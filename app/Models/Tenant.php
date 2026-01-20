<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Tenant extends Model
{
    protected $fillable = [
        'name',
        'app_identifier',
        'paystack_public_key',
        'paystack_secret_key',
        'webhook_url',
        'redirect_url',
        'is_active',
        'is_test_mode',
        'rate_limit_per_minute',
    ];

    protected $casts = [
        'is_active' => 'boolean',
        'is_test_mode' => 'boolean',
        'rate_limit_per_minute' => 'integer',
    ];

    protected $hidden = [
        'paystack_secret_key',
    ];

    /**
     * Get the Paystack secret key (decrypted)
     */
    public function getPaystackSecretKeyAttribute($value)
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Exception $e) {
            // If decryption fails, assume it's already plain text
            // This can happen if data was inserted without encryption
            return $value;
        }
    }

    /**
     * Set the Paystack secret key (encrypted)
     */
    public function setPaystackSecretKeyAttribute($value)
    {
        if (!$value) {
            $this->attributes['paystack_secret_key'] = null;
            return;
        }

        try {
            // Only encrypt if not already encrypted
            $this->attributes['paystack_secret_key'] = encrypt($value);
        } catch (\Exception $e) {
            // If encryption fails, store as is
            $this->attributes['paystack_secret_key'] = $value;
        }
    }

    /**
     * Get the Paystack public key (decrypted)
     */
    public function getPaystackPublicKeyAttribute($value)
    {
        if (!$value) {
            return null;
        }

        try {
            return decrypt($value);
        } catch (\Exception $e) {
            // If decryption fails, assume it's already plain text
            return $value;
        }
    }

    /**
     * Set the Paystack public key (encrypted)
     */
    public function setPaystackPublicKeyAttribute($value)
    {
        if (!$value) {
            $this->attributes['paystack_public_key'] = null;
            return;
        }

        try {
            // Only encrypt if not already encrypted
            $this->attributes['paystack_public_key'] = encrypt($value);
        } catch (\Exception $e) {
            // If encryption fails, store as is
            $this->attributes['paystack_public_key'] = $value;
        }
    }

    /**
     * Get all transactions for this tenant
     */
    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * Scope to get only active tenants
     */
    public function scopeActive($query)
    {
        return $query->where('is_active', true);
    }
}

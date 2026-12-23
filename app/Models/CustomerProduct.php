<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One product a customer uses: a RehoPOS shop, a PillPointOne pharmacy, a pushsms account, an offline
 * licence, the communication workspace... Written by the product's own signed reports, or by staff.
 * Unique on (product_key, external_ref): the same shop is never listed twice.
 */
class CustomerProduct extends Model
{
    /** product_key => name shown to people */
    public const PRODUCTS = [
        'rehopos' => 'RehoPOS',
        'rehopos_offline' => 'RehoPOS (offline)',
        'pillpointone' => 'PillPointOne',
        'pms_offline' => 'PillPointOne (offline)',
        'pushsms' => 'PushSMS',
        'daycare' => 'DaycareMIS',
        'afyadigito' => 'AfyaDigito',
        'workspace' => 'RehoSpace Workspace',
    ];

    public const STATUSES = ['trial', 'active', 'expired', 'suspended', 'cancelled'];

    protected $guarded = ['id'];

    protected $casts = [
        'meta' => 'array',
        'expires_at' => 'datetime',
        'reported_at' => 'datetime',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function productName(): string
    {
        return self::PRODUCTS[$this->product_key] ?? ucfirst(str_replace('_', ' ', $this->product_key));
    }

    /** Status after the expiry date is taken into account. */
    public function currentStatus(): string
    {
        if (in_array($this->status, ['active', 'trial'], true) && $this->expires_at && $this->expires_at->isPast()) {
            return 'expired';
        }

        return $this->status;
    }
}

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
        'afyadigito' => 'TeleHealth', // renamed from AfyaDigito 1 Jan 2027; the key stays
        'pango' => 'Pango',
        'workspace' => 'RehoSpace Workspace',
    ];

    public const STATUSES = ['trial', 'active', 'expired', 'suspended', 'cancelled'];

    /**
     * "More from RehoSpace" on the account page: products the customer does not use yet.
     * key => [family (keys that count as having it), Swahili line, English line, address]
     */
    public const MORE = [
        'rehopos' => [['rehopos', 'rehopos_offline'], 'Mauzo, stoo na risiti za duka lako kwenye simu.', 'Sales, stock and receipts for your shop, on your phone.', 'https://rehopos.com/register'],
        'pillpointone' => [['pillpointone', 'pms_offline'], 'Mfumo wa duka la dawa: dawa, muda wa kuisha na mauzo.', 'For pharmacies: medicines, expiry dates and sales.', 'https://pillpointone.com'],
        'pushsms' => [['pushsms'], 'Tuma SMS kwa wateja wako wote kwa jina la biashara yako.', 'Send SMS to all your customers under your business name.', 'https://pushsms.rehospace.com'],
        'daycare' => [['daycare'], 'Daycare na shule za awali: watoto, ada na wazazi.', 'Daycares and nursery schools: children, fees and parents.', 'https://daycare.rehospace.com'],
        'pango' => [['pango'], 'Wapangaji wanakumbushwa kodi kwa SMS, nawe unajua nani amelipa.', 'Tenants are reminded of rent by SMS, and you know who has paid.', 'https://pango.rehospace.com'],
    ];

    /** Ends within this many days: the tile says so and offers "Lipia". */
    public const SOON_DAYS = 7;

    public function endsSoon(): bool
    {
        return $this->expires_at && in_array($this->currentStatus(), ['active', 'trial'], true)
            && $this->expires_at->lte(now()->addDays(self::SOON_DAYS));
    }

    /** Where "Lipia / Renew" goes: the product's own renew page when it told us one, else its sign-in. */
    public function renewUrl(): ?string
    {
        $url = $this->meta['renew_url'] ?? $this->open_url;

        return is_string($url) && str_starts_with($url, 'https://') ? $url : null;
    }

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

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something a client pays RehoSpace for by a personal link. */
class ClientOrder extends Model
{
    /** kind => [Swahili, English] */
    public const KINDS = [
        'kit' => ['Vifaa vikiwa na mfumo', 'Hardware kit'],
        'setup' => ['Kufunga mfumo na kuhamisha data', 'Setup and data transfer'],
        'support' => ['Huduma na msaada', 'Support contract'],
        'project' => ['Kazi maalum', 'Project'],
    ];

    public const STATUSES = ['draft' => 'Draft', 'sent' => 'Waiting for payment', 'paid' => 'Paid, to deliver', 'delivered' => 'Delivered', 'cancelled' => 'Cancelled', 'refunded' => 'Refunded'];

    protected $guarded = ['id'];

    protected $casts = ['renews_on' => 'date', 'sent_at' => 'datetime', 'paid_at' => 'datetime', 'delivered_at' => 'datetime'];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(HubAgent::class, 'hub_agent_id');
    }

    public function partner(): BelongsTo
    {
        return $this->belongsTo(Professional::class, 'partner_id');
    }

    public function kit(): BelongsTo
    {
        return $this->belongsTo(Kit::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ClientPayment::class);
    }

    public function earnings(): HasMany
    {
        return $this->hasMany(Earning::class);
    }

    public function number(): string
    {
        return 'RC-'.str_pad((string) $this->id, 5, '0', STR_PAD_LEFT);
    }

    public function payUrl(): string
    {
        return rtrim((string) config('site.url'), '/').($this->lang === 'en' ? '' : '/sw').'/order/'.$this->pay_token;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/** One payment inside one of our systems, by a customer an agent brought. */
class AgentSale extends Model
{
    /** product => [name, sign-up address] */
    public const PRODUCTS = [
        'pillpointone' => ['PillPointOne', 'https://pillpointone.com/register'],
        'rehopos' => ['RehoPOS', 'https://rehopos.com/register'],
        'daycare' => ['DaycareMIS', 'https://daycare.rehospace.com/register'],
        'pushsms' => ['PushSMS', 'https://pushsms.rehospace.com/register'],
    ];

    public const NO_EARNING = [
        'paused' => 'the agent was paused',
        'own' => 'the agent\'s own phone number',
        'limit' => 'past the number of payments that earn',
        'no_rate' => 'the commission was 0',
    ];

    protected $guarded = ['id'];

    protected $casts = ['happened_at' => 'datetime', 'reversed_at' => 'datetime'];

    public function agent(): BelongsTo
    {
        return $this->belongsTo(HubAgent::class, 'hub_agent_id');
    }

    public function earning(): HasOne
    {
        return $this->hasOne(Earning::class);
    }

    public function title(): string
    {
        return (self::PRODUCTS[$this->product][0] ?? $this->product).': '.($this->customer_name ?: 'client').($this->what ? ' ('.$this->what.')' : '');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One payment of RehoSpace's own income, started by an app and taken by the hub (see App\Services\HubPayments). */
class HubPayment extends Model
{
    public const APPS = ['rehopos' => 'RehoPOS', 'pillpointone' => 'PillPointOne', 'pushsms' => 'PushSMS', 'daycare' => 'Daycare', 'pango' => 'Pango'];

    public const KINDS = ['subscription' => 'Subscription', 'sms' => 'SMS top-up', 'wallet' => 'Wallet top-up', 'licence' => 'Licence'];

    protected $guarded = ['id'];

    protected $casts = [
        'gateway_response' => 'array', 'completed_at' => 'datetime', 'notified_at' => 'datetime', 'next_notify_at' => 'datetime',
        'amount_tzs' => 'integer', 'notify_attempts' => 'integer',
    ];

    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function appName(): string
    {
        return self::APPS[$this->app] ?? $this->app;
    }

    public function kindName(): string
    {
        return self::KINDS[$this->kind] ?? $this->kind;
    }
}

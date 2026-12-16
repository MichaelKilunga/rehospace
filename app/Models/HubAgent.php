<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A company agent: sells everything RehoSpace makes, with one code. */
class HubAgent extends Model
{
    public const COOKIE = 'reho_agent';

    protected $guarded = ['id'];

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function orders(): HasMany
    {
        return $this->hasMany(ClientOrder::class);
    }

    public function leads(): HasMany
    {
        return $this->hasMany(Lead::class);
    }

    public function earnings()
    {
        return Earning::where('person_type', 'agent')->where('person_id', $this->id);
    }

    public function sales(): HasMany
    {
        return $this->hasMany(AgentSale::class);
    }

    public function name(): string
    {
        return $this->subscriber?->name ?: '+'.$this->subscriber?->phone;
    }

    /** What a customer earns for bringing another customer; 0 = nothing is promised and the page stays closed. */
    public static function customerRate(): float
    {
        return max(0, min(100, (float) Setting::get('agents.customer', 0)));
    }

    public static function referralsOpen(): bool
    {
        return Setting::enabled('referrals') && Setting::enabled('agents') && self::customerRate() > 0;
    }

    public static function active(?string $code): ?self
    {
        return $code ? static::where('code', strtoupper($code))->where('status', 'active')->first() : null;
    }

    /** RS + 5 characters that are easy to read aloud (no 0/O, 1/I). */
    public static function newCode(): string
    {
        do {
            $code = 'RS';
            for ($i = 0; $i < 5; $i++) {
                $code .= '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0, 31)];
            }
        } while (static::where('code', $code)->exists());

        return $code;
    }

    /** The commission in force now for a kind of order or one of our systems: [mode, percent]. Nothing set means 0: no earnings. */
    public static function rate(string $kind, ?self $for = null): array
    {
        if ($for?->kind === 'customer') {
            return ['customer', self::customerRate()];
        }
        $mode = Setting::get('agents.mode') === 'per_kind' ? 'per_kind' : 'flat';

        return [$mode, max(0, min(100, (float) Setting::get($mode === 'flat' ? 'agents.flat' : 'agents.rate.'.$kind, 0)))];
    }
}

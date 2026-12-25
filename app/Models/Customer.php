<?php

namespace App\Models;

use App\Support\Phone;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Passport\Contracts\OAuthenticatable;
use Laravel\Passport\HasApiTokens;

/**
 * A RehoSpace account: one per customer (a business owner), keyed by phone. Signs in on rehospace.com
 * by SMS code or email + password, and into our apps with "Sign in with RehoSpace" (Passport, guard "api").
 */
class Customer extends Authenticatable implements OAuthenticatable
{
    use HasApiTokens;

    public const SOURCES = ['signup', 'app', 'staff'];

    protected $guarded = ['id'];

    protected $hidden = ['password', 'remember_token', 'notes'];

    protected $casts = [
        'password' => 'hashed',
        'blocked' => 'boolean',
        'hide_more' => 'boolean',
        'offers_sms_off' => 'boolean',
        'whatsapp_ok' => 'boolean',
        'reminders_off' => 'boolean',
        'last_login_at' => 'datetime',
    ];

    /** Their invite code for referrals (made the first time it is needed). */
    public function refCode(): string
    {
        if (! $this->ref_code) {
            do {
                $code = '';
                for ($i = 0; $i < 6; $i++) {
                    $code .= '23456789ABCDEFGHJKLMNPQRSTUVWXYZ'[random_int(0, 31)];
                }
            } while (static::where('ref_code', $code)->exists());
            $this->forceFill(['ref_code' => $code])->save();
        }

        return $this->ref_code;
    }

    /** The token in the "stop offer SMS" link. */
    public function stopToken(): string
    {
        if (! $this->stop_token) {
            $this->forceFill(['stop_token' => \Illuminate\Support\Str::random(10)])->save();
        }

        return $this->stop_token;
    }

    public function products(): HasMany
    {
        return $this->hasMany(CustomerProduct::class);
    }

    /** Find by phone in any written form (0712..., +255712..., 712...). */
    public static function byPhone(?string $raw): ?self
    {
        $phone = Phone::normalise($raw);

        return $phone ? static::where('phone', $phone)->first() : null;
    }

    public function hasPassword(): bool
    {
        return ! empty($this->password);
    }

    public function displayName(): string
    {
        return $this->name ?: ($this->business_name ?: Phone::pretty($this->phone));
    }

    /** What an app receives about the person who signed in (scope "profile"). */
    public function profile(): array
    {
        return [
            'id' => $this->id,
            'name' => $this->name,
            'phone' => $this->phone,
            'email' => $this->email,
            'business_name' => $this->business_name,
            'lang' => $this->lang,
        ];
    }
}

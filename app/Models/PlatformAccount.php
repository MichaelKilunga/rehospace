<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PlatformAccount extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token', 'refresh_token'];

    protected $casts = [
        'token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'token_expires_at' => 'datetime',
        'extra' => 'array',
        'enabled' => 'boolean',
    ];

    public static function for(string $platform): ?self
    {
        return static::where('platform', $platform)->first();
    }

    public function usable(): bool
    {
        return $this->enabled && $this->token
            && ($this->token_expires_at === null || $this->token_expires_at->isFuture()
                // These renew with their refresh token when used.
                || ($this->refresh_token && in_array($this->platform, ['pinterest', 'tiktok', 'google'], true)));
    }
}

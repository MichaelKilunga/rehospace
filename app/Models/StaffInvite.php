<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/** One-time link for a new staff member to set a password. Only a hash of the token is kept. */
class StaffInvite extends Model
{
    public const HOURS = 48;

    protected $guarded = ['id'];

    protected $casts = ['expires_at' => 'datetime', 'used_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Makes a new invite (older unused ones stop working) and returns the full link. */
    public static function issue(User $user): string
    {
        static::where('user_id', $user->id)->whereNull('used_at')->update(['used_at' => now()]);
        $token = Str::random(40);
        static::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(self::HOURS)]);

        return rtrim((string) config('site.url'), '/').'/admin/invite/'.$token;
    }

    public static function findValid(string $token): ?self
    {
        return static::where('token_hash', hash('sha256', $token))->whereNull('used_at')->where('expires_at', '>', now())->first();
    }
}

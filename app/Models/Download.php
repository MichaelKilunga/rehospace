<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Download extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['sms_sent_at' => 'datetime'];

    /** Letters and digits that cannot be mistaken for each other (no 0/O, 1/I). */
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public static function newCode(): string
    {
        do {
            $code = '';
            for ($i = 0; $i < 6; $i++) {
                $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
        } while (static::where('code', $code)->exists());

        return $code;
    }

    public function release(): BelongsTo
    {
        return $this->belongsTo(Release::class);
    }

    public function followups(): HasMany
    {
        return $this->hasMany(Followup::class);
    }

    public function installs(): HasMany
    {
        return $this->hasMany(InstallEvent::class);
    }
}

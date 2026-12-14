<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One copy of a public page (or the header/footer) saved in the website editor. */
class SitePageVersion extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['published_at' => 'datetime'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public static function live(string $lang, string $page): ?self
    {
        return static::where('lang', $lang)->where('page', $page)->where('status', 'published')->latest('id')->first();
    }

    public static function draft(string $lang, string $page): ?self
    {
        return static::where('lang', $lang)->where('page', $page)->where('status', 'draft')->latest('id')->first();
    }

    public function who(): string
    {
        return $this->user?->name ?? 'Owner';
    }
}

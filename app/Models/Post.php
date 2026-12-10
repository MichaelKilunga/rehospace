<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Post extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'media' => 'array',
        'faq' => 'array',
        'publish_at' => 'datetime',
        'published_at' => 'datetime',
    ];

    public const PRODUCTS = [
        'rehopos' => 'RehoPOS',
        'pillpointone' => 'PillPointOne',
        'pushsms' => 'PushSMS',
        'daycare' => 'DaycareMIS',
        'rehospace' => 'RehoSpace',
    ];

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }

    public function targets(): HasMany
    {
        return $this->hasMany(PostTarget::class);
    }

    /** Live on the website: published, or scheduled and its time has come. */
    public function scopeLive($q)
    {
        return $q->whereIn('status', ['published', 'scheduled'])->where(function ($q) {
            $q->whereNull('publish_at')->orWhere('publish_at', '<=', now());
        });
    }

    public function isLive(): bool
    {
        return in_array($this->status, ['published', 'scheduled'], true)
            && ($this->publish_at === null || $this->publish_at->lte(now()));
    }

    public function shareUrl(): string
    {
        return rtrim(config('site.url'), '/').'/p/'.$this->code;
    }

    public function pageUrl(): string
    {
        $prefix = $this->lang === 'sw' ? '/sw' : '';

        return rtrim(config('site.url'), '/').$prefix.'/blog/'.$this->slug;
    }

    public function goUrl(?string $platform = null): string
    {
        return rtrim(config('site.url'), '/').'/go/'.$this->code.($platform ? '?p='.$platform : '');
    }

    public function coverUrl(): ?string
    {
        return $this->cover ? rtrim(config('site.url'), '/').'/media/'.ltrim($this->cover, '/') : null;
    }

    public function productName(): ?string
    {
        return self::PRODUCTS[$this->product] ?? null;
    }
}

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
        'music_media' => 'array',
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

    /** Image or video size each platform wants (see the campaign's publish.json). */
    public const SIZE_FOR = [
        'facebook' => 'feed', 'instagram' => 'feed', 'threads' => 'feed', 'linkedin' => 'feed',
        'pinterest' => 'pin', 'google' => 'feed', 'tiktok' => 'story', 'whatsapp' => 'story',
    ];

    /**
     * The media to send to a platform: a video when the post has one (Reels, TikTok),
     * otherwise the image in the platform's size, otherwise the cover.
     *
     * @return array{kind: string, path: string, url: string}|null
     */
    public function mediaFor(string $platform): ?array
    {
        $items = collect($this->media ?? []);
        $size = self::SIZE_FOR[$platform] ?? 'feed';
        // Pinterest pins and Google Business posts take pictures only.
        $pick = (! in_array($platform, ['pinterest', 'google'], true) ? $items->firstWhere('kind', 'video') : null)
            ?? $items->where('kind', 'image')->firstWhere('size', $size)
            ?? $items->firstWhere('kind', 'image');
        $pick = $this->withMusic($platform, $pick['kind'] ?? 'image') ?? $pick;
        $path = $pick['path'] ?? $this->cover;
        if (! $path) {
            return null;
        }

        return [
            'kind' => $pick['kind'] ?? 'image',
            'path' => $path,
            'url' => rtrim(config('site.url'), '/').'/media/'.ltrim($path, '/'),
        ];
    }

    /** The copy with music (see App\Services\Music), when this platform may have it and the file is there. */
    private function withMusic(string $platform, string $kind): ?array
    {
        $m = $this->music_media;
        $meta = in_array($platform, ['facebook', 'instagram'], true);
        if (! $m || in_array($platform, ['pinterest', 'google'], true) || $this->music === 'none' || ! Setting::enabled('post_music')
            || (($m['meta_only'] ?? false) && ! $meta)
            || ($m['from'] === 'image' ? (! $meta || ! Setting::enabled('post_music_pictures')) : $kind !== 'video')
            || ! is_file(public_path('media/'.$m['path']))) {
            return null;
        }

        return ['kind' => 'video', 'path' => $m['path']];
    }

    /**
     * The video file to offer on the TikTok posting screen: the post's own video (with music when
     * ready), else the 30-second picture-with-music copy. Null when there is none: the owner uploads one.
     */
    public function tiktokVideo(): ?string
    {
        $m = $this->mediaFor('tiktok');
        if (($m['kind'] ?? null) === 'video') {
            return $m['path'];
        }
        $c = $this->music_media;
        if ($c && ($c['from'] ?? null) === 'image' && empty($c['meta_only']) && $this->music !== 'none'
            && Setting::enabled('post_music') && is_file(public_path('media/'.$c['path']))) {
            return $c['path'];
        }

        return null;
    }

    /** The YouTube link to post instead of a picture: only when the post has no video file of its own. */
    public function youtubeToPost(): ?string
    {
        $id = \App\Support\YouTube::id($this->youtube_url);

        return $id && ! collect($this->media ?? [])->contains('kind', 'video') ? \App\Support\YouTube::watch($id) : null;
    }

    public function productName(): ?string
    {
        return self::PRODUCTS[$this->product] ?? null;
    }
}

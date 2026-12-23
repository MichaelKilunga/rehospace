<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PostTarget extends Model
{
    protected $guarded = ['id'];

    protected $casts = [
        'next_try_at' => 'datetime',
        'posted_at' => 'datetime',
    ];

    public const PLATFORMS = ['facebook', 'instagram', 'threads', 'linkedin', 'pinterest', 'google', 'tiktok', 'whatsapp'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    /** Waiting for a person. */
    public const NEEDS_HAND = ['manual', 'failed', 'held'];

    public function needsHand(): bool
    {
        return in_array($this->status, self::NEEDS_HAND, true);
    }

    /** Failed, held, or between two automatic tries: a person may ask for a try right now. */
    public function canRetry(): bool
    {
        return in_array($this->status, ['failed', 'held'], true) || ($this->status === 'pending' && $this->attempts > 0);
    }

    public function captionText(): string
    {
        return $this->caption ?: (string) $this->post->caption;
    }
}

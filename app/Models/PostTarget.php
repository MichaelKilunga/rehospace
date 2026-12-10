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

    public const PLATFORMS = ['facebook', 'instagram', 'threads', 'linkedin', 'pinterest', 'tiktok', 'whatsapp'];

    public function post(): BelongsTo
    {
        return $this->belongsTo(Post::class);
    }

    public function captionText(): string
    {
        return $this->caption ?: (string) $this->post->caption;
    }
}

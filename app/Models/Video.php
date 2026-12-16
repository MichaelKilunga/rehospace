<?php

namespace App\Models;

use App\Support\YouTube;
use Illuminate\Database\Eloquent\Model;

/** A video to record (title and script), and once its YouTube link is pasted, a video on /videos. */
class Video extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['published_at' => 'datetime'];

    public function youtubeId(): ?string
    {
        return YouTube::id($this->youtube_url);
    }

    public function scopeLive($q)
    {
        return $q->whereNotNull('youtube_url')->whereNotNull('published_at');
    }
}

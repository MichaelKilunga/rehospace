<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class LearnLesson extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['published_at' => 'datetime'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(LearnCourse::class, 'learn_course_id');
    }

    public function isLive(): bool
    {
        return $this->published_at !== null && $this->published_at->lte(now());
    }

    public function url(): string
    {
        return $this->course->url().'/'.$this->slug;
    }

    public function embedUrl(): ?string
    {
        return \App\Support\YouTube::embedAny($this->video_url);
    }
}

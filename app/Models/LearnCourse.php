<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;

/** A free course (switch "learning"), written in one language. */
class LearnCourse extends Model
{
    protected $guarded = ['id'];

    public function lessons(): HasMany
    {
        return $this->hasMany(LearnLesson::class)->orderBy('sort')->orderBy('id');
    }

    public function enrolments(): HasMany
    {
        return $this->hasMany(LearnEnrolment::class);
    }

    /** Published lessons whose time has come, in order. */
    public function liveLessons(): Collection
    {
        return $this->lessons()->whereNotNull('published_at')->where('published_at', '<=', now())->get();
    }

    public function isLive(): bool
    {
        return $this->status === 'published';
    }

    public function url(): string
    {
        return ($this->lang === 'sw' ? '/sw' : '').'/learn/'.$this->slug;
    }
}

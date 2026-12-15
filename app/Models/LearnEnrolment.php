<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A learner taking a course by SMS: one lesson now, then the next every few days. */
class LearnEnrolment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['next_at' => 'datetime', 'stopped_at' => 'datetime', 'finished_at' => 'datetime'];

    public function course(): BelongsTo
    {
        return $this->belongsTo(LearnCourse::class, 'learn_course_id');
    }

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function isRunning(): bool
    {
        return $this->stopped_at === null && $this->finished_at === null;
    }
}

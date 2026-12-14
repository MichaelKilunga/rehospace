<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Someone learning in a track: a child added by a parent (username + PIN), or the member themselves. */
class AcademyLearner extends Model
{
    public const AGE_GROUPS = ['7-12' => ['Miaka 7 hadi 12', 'Age 7 to 12'], '13-17' => ['Miaka 13 hadi 17', 'Age 13 to 17']];

    protected $guarded = ['id'];

    protected $hidden = ['pin_hash'];

    protected $casts = ['is_child' => 'boolean', 'active' => 'boolean', 'paid_until' => 'datetime', 'locked_until' => 'datetime', 'last_seen_at' => 'datetime'];

    public function owner(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class, 'subscriber_id');
    }

    public function track(): BelongsTo
    {
        return $this->belongsTo(AcademyTrack::class, 'academy_track_id');
    }

    public function progress(): HasMany
    {
        return $this->hasMany(AcademyProgress::class);
    }

    public function isPaid(): bool
    {
        return $this->active && $this->paid_until && $this->paid_until->isFuture();
    }

    /** Lessons done out of published lessons in the track. @return array{0:int,1:int} */
    public function counts(): array
    {
        $lessons = AcademyLesson::where('published', true)
            ->whereHas('course', fn ($q) => $q->where('academy_track_id', $this->academy_track_id)->where('published', true))->pluck('id');

        return [$this->progress()->whereIn('academy_lesson_id', $lessons)->count(), $lessons->count()];
    }
}

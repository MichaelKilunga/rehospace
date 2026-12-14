<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcademyCourse extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['published' => 'boolean'];

    public function track(): BelongsTo
    {
        return $this->belongsTo(AcademyTrack::class, 'academy_track_id');
    }

    public function lessons(): HasMany
    {
        return $this->hasMany(AcademyLesson::class)->orderBy('sort')->orderBy('id');
    }

    public function title(bool $sw): string
    {
        return $sw ? $this->title_sw : $this->title_en;
    }

    public function summary(bool $sw): ?string
    {
        return $sw ? $this->summary_sw : $this->summary_en;
    }
}

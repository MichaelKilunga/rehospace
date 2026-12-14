<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A school term: paying "per term" gives access until the term ends. */
class AcademyTerm extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date'];

    /** The term running now, or the next one to start. */
    public static function current(): ?self
    {
        $today = now(AcademyTrack::TZ)->toDateString();

        return static::where('ends_on', '>=', $today)->orderBy('starts_on')->first();
    }
}

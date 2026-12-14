<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A Reho Academy track: kids (parent pays), college, career. Prices and the weekly live class are set in the admin. */
class AcademyTrack extends Model
{
    public const TZ = 'Africa/Dar_es_Salaam';

    public const DAYS = [['Jumapili', 'Sunday'], ['Jumatatu', 'Monday'], ['Jumanne', 'Tuesday'], ['Jumatano', 'Wednesday'], ['Alhamisi', 'Thursday'], ['Ijumaa', 'Friday'], ['Jumamosi', 'Saturday']];

    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean'];

    public function courses(): HasMany
    {
        return $this->hasMany(AcademyCourse::class)->orderBy('sort')->orderBy('id');
    }

    public function learners(): HasMany
    {
        return $this->hasMany(AcademyLearner::class);
    }

    public function name(bool $sw): string
    {
        return $sw ? $this->name_sw : $this->name_en;
    }

    public function summary(bool $sw): ?string
    {
        return $sw ? $this->summary_sw : $this->summary_en;
    }

    public function body(bool $sw): ?string
    {
        return $sw ? $this->body_sw : $this->body_en;
    }

    public function isKids(): bool
    {
        return $this->key === 'kids';
    }

    public function price(string $period): ?int
    {
        return $period === 'term' ? $this->price_term_tzs : $this->price_month_tzs;
    }

    /** Next start of the weekly live class, in Dar es Salaam time; null when not set. */
    public function nextLive(?CarbonImmutable $from = null): ?CarbonImmutable
    {
        if ($this->live_day === null || ! preg_match('/^(\d{2}):(\d{2})$/', (string) $this->live_time, $m)) {
            return null;
        }
        $from ??= CarbonImmutable::now(self::TZ);
        $from = $from->setTimezone(self::TZ);
        $at = $from->setTime((int) $m[1], (int) $m[2]);
        $at = $at->addDays(($this->live_day - $at->dayOfWeek + 7) % 7);
        if ($at->addMinutes($this->live_minutes)->lessThanOrEqualTo($from)) {
            $at = $at->addWeek();
        }

        return $at;
    }

    public function liveLabel(bool $sw): ?string
    {
        if ($this->live_day === null || ! $this->live_time) {
            return null;
        }

        return self::DAYS[$this->live_day][$sw ? 0 : 1].', '.$this->live_time.($sw ? ' (saa za Afrika Mashariki)' : ' (East Africa Time)');
    }
}

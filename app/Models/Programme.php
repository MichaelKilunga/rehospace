<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** An intake: IPT / field attachment, internship, or short course. Applications come from its RehoForms form. */
class Programme extends Model
{
    public const TYPES = [
        'ipt' => ['Mafunzo kwa vitendo (IPT / field)', 'Industrial practical training (IPT / field)'],
        'internship' => ['Internship', 'Internship'],
        'course' => ['Kozi fupi', 'Short course'],
    ];

    public const MODES = ['morogoro' => ['Darasani, Morogoro', 'In person, Morogoro'], 'online' => ['Mtandaoni', 'Online'], 'both' => ['Morogoro au mtandaoni', 'Morogoro or online']];

    protected $guarded = ['id'];

    protected $casts = ['starts_on' => 'date', 'ends_on' => 'date', 'apply_by' => 'date'];

    public function applications(): HasMany
    {
        return $this->hasMany(ProgrammeApplication::class);
    }

    public function title(bool $sw): string
    {
        return $sw ? $this->title_sw : $this->title_en;
    }

    public function summary(bool $sw): ?string
    {
        return $sw ? $this->summary_sw : $this->summary_en;
    }

    public function body(bool $sw): ?string
    {
        return $sw ? $this->body_sw : $this->body_en;
    }

    public function typeLabel(bool $sw): string
    {
        return self::TYPES[$this->type][$sw ? 0 : 1] ?? $this->type;
    }

    public function admittedCount(): int
    {
        return $this->applications()->where('status', 'admitted')->count();
    }

    public function seatsLeft(): ?int
    {
        return $this->seats === null ? null : max(0, $this->seats - $this->admittedCount());
    }

    public function isOpen(): bool
    {
        return $this->status === 'open' && (! $this->apply_by || $this->apply_by->endOfDay()->isFuture()) && $this->seatsLeft() !== 0;
    }

    /** The RehoForms slug from a link like https://pushsms.rehospace.com/f/abc123. */
    public static function slugFromUrl(?string $url): ?string
    {
        return preg_match('~/f/([a-z0-9]{6})(?:[/?#]|$)~', (string) $url, $m) ? $m[1] : null;
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Something sold in the learning store. Prices show only on store and checkout pages. */
class StoreProduct extends Model
{
    /** type => [Swahili, English] */
    public const TYPES = [
        'ebook' => ['Kitabu / mwongozo (PDF)', 'E-book / guide (PDF)'],
        'membership' => ['Uanachama wa Familia Pro', 'Familia Pro membership'],
        'session' => ['Kipindi cha mentorship', 'Mentorship session'],
    ];

    protected $guarded = ['id'];

    protected $casts = ['in_pro' => 'boolean', 'active' => 'boolean'];

    public function orders(): HasMany
    {
        return $this->hasMany(StoreOrder::class);
    }

    public function scopeOnSale(Builder $q): Builder
    {
        return $q->where('active', true)->orderBy('sort')->orderBy('id');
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

    public function coverUrl(): ?string
    {
        return $this->cover ? '/media/'.ltrim($this->cover, '/') : null;
    }

    public function url(bool $sw): string
    {
        return ($sw ? '/sw' : '').'/store/'.$this->slug;
    }

    public static function money(int $tzs): string
    {
        return 'TZS '.number_format($tzs);
    }
}

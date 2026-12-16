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
        'workbook' => ['Faili la Excel', 'Excel workbook'],
        'membership' => ['Uanachama wa Familia Pro', 'Familia Pro membership'],
        'session' => ['Kipindi cha mentorship', 'Mentorship session'],
    ];

    /** What a product's file may be. */
    public const MIME = ['pdf' => 'application/pdf', 'xlsx' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'];

    protected $guarded = ['id'];

    protected $casts = ['download_on' => 'boolean', 'active' => 'boolean'];

    /** What Familia Pro members get of a product. */
    public const PRO_ACCESS = ['none' => 'Nothing (they pay like others)', 'read' => 'Read online free', 'download' => 'Read and download free'];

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

    public function isEbook(): bool
    {
        return $this->type === 'ebook';
    }

    /**
     * What can be bought, cheapest first: access => price (0 = free). An e-book can offer "read" (online only)
     * and/or "download" (the PDF, which can also be read online). Other products have one "buy" offer.
     *
     * @return array<string, int>
     */
    public function offers(): array
    {
        if (! $this->isEbook()) {
            return ['buy' => (int) $this->price_tzs];
        }
        $o = [];
        if ($this->read_price_tzs !== null) {
            $o['read'] = (int) $this->read_price_tzs;
        }
        if ($this->download_on) {
            $o['download'] = (int) $this->price_tzs;
        }
        asort($o);

        return $o;
    }

    /** Lowest price shown on the store card; null when nothing is offered. */
    public function fromPrice(): ?int
    {
        $o = $this->offers();

        return $o ? min($o) : null;
    }

    public static function accessLabel(string $access, bool $sw): string
    {
        return match ($access) {
            'read' => $sw ? 'Soma mtandaoni' : 'Read online',
            'download' => $sw ? 'Pakua PDF (na usome mtandaoni)' : 'Download the PDF (and read online)',
            default => $sw ? 'Nunua' : 'Buy',
        };
    }

    public static function money(int $tzs): string
    {
        return 'TZS '.number_format($tzs);
    }
}

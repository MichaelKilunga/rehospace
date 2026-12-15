<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A partner (works for clients under the RehoSpace name) or a talent (someone companies can hire). */
class Professional extends Model
{
    public const STATUSES = ['applied' => 'New application', 'approved' => 'Approved, must sign', 'active' => 'Active', 'paused' => 'Paused', 'declined' => 'Declined'];

    protected $guarded = ['id'];

    protected $casts = ['public_ok' => 'boolean', 'consent_at' => 'datetime', 'agreed_at' => 'datetime', 'share_percent' => 'float'];

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    /** Shown on the website: active and the person agreed to it. */
    public function scopeShown(Builder $q, string $kind): Builder
    {
        return $q->where('kind', $kind)->where('status', 'active')->where('public_ok', true);
    }

    /** @return string[] */
    public function skillList(): array
    {
        return array_slice(array_values(array_filter(array_map('trim', explode(',', (string) $this->skills)))), 0, 15);
    }

    public function earnings()
    {
        return Earning::where('person_type', 'partner')->where('person_id', $this->id);
    }

    /** Partners can sign only after the owner has approved the agreement text. */
    public static function agreementReady(): bool
    {
        return Setting::get('partners.agreement_ready') === '1';
    }

    public static function agreementTemplate(string $lang): string
    {
        return (string) Setting::get('partners.agreement_'.$lang) ?: file_get_contents(resource_path("agreements/partner-$lang.txt"));
    }

    /** The agreement with this person's name, phone and share filled in. */
    public function agreement(string $lang): string
    {
        return strtr(self::agreementTemplate($lang), [
            '{NAME}' => $this->name, '{PHONE}' => '+'.$this->subscriber->phone, '{SHARE}' => rtrim(rtrim(number_format((float) $this->share_percent, 2, '.', ''), '0'), '.'),
            '{DATE}' => now()->timezone('Africa/Dar_es_Salaam')->format('d/m/Y'),
        ]);
    }
}

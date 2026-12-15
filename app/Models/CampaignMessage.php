<?php

namespace App\Models;

use App\Support\SmsText;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A message to subscribers. Each SMS carries the stop line in the subscriber's language. */
class CampaignMessage extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['profile' => 'array', 'topics' => 'array', 'learners_only' => 'boolean', 'sent_at' => 'datetime'];

    public function deliveries(): HasMany
    {
        return $this->hasMany(CampaignDelivery::class);
    }

    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sent_by');
    }

    public function hasSms(): bool
    {
        return trim((string) $this->sms_text) !== '';
    }

    public function hasEmail(): bool
    {
        return trim((string) $this->email_subject) !== '' && trim((string) $this->email_body) !== '';
    }

    /** Confirmed, not-stopped subscribers this message is for, on one channel (sms or email). */
    public function audience(string $channel = 'sms'): Builder
    {
        $q = $channel === 'email' ? Subscriber::active()->where('email_ok', true)->whereNotNull('email') : Subscriber::active()->where('sms_ok', true);
        if ($this->lang !== 'all') {
            $q->where('lang', $this->lang);
        }
        if ($this->learners_only) {
            $q->where('source', 'learner');
        }
        if (! empty($this->profile['level'])) {
            $q->where('profile->level', $this->profile['level']);
        }
        if (! empty($this->profile['interest'])) {
            $q->whereJsonContains('profile->interests', $this->profile['interest']);
        }
        if ($this->topics) {
            $q->where(function (Builder $w) {
                foreach ($this->topics as $topic) {
                    $w->orWhereJsonContains('topics', $topic);
                }
            });
        }

        return $q;
    }

    /** The exact SMS a subscriber gets. */
    public function smsFor(string $lang): string
    {
        return rtrim((string) $this->sms_text)."\n".SmsText::stopLine($lang);
    }

    /** The longest version (by parts) across both languages. */
    public function parts(): int
    {
        if (! $this->hasSms()) {
            return 0;
        }

        return max(SmsText::parts($this->smsFor('sw')), SmsText::parts($this->smsFor('en')));
    }
}

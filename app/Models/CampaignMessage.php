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

    /** Confirmed, not-stopped subscribers this message is for. */
    public function audience(): Builder
    {
        $q = Subscriber::active()->where('sms_ok', true);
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
        return rtrim($this->sms_text)."\n".SmsText::stopLine($lang);
    }

    /** The longest version (by parts) across both languages. */
    public function parts(): int
    {
        return max(SmsText::parts($this->smsFor('sw')), SmsText::parts($this->smsFor('en')));
    }
}

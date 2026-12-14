<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProgrammeApplication extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['answers' => 'array', 'accepted_at' => 'datetime', 'pay_until' => 'datetime', 'reminded_at' => 'datetime', 'admitted_at' => 'datetime'];

    public function programme(): BelongsTo
    {
        return $this->belongsTo(Programme::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(ProgrammePayment::class);
    }

    public function decider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function payUrl(): string
    {
        return rtrim((string) config('site.url'), '/').($this->lang === 'en' ? '' : '/sw').'/programmes/pay/'.$this->pay_token;
    }
}

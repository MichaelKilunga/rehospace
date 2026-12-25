<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One business brought another: when the new one pays, the one who brought them earns SMS credits. */
class Referral extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['earned_at' => 'datetime', 'given_at' => 'datetime'];

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referrer_id');
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(Customer::class, 'referred_id');
    }
}

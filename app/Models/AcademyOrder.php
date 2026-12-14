<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A Reho Academy payment for one or more learners, for a month or a school term. */
class AcademyOrder extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['lines' => 'array', 'gateway_response' => 'array', 'completed_at' => 'datetime', 'refunded_at' => 'datetime'];

    public function subscriber(): BelongsTo
    {
        return $this->belongsTo(Subscriber::class);
    }

    public function term(): BelongsTo
    {
        return $this->belongsTo(AcademyTerm::class, 'academy_term_id');
    }

    public function coupon(): BelongsTo
    {
        return $this->belongsTo(StoreCoupon::class, 'store_coupon_id');
    }

    /** @return \Illuminate\Support\Collection<int, AcademyLearner> */
    public function learners()
    {
        return AcademyLearner::with('track')->whereIn('id', collect($this->lines)->pluck('learner_id'))->get();
    }
}

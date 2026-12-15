<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money we owe an agent or a partner for one paid order. */
class Earning extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['paid_at' => 'datetime', 'percent' => 'float'];

    public function order(): BelongsTo
    {
        return $this->belongsTo(ClientOrder::class, 'client_order_id');
    }
}

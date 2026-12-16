<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Money we owe an agent or a partner for one paid order. */
class Earning extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['paid_at' => 'datetime', 'percent' => 'float'];

    public function sale(): BelongsTo
    {
        return $this->belongsTo(AgentSale::class, 'agent_sale_id');
    }

    /** What it was earned on: one of our orders, or a payment inside one of our systems. */
    public function title(): string
    {
        return $this->order?->title ?? $this->sale?->title() ?? '';
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(ClientOrder::class, 'client_order_id');
    }
}

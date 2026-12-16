<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Lead extends Model
{
    /** Where a visitor can leave a number. */
    public const SOURCES = ['blog', 'share', 'contact', 'agent', 'kit', 'talent', 'payments', 'solution', 'tool', 'video'];

    protected $guarded = ['id'];

    public function agent(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(HubAgent::class, 'hub_agent_id');
    }
}

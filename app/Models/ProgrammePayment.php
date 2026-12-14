<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ProgrammePayment extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['gateway_response' => 'array', 'completed_at' => 'datetime'];

    public function application(): BelongsTo
    {
        return $this->belongsTo(ProgrammeApplication::class, 'programme_application_id');
    }
}

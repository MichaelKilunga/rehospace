<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Followup extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['due_at' => 'datetime', 'sent_at' => 'datetime'];

    public function download(): BelongsTo
    {
        return $this->belongsTo(Download::class);
    }
}

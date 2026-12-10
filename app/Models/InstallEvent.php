<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class InstallEvent extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['happened_at' => 'datetime'];

    public function download(): BelongsTo
    {
        return $this->belongsTo(Download::class);
    }
}

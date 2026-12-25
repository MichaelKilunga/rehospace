<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One visit to the public site: pages opened with less than 30 minutes between them. */
class Visit extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['started_at' => 'datetime', 'last_at' => 'datetime', 'human' => 'boolean', 'whatsapp' => 'boolean', 'called' => 'boolean', 'left_number' => 'boolean'];

    public function views(): HasMany
    {
        return $this->hasMany(VisitPage::class)->orderBy('id');
    }
}

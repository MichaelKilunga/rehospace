<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AcademyProgress extends Model
{
    protected $table = 'academy_progress';

    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['done_at' => 'datetime'];
}

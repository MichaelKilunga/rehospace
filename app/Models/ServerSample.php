<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ServerSample extends Model
{
    public $timestamps = false;

    protected $guarded = ['id'];

    protected $casts = ['taken_at' => 'datetime'];
}

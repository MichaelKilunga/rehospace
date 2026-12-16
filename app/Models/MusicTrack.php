<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A song we have the right to use in business posts. The file itself is private. */
class MusicTrack extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'meta_only' => 'boolean', 'start_at' => 'integer'];

    public function path(): string
    {
        return storage_path('app/private/music/'.basename($this->file));
    }

    public function name(): string
    {
        return $this->title.($this->artist ? ' · '.$this->artist : '');
    }
}

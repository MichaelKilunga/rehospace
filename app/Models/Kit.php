<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A hardware bundle with our software installed. The price is never shown on the website. */
class Kit extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean'];

    public function title(bool $sw): string
    {
        return $sw ? $this->title_sw : $this->title_en;
    }

    /** @return string[] what is in the box */
    public function items(bool $sw): array
    {
        return array_values(array_filter(array_map('trim', explode("\n", (string) ($sw ? $this->body_sw : $this->body_en)))));
    }
}

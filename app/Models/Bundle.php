<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Several products together, with their own discount. Shown on the account page when the switch is on. */
class Bundle extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['products' => 'array', 'active' => 'boolean', 'discount_percent' => 'float'];

    public function name(bool $sw): string
    {
        return $sw || ! $this->name_en ? $this->name_sw : $this->name_en;
    }

    public function note(bool $sw): ?string
    {
        return $sw || ! $this->note_en ? $this->note_sw : $this->note_en;
    }

    /** Product names, e.g. "RehoPOS + PushSMS". */
    public function productNames(): string
    {
        return collect($this->products)->map(fn ($k) => CustomerProduct::PRODUCTS[$k] ?? $k)->implode(' + ');
    }
}

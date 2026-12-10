<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Release extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['current' => 'boolean'];

    public const PRODUCTS = [
        'rehopos' => 'RehoPOS',
        'pillpointone' => 'PillPointOne',
    ];

    public static function currentFor(string $product): ?self
    {
        return static::where('product', $product)->where('current', true)->latest('id')->first();
    }

    /** True when file_key is a full https link to a file hosted outside R2. */
    public function isExternal(): bool
    {
        return str_starts_with($this->file_key, 'https://');
    }

    public function sizeMb(): string
    {
        return number_format($this->size / 1048576, 1);
    }
}

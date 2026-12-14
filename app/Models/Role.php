<?php

namespace App\Models;

use App\Support\Access;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A staff role: one level (none / view / edit) per admin area, set by the owner. */
class Role extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['permissions' => 'array', 'require_totp' => 'boolean'];

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public function level(string $area): string
    {
        $level = $this->permissions[$area] ?? 'none';

        return in_array($level, Access::LEVELS, true) ? $level : 'none';
    }
}

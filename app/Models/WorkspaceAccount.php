<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A social account a customer connected to the RehoSpace Workspace (TikTok first). */
class WorkspaceAccount extends Model
{
    protected $guarded = ['id'];

    protected $hidden = ['token', 'refresh_token'];

    protected $casts = [
        'token' => 'encrypted',
        'refresh_token' => 'encrypted',
        'token_expires_at' => 'datetime',
        'extra' => 'array',
        'enabled' => 'boolean',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function posts()
    {
        return $this->hasMany(WorkspacePost::class);
    }

    /** Still usable: enabled and the refresh token has not run out. */
    public function usable(): bool
    {
        $until = $this->extra['refresh_expires_at'] ?? null;

        return $this->enabled && $this->refresh_token && (! $until || now()->lt($until));
    }
}

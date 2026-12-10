<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    protected $casts = ['data' => 'array'];

    public static function record(string $action, ?string $subject = null, array $data = []): void
    {
        static::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject' => $subject,
            'data' => $data ?: null,
            'ip_hash' => request()?->ip() ? hash('sha256', request()->ip().config('app.key')) : null,
        ]);
    }
}

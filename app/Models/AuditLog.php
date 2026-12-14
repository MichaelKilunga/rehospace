<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = ['id'];

    /** Sign-in steps taken before anyone is known. */
    private const ATTEMPTS = ['admin.password_wrong', 'admin.password_locked', 'admin.code_wrong', 'admin.code_locked',
        'admin.code_capped', 'admin.code_unknown_phone'];

    protected $casts = ['data' => 'array'];

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** Who did it: a staff member, the owner, the system (scheduled jobs), or nobody yet (failed sign-in steps). */
    public function who(): string
    {
        if ($this->user_id) {
            return $this->user?->name ?? 'Staff #'.$this->user_id;
        }
        if (str_starts_with((string) $this->subject, 'staff ')) {
            return 'Staff #'.substr($this->subject, 6);
        }

        if ($this->ip_hash === null) {
            return 'System';
        }

        return in_array($this->action, self::ATTEMPTS, true) ? 'Not signed in' : 'Owner';
    }

    public static function record(string $action, ?string $subject = null, array $data = []): void
    {
        static::create([
            'user_id' => auth()->id(),
            'action' => $action,
            'subject' => $subject,
            'data' => (request()?->hasSession() && is_array(request()->session()->get('view_as')) ? $data + ['viewed_as_by' => 'owner'] : $data) ?: null,
            'ip_hash' => request()?->ip() ? hash('sha256', request()->ip().config('app.key')) : null,
        ]);
    }
}

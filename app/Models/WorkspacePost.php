<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A post the workspace publishes for a customer at the time they chose. */
class WorkspacePost extends Model
{
    public const OPEN = ['scheduled', 'posting', 'processing'];

    protected $guarded = ['id'];

    protected $casts = [
        'settings' => 'array',
        'confirmed_at' => 'datetime',
        'publish_at' => 'datetime',
        'next_check_at' => 'datetime',
        'posted_at' => 'datetime',
    ];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function account()
    {
        return $this->belongsTo(WorkspaceAccount::class, 'workspace_account_id');
    }

    public function mediaFile(): ?string
    {
        return $this->media_path ? \Illuminate\Support\Facades\Storage::disk('local')->path($this->media_path) : null;
    }

    /** Swahili / English status label for the customer. */
    public function statusLabel(bool $sw): string
    {
        return ($sw
            ? ['scheduled' => 'Imepangwa', 'posting' => 'Inatumwa', 'processing' => 'TikTok inaandaa', 'posted' => 'Imechapishwa', 'failed' => 'Imeshindwa', 'cancelled' => 'Imesitishwa']
            : ['scheduled' => 'Scheduled', 'posting' => 'Sending', 'processing' => 'TikTok is processing', 'posted' => 'Posted', 'failed' => 'Failed', 'cancelled' => 'Cancelled'])[$this->status] ?? $this->status;
    }
}

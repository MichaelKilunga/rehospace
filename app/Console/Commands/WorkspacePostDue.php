<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Models\WorkspacePost;
use App\Services\WorkspacePublisher;
use Illuminate\Console\Command;

/**
 * Every minute: send customers' workspace posts that are due, check the ones TikTok is processing,
 * and remove video files of finished posts after a week (TikTok has its own copy).
 */
class WorkspacePostDue extends Command
{
    protected $signature = 'workspace:post-due';

    protected $description = 'Publish due RehoSpace Workspace posts and follow their processing';

    public const KEEP_FILES_DAYS = 7;

    public function handle(WorkspacePublisher $publisher): int
    {
        if (! Setting::enabled('workspace')) {
            return self::SUCCESS;
        }

        $due = WorkspacePost::with(['account', 'customer'])
            ->where(fn ($q) => $q->where(fn ($w) => $w->whereIn('status', ['scheduled', 'posting'])->where('publish_at', '<=', now()))
                ->orWhere(fn ($w) => $w->where('status', 'processing')->where(fn ($n) => $n->whereNull('next_check_at')->orWhere('next_check_at', '<=', now()))))
            ->orderBy('publish_at')->limit(20)->get();
        foreach ($due as $post) {
            $publisher->run($post);
        }

        WorkspacePost::whereIn('status', ['posted', 'failed', 'cancelled'])->whereNotNull('media_path')
            ->where('updated_at', '<', now()->subDays(self::KEEP_FILES_DAYS))->each(function (WorkspacePost $p) {
                if (($f = $p->mediaFile()) && is_file($f)) {
                    @unlink($f);
                }
                $p->update(['media_path' => null]);
            });

        return self::SUCCESS;
    }
}

<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\WorkspacePost;
use Illuminate\Http\Client\ConnectionException;
use RuntimeException;
use Throwable;

/**
 * Publishes customers' scheduled workspace posts (TikTok first) at the time they chose.
 *
 * TikTok's rules are kept at posting time too: the creator info is read again and the privacy the
 * customer chose must still be offered; interactions the creator has turned off stay off. After the
 * upload TikTok processes the video, so the post is checked every minute until it is published.
 * A network problem is retried (5, 15, 60 minutes); a refusal fails the post and the customer gets an SMS.
 */
class WorkspacePublisher
{
    public const RETRY_MINUTES = [5, 15, 60];

    public const CHECK_FOR_HOURS = 2;

    public function __construct(private TikTok $tiktok, private Sms $sms) {}

    public function run(WorkspacePost $post): void
    {
        try {
            match ($post->status) {
                'scheduled', 'posting' => $this->publish($post),
                'processing' => $this->check($post),
                default => null,
            };
        } catch (ConnectionException $e) {
            $this->retry($post, 'Could not reach TikTok: '.$e->getMessage());
        } catch (Throwable $e) {
            $this->fail($post, $e->getMessage());
        }
    }

    private function publish(WorkspacePost $post): void
    {
        $account = $post->account;
        if (! $account || ! $account->usable()) {
            throw new RuntimeException('TikTok is no longer connected. Connect TikTok again in the workspace.');
        }
        $file = $post->mediaFile();
        if (! $file || ! is_file($file)) {
            throw new RuntimeException('The video file is missing. Create the post again.');
        }

        $info = $this->tiktok->creatorInfo($account);
        if ($info['error'] === 'rate_limit_exceeded') {
            $this->retry($post, $this->tiktok->explain($info['error'], $info['message']));

            return;
        }
        if ($info['error'] !== 'ok') {
            throw new RuntimeException($this->tiktok->explain($info['error'], $info['message']));
        }
        $creator = $info['data'];
        $s = $post->settings ?? [];
        if (! in_array($s['privacy_level'] ?? '', $creator['privacy_level_options'] ?? [], true)) {
            throw new RuntimeException('The privacy you chose ('.($s['privacy_level'] ?? '-').') is no longer available for this TikTok account. Create the post again.');
        }

        $postInfo = [
            'title' => (string) $post->caption,
            'privacy_level' => $s['privacy_level'],
            'disable_comment' => ! empty($creator['comment_disabled']) || ! empty($s['disable_comment']),
            'disable_duet' => ! empty($creator['duet_disabled']) || ! empty($s['disable_duet']),
            'disable_stitch' => ! empty($creator['stitch_disabled']) || ! empty($s['disable_stitch']),
            'brand_organic_toggle' => ! empty($s['brand_organic_toggle']),
            'brand_content_toggle' => ! empty($s['brand_content_toggle']),
        ];

        $post->update(['status' => 'posting', 'attempts' => $post->attempts + 1]);
        $publishId = $this->tiktok->postVideo($account, $postInfo, $file, (string) $post->media_mime, (int) $post->media_size);
        $post->update(['status' => 'processing', 'remote_id' => $publishId, 'error' => null, 'next_check_at' => now()->addMinute()]);
        AuditLog::record('workspace.tiktok_sent', 'customer '.$post->customer_id, ['post' => $post->id, 'publish_id' => $publishId]);
    }

    private function check(WorkspacePost $post): void
    {
        $r = $this->tiktok->status($post->account, (string) $post->remote_id);
        if ($r['status'] === 'PUBLISH_COMPLETE') {
            $post->update(['status' => 'posted', 'posted_at' => now(), 'error' => null, 'next_check_at' => null]);
            AuditLog::record('workspace.tiktok_posted', 'customer '.$post->customer_id, ['post' => $post->id]);

            return;
        }
        if ($r['status'] === 'FAILED') {
            throw new RuntimeException('TikTok could not publish the video: '.($r['fail_reason'] ?: 'unknown reason').'.');
        }
        // publish_at is when it was sent (a retry moves it forward), so this is "processing for over 2 hours".
        if ($post->publish_at->lt(now()->subHours(self::CHECK_FOR_HOURS))) {
            throw new RuntimeException('TikTok has not finished processing the video after '.self::CHECK_FOR_HOURS.' hours. Look on TikTok; if it is not there, post again.');
        }
        $post->update(['next_check_at' => now()->addMinute()]);
    }

    private function retry(WorkspacePost $post, string $error): void
    {
        $n = max(1, $post->attempts);
        if ($n > count(self::RETRY_MINUTES)) {
            $this->fail($post, $error);

            return;
        }
        $post->update(['status' => 'scheduled', 'error' => $error, 'publish_at' => now()->addMinutes(self::RETRY_MINUTES[$n - 1]), 'attempts' => $n]);
    }

    private function fail(WorkspacePost $post, string $error): void
    {
        $post->update(['status' => 'failed', 'error' => mb_substr($error, 0, 1000), 'next_check_at' => null]);
        AuditLog::record('workspace.post_failed', 'customer '.$post->customer_id, ['post' => $post->id, 'error' => mb_substr($error, 0, 200)]);

        $c = $post->customer;
        if ($c?->phone) {
            $sw = ($c->lang ?? 'sw') !== 'en';
            $when = $post->publish_at->timezone('Africa/Dar_es_Salaam')->format('d/m H:i');
            $this->sms->send($c->phone, $sw
                ? "RehoSpace Workspace: posti yako ya TikTok ($when) haikuchapishwa. Fungua rehospace.com/sw/account/workspace kuona sababu."
                : "RehoSpace Workspace: your TikTok post ($when) was not published. Open rehospace.com/account/workspace to see why.",
                'workspace-failed-'.$post->id);
        }
    }
}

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

    public function __construct(private TikTok $tiktok, private Sms $sms, private VideoPrep $prep) {}

    /** TikTok's processing refusals in plain words. */
    public const FAIL_REASONS = [
        'frame_rate_check_failed' => 'TikTok accepts 23 to 60 frames per second and this video is outside that (slow-motion or high-speed recordings are). Record a normal video, or post again: new posts are converted automatically.',
        'file_format_check_failed' => 'TikTok did not accept the video format. Use an MP4 video recorded on the phone.',
        'duration_check_failed' => 'The video is too short or too long for this TikTok account.',
        'picture_size_check_failed' => 'The video picture is too small (TikTok wants at least 360 pixels).',
        'video_pull_failed' => 'TikTok could not fetch the video. Post again.',
        'spam_risk_too_many_posts' => 'TikTok daily post limit reached for this account. Try again tomorrow.',
        'spam_risk_user_banned_from_posting' => 'TikTok is not letting this account post right now.',
        'spam_risk_text' => 'TikTok flagged the caption. Change the caption and post again.',
        'auth_removed' => 'TikTok access was removed. Connect TikTok again.',
        'internal' => 'TikTok had a problem on its side. Post again later.',
    ];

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
        $file = $this->readyForTikTok($post, $file);
        $publishId = $this->tiktok->postVideo($account, $postInfo, $file, (string) $post->media_mime, (int) $post->media_size);
        $post->update(['status' => 'processing', 'remote_id' => $publishId, 'error' => null, 'next_check_at' => now()->addMinute()]);
        AuditLog::record('workspace.tiktok_sent', 'customer '.$post->customer_id, ['post' => $post->id, 'publish_id' => $publishId]);
    }

    /**
     * Convert the video once when TikTok would refuse it (frame rate outside 23-60, or an unusual codec).
     * The converted copy replaces the original. When the video cannot be read here, it goes as it is.
     */
    private function readyForTikTok(WorkspacePost $post, string $file): string
    {
        if (! empty($post->settings['converted'])) {
            return $file;
        }
        $why = $this->prep->problem($this->prep->probe($file));
        if ($why === null || $why === 'unreadable') {
            return $file;
        }
        $newPath = preg_replace('/\.[A-Za-z0-9]+$/', '', (string) $post->media_path).'-tiktok.mp4';
        $new = $this->prep->convert($file, \Illuminate\Support\Facades\Storage::disk('local')->path($newPath));
        @unlink($file);
        $post->update(['media_path' => $newPath, 'media_mime' => 'video/mp4', 'media_size' => filesize($new),
            'settings' => array_merge($post->settings ?? [], ['converted' => $why])]);
        AuditLog::record('workspace.video_converted', 'customer '.$post->customer_id, ['post' => $post->id, 'why' => $why]);

        return $new;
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
            $why = (string) ($r['fail_reason'] ?: 'unknown reason');
            throw new RuntimeException(self::FAIL_REASONS[$why] ?? 'TikTok could not publish the video: '.$why.'.');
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

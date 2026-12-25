<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PlatformAccount;
use App\Models\PostTarget;
use App\Models\Setting;
use App\Support\Caption;
use App\Support\Cta;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Publishes one post target. Platforms without a connected, approved API go to the
 * manual queue (/admin/today). Failures retry with backoff, then the owner gets an SMS.
 */
class Poster
{
    public const GOOGLE_NOT_CONNECTED = 'Google Business Profile is not connected.';

    public const GOOGLE_WAIT_HOURS = 3;

    public const GOOGLE_WAIT_DAYS = 3;

    public function __construct(private Meta $meta, private Sms $sms, private LinkedIn $linkedin, private Pinterest $pinterest, private GoogleBusiness $google, private TikTok $tiktok) {}

    public function run(PostTarget $t): void
    {
        $post = $t->post;
        $account = PlatformAccount::for($t->platform);

        // Google posts are never handed to the owner to post by hand: without a connected business they are skipped,
        // and connecting Google later puts every future one back (GoogleBusinessController::addToScheduledPosts).
        if ($t->platform === 'google' && (! $account?->usable() || empty($account->extra['location']))) {
            if ($t->status === 'pending') {
                $t->update(['status' => 'skipped', 'error' => self::GOOGLE_NOT_CONNECTED]);
            }

            return;
        }

        // A TikTok video already handed over is followed to the end, even if automatic TikTok was switched off since.
        $following = $t->platform === 'tiktok' && $t->status === 'posting' && $t->remote_id;
        if (! $following && (in_array($t->platform, config('hub.poster.manual'), true) || ! $account?->usable() || ! $this->automatic($t->platform)
            || ($t->platform === 'tiktok' && ! $this->tiktokReady($t, $account)))) {
            if ($t->status === 'pending') {
                $t->update(['status' => 'manual']);
            }

            return;
        }

        if ($t->status === 'pending' && ($why = $this->gateProblem($t))) {
            $t->update(['status' => 'held', 'error' => $why]);
            $this->sms->owner("RehoSpace: {$post->code} ({$t->platform}) held: $why. See /admin/today", 'held-'.$t->id);
            AuditLog::record('poster.held', $post->code.' '.$t->platform, ['why' => $why]);

            return;
        }

        try {
            match ($t->platform) {
                'facebook' => $this->facebook($t, $account),
                'instagram' => $this->instagram($t, $account),
                'linkedin' => $this->linkedinPost($t, $account),
                'pinterest' => $this->pinterestPin($t, $account),
                'google' => $this->googlePost($t, $account),
                'tiktok' => $this->tiktokPost($t, $account),
            };
        } catch (GoogleAccessPending $e) {
            $this->googleWaiting($t, $e->getMessage());
        } catch (Throwable $e) {
            $this->failed($t, $e->getMessage());
        }
    }

    private function automatic(string $platform): bool
    {
        // Pinterest in trial (sandbox) mode: pins only the owner sees, so those posts stay on the hand-posting list.
        return in_array($platform, ['facebook', 'instagram', 'linkedin', 'google'], true)
            || ($platform === 'pinterest' && ! $this->pinterest->sandbox())
            || ($platform === 'tiktok' && Setting::enabled('tiktok_auto') && self::tiktokChoices() && $this->tiktok->mode() === 'production');
    }

    /** The owner's standing TikTok choices (privacy, interactions, disclosure), saved once at /admin/tiktok/auto. */
    public static function tiktokChoices(): ?array
    {
        $c = Setting::get('tiktok.auto_choices');
        $c = is_string($c) ? json_decode($c, true) : $c;

        return is_array($c) && ! empty($c['privacy_level']) ? $c : null;
    }

    /** Connected in production, and the post has a video (TikTok takes videos only): otherwise it waits on Today. */
    private function tiktokReady(PostTarget $t, PlatformAccount $acc): bool
    {
        return ($acc->extra['mode'] ?? null) === 'production' && $t->post->tiktokVideo() !== null;
    }

    /**
     * Hand the video to TikTok with the owner's saved choices, checked against the latest creator info,
     * then come back each minute until TikTok says it is published.
     */
    private function tiktokPost(PostTarget $t, PlatformAccount $acc): void
    {
        if ($t->status !== 'posting' || ! $t->remote_id) {
            $c = self::tiktokChoices();
            $info = $this->tiktok->creatorInfo($acc);
            if ($info['error'] !== 'ok') {
                throw new \RuntimeException($this->tiktok->explain($info['error'], $info['message']));
            }
            $creator = $info['data'];
            if (! in_array($c['privacy_level'], $creator['privacy_level_options'] ?? [], true)) {
                throw new \RuntimeException('The saved TikTok privacy choice is no longer offered for this account. Choose again under TikTok settings.');
            }
            $branded = ! empty($c['branded_content']);
            $path = public_path('media/'.$t->post->tiktokVideo());
            $t->update(['status' => 'posting', 'attempts' => $t->attempts + 1]);
            $id = $this->tiktok->postVideo($acc, [
                'title' => Caption::for($t),
                'privacy_level' => $c['privacy_level'],
                'disable_comment' => ! empty($creator['comment_disabled']) || empty($c['allow_comment']),
                'disable_duet' => ! empty($creator['duet_disabled']) || empty($c['allow_duet']),
                'disable_stitch' => ! empty($creator['stitch_disabled']) || empty($c['allow_stitch']),
                'brand_organic_toggle' => ! empty($c['your_brand']),
                'brand_content_toggle' => $branded,
            ], $path, 'video/mp4');
            if (! empty($creator['creator_username'])) {
                $acc->update(['extra' => array_merge($acc->extra ?? [], ['username' => $creator['creator_username']])]);
            }
            $t->update(['remote_id' => $id, 'next_try_at' => now()->addMinute()]);

            return;
        }

        $s = $this->tiktok->status($acc, $t->remote_id);
        if ($s['status'] === 'PUBLISH_COMPLETE') {
            $video = $s['post_ids'][0] ?? null;
            $user = $acc->extra['username'] ?? null;
            $this->posted($t, (string) ($video ?? $t->remote_id), $video && $user ? "https://www.tiktok.com/@$user/video/$video" : null);
        } elseif ($s['status'] === 'FAILED') {
            $t->update(['remote_id' => null]);
            throw new \RuntimeException('TikTok could not publish the video: '.($s['fail_reason'] ?: 'no reason given').'.');
        } else {
            $t->update(['next_try_at' => now()->addMinute()]);
        }
    }

    private function facebook(PostTarget $t, PlatformAccount $acc): void
    {
        $t->update(['status' => 'posting', 'attempts' => $t->attempts + 1]);
        $yt = $t->post->youtubeToPost();
        [$id, $link] = $this->meta->postFacebook($acc, Caption::for($t), $yt ? null : $t->post->mediaFor('facebook'), $yt ?? $t->post->goUrl('facebook'));
        $this->posted($t, $id, $link);
    }

    /** Container first; videos take a while, so we come back for them on the next run. */
    private function instagram(PostTarget $t, PlatformAccount $acc): void
    {
        $media = $t->post->mediaFor('instagram');
        if (! $media) {
            $t->update(['status' => 'skipped', 'error' => 'Instagram needs an image or a video.']);

            return;
        }

        if ($t->status !== 'posting' || ! $t->remote_id) {
            $container = $this->meta->instagramContainer($acc, Caption::for($t), $media);
            $t->update(['status' => 'posting', 'remote_id' => $container, 'attempts' => $t->attempts + 1, 'next_try_at' => now()->addMinute()]);
        }

        $status = $this->meta->containerStatus($acc, $t->remote_id);
        if ($status === 'FINISHED') {
            [$id, $link] = $this->meta->instagramPublish($acc, $t->remote_id);
            $this->posted($t, $id, $link);
        } elseif (in_array($status, ['ERROR', 'EXPIRED'], true)) {
            $t->update(['remote_id' => null]);
            throw new \RuntimeException("Instagram could not process the media ($status).");
        } else {
            $t->update(['next_try_at' => now()->addMinute()]);
        }
    }

    /** Pictures post at once; a video is uploaded, then we come back until LinkedIn has processed it. */
    private function linkedinPost(PostTarget $t, PlatformAccount $acc): void
    {
        $post = $t->post;
        $media = $post->mediaFor('linkedin');
        $file = $media ? public_path('media/'.ltrim($media['path'], '/')) : null;
        if ($media && ! is_file($file)) {
            throw new \RuntimeException('Media file missing on the server: '.$media['path']);
        }

        if ($media && $media['kind'] === 'video') {
            if ($t->status !== 'posting' || ! $t->remote_id) {
                $urn = $this->linkedin->uploadVideo($acc, $file);
                $t->update(['status' => 'posting', 'remote_id' => $urn, 'attempts' => $t->attempts + 1, 'next_try_at' => now()->addMinute()]);
            }
            $status = $this->linkedin->videoStatus($acc, $t->remote_id);
            if ($status === 'PROCESSING_FAILED') {
                $t->update(['remote_id' => null]);
                throw new \RuntimeException('LinkedIn could not process the video.');
            }
            if ($status !== 'AVAILABLE') {
                $t->update(['next_try_at' => now()->addMinute()]);

                return;
            }
            [$id, $link] = $this->linkedin->post($acc, Caption::for($t), $t->remote_id, $post->title);
            $this->posted($t, $id, $link);

            return;
        }

        $t->update(['status' => 'posting', 'attempts' => $t->attempts + 1]);
        $urn = $media ? $this->linkedin->uploadImage($acc, $file) : null;
        [$id, $link] = $this->linkedin->post($acc, Caption::for($t), $urn, $post->title, $post->youtubeToPost());
        $this->posted($t, $id, $link);
    }

    /** One pin: the tall picture, the post title, the caption and the tracked link. */
    private function pinterestPin(PostTarget $t, PlatformAccount $acc): void
    {
        $media = $t->post->mediaFor('pinterest');
        if (! $media || $media['kind'] !== 'image') {
            $t->update(['status' => 'skipped', 'error' => 'Pinterest needs a picture.']);

            return;
        }
        $t->update(['status' => 'posting', 'attempts' => $t->attempts + 1]);
        [$id, $link] = $this->pinterest->pin($acc, $t->post->title, Caption::for($t), $media['url'], $t->post->goUrl('pinterest'));
        $this->posted($t, $id, $link);
    }

    /** A "What's new" post on our Google Business Profile: the picture, the text without phone numbers, a "Learn more" button. */
    private function googlePost(PostTarget $t, PlatformAccount $acc): void
    {
        if (empty($acc->extra['location'])) {
            throw new \RuntimeException('No Google business chosen. Open Home > Google Business Profile and pick one.');
        }
        $media = $t->post->mediaFor('google');
        $t->update(['status' => 'posting', 'attempts' => $t->attempts + 1]);
        [$id, $link] = $this->google->post($acc, Caption::for($t), ($media['kind'] ?? null) === 'image' ? $media['url'] : null,
            $t->post->goUrl('google'), (string) $t->post->lang);
        $this->posted($t, $id, $link);
    }

    /**
     * Google has not opened API access yet: the post waits and is tried again every few hours, without
     * counting as a failure. One SMS a day at most. A post that waited 3 days is skipped (old news).
     */
    private function googleWaiting(PostTarget $t, string $error): void
    {
        if ($t->post->publish_at && $t->post->publish_at->lt(now()->subDays(self::GOOGLE_WAIT_DAYS))) {
            $t->update(['status' => 'skipped', 'error' => 'Google access was not open within '.self::GOOGLE_WAIT_DAYS.' days. '.$error, 'next_try_at' => null]);

            return;
        }
        $t->update(['status' => 'pending', 'error' => $error, 'attempts' => max(0, $t->attempts - 1), 'next_try_at' => now()->addHours(self::GOOGLE_WAIT_HOURS)]);
        if (\Illuminate\Support\Facades\Cache::add('google-waiting-sms:'.now('Africa/Dar_es_Salaam')->toDateString(), 1, now()->addDay())) {
            $this->sms->owner('RehoSpace: Google bado haijafungua API ya Business Profile. Posti za Google zinasubiri na zitajaribiwa tena kila saa '
                .self::GOOGLE_WAIT_HOURS.'.', 'google-waiting');
            AuditLog::record('poster.google_waiting', $t->post->code, ['error' => mb_substr($error, 0, 200)]);
        }
    }

    private function posted(PostTarget $t, string $id, ?string $link): void
    {
        $t->update(['status' => 'posted', 'remote_id' => $id, 'permalink' => $link, 'error' => null, 'posted_at' => now(), 'next_try_at' => null]);
        AuditLog::record('poster.posted', $t->post->code.' '.$t->platform, ['id' => $id]);
    }

    private function failed(PostTarget $t, string $error): void
    {
        $delays = config('hub.poster.retry_minutes');
        $attempts = max(1, $t->attempts);
        if ($attempts <= count($delays)) {
            $t->update(['status' => 'pending', 'error' => $error, 'next_try_at' => now()->addMinutes($delays[$attempts - 1])]);

            return;
        }
        // Say what to do: reconnect only when the connection itself is broken.
        if (in_array($t->platform, ['facebook', 'instagram', 'linkedin'], true) && ($acc = PlatformAccount::for($t->platform))) {
            $error .= match (app(AccountHealth::class)->check($acc)['ok']) {
                true => ' The connection itself works: press Try now.',
                false => ' The connection is not working: press Reconnect on Home.',
                default => '',
            };
        }
        $t->update(['status' => 'failed', 'error' => $error, 'next_try_at' => null]);
        $this->sms->owner("RehoSpace: {$t->post->code} failed on {$t->platform}: ".mb_substr($error, 0, 90).'. See /admin/today', 'failed-'.$t->id);
        AuditLog::record('poster.failed', $t->post->code.' '.$t->platform, ['error' => $error]);
    }

    /** The download gate: never send people to a page that does not work. */
    public function gateProblem(PostTarget $t): ?string
    {
        $post = $t->post;
        if (! Cta::needsGate($post)) {
            return null;
        }
        if (str_starts_with($post->cta, 'download_') && ! Setting::enabled('downloads')) {
            return 'downloads are switched off';
        }
        $url = Cta::destination($post, $t->platform);
        try {
            $res = Http::timeout(15)->get($url);
        } catch (Throwable $e) {
            return 'link not reachable';
        }

        return $res->successful() ? null : 'link answers '.$res->status();
    }
}

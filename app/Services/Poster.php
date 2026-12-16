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
    public function __construct(private Meta $meta, private Sms $sms, private LinkedIn $linkedin, private Pinterest $pinterest) {}

    public function run(PostTarget $t): void
    {
        $post = $t->post;
        $account = PlatformAccount::for($t->platform);

        if (in_array($t->platform, config('hub.poster.manual'), true) || ! $account?->usable() || ! $this->automatic($t->platform)) {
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
            };
        } catch (Throwable $e) {
            $this->failed($t, $e->getMessage());
        }
    }

    private function automatic(string $platform): bool
    {
        // Pinterest in trial (sandbox) mode: pins only the owner sees, so those posts stay on the hand-posting list.
        return in_array($platform, ['facebook', 'instagram', 'linkedin'], true)
            || ($platform === 'pinterest' && ! $this->pinterest->sandbox());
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

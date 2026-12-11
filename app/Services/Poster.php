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
    public function __construct(private Meta $meta, private Sms $sms) {}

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
            $this->sms->owner("RehoSpace: {$post->code} ({$t->platform}) imesimamishwa: $why. Angalia /admin/today", 'held-'.$t->id);
            AuditLog::record('poster.held', $post->code.' '.$t->platform, ['why' => $why]);

            return;
        }

        try {
            match ($t->platform) {
                'facebook' => $this->facebook($t, $account),
                'instagram' => $this->instagram($t, $account),
            };
        } catch (Throwable $e) {
            $this->failed($t, $e->getMessage());
        }
    }

    private function automatic(string $platform): bool
    {
        return in_array($platform, ['facebook', 'instagram'], true);
    }

    private function facebook(PostTarget $t, PlatformAccount $acc): void
    {
        $t->update(['status' => 'posting', 'attempts' => $t->attempts + 1]);
        [$id, $link] = $this->meta->postFacebook($acc, Caption::for($t), $t->post->mediaFor('facebook'), $t->post->goUrl('facebook'));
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
        $t->update(['status' => 'failed', 'error' => $error, 'next_try_at' => null]);
        $this->sms->owner("RehoSpace: {$t->post->code} haikupostiwa {$t->platform}: ".mb_substr($error, 0, 90).'. Angalia /admin/today', 'failed-'.$t->id);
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

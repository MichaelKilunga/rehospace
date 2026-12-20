<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\MusicTrack;
use App\Models\Post;
use App\Models\Setting;
use App\Support\YouTube;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * Puts music under a post's video before it goes out. Platforms do not let other programs pick from their own
 * song lists, so the music must be inside the file. The original file is never changed, and a post never waits
 * for music: if anything fails, it goes out as it is.
 */
class Music
{
    private const PICTURE_SECONDS = 30;   // owner: time to read the picture and hear the music

    /** Is the mixing program on this server? */
    public function ready(): bool
    {
        return (bool) cache()->remember('music.ffmpeg', 300, fn () => (int) rescue(fn () => $this->run(['-version'], 10)->isSuccessful(), false, false));
    }

    public function trackFor(Post $post): ?MusicTrack
    {
        if ($post->music === 'none') {
            return null;
        }
        if (ctype_digit((string) $post->music) && ($own = MusicTrack::where('active', true)->find((int) $post->music))) {
            return $own;
        }
        $all = MusicTrack::where('active', true)->orderBy('id')->get();

        return $all->isEmpty() ? null : $all[$post->id % $all->count()];
    }

    /** @return array{0: string, 1: string}|null "video" or "image", and its path */
    private function source(Post $post): ?array
    {
        $items = collect($post->media ?? []);
        if ($v = $items->firstWhere('kind', 'video')) {
            return ['video', $v['path']];
        }
        if (! Setting::enabled('post_music_pictures') || YouTube::id($post->youtube_url)) {
            return null;
        }
        $images = $items->where('kind', 'image');
        $path = ($images->firstWhere('size', 'story') ?? $images->firstWhere('size', 'feed') ?? $images->first())['path'] ?? $post->cover;

        return $path ? ['image', $path] : null;
    }

    /** Make the copy with music if it is needed and not there yet. True when a new copy was made. */
    public function prepare(Post $post): bool
    {
        if (! Setting::enabled('post_music') || ! $this->ready()) {
            return false;
        }
        $track = $this->trackFor($post);
        $source = $track ? $this->source($post) : null;
        $in = $source ? public_path('media/'.ltrim($source[1], '/')) : null;
        if (! $source || ! is_file($in) || ! is_file($track->path())) {
            return false;
        }
        $key = substr(md5(implode('|', [$track->id, $track->file, $track->start_at, $source[1], filemtime($in), $source[0] === 'image' ? self::PICTURE_SECONDS : ''])), 0, 12);
        $old = $post->music_media;
        if (($old['key'] ?? null) === $key && is_file(public_path('media/'.$old['path']))) {
            return false;
        }

        $name = 'music/'.strtolower(preg_replace('/[^A-Za-z0-9-]/', '', $post->code)).'-'.$key.'.mp4';
        if (! is_dir(public_path('media/music'))) {
            mkdir(public_path('media/music'), 0750, true);
        }
        $part = storage_path('app/private/music/part-'.$post->id.'-'.$key.'.mp4');
        try {
            $this->mix($source[0], $in, $track, $part);
            if (! rename($part, public_path('media/'.$name))) {
                throw new RuntimeException('The new video could not be saved.');
            }
        } catch (Throwable $e) {
            @unlink($part);
            AuditLog::record('music.failed', $post->code, ['error' => mb_substr($e->getMessage(), 0, 200)]);

            return false;
        }
        $post->update(['music_media' => ['path' => $name, 'key' => $key, 'from' => $source[0], 'meta_only' => $track->meta_only, 'track' => $track->id]]);
        if (! empty($old['path']) && $old['path'] !== $name) {
            @unlink(public_path('media/'.$old['path']));
        }

        return true;
    }

    private function mix(string $kind, string $in, MusicTrack $track, string $out): void
    {
        $song = ['-ss', (string) $track->start_at, '-stream_loop', '-1', '-i', $track->path()];
        $sec = self::PICTURE_SECONDS;
        $quiet = true;
        if ($kind === 'video') {
            $info = $this->run(['-i', $in, '-af', 'volumedetect', '-vn', '-f', 'null', '-'], 120)->getErrorOutput();
            if (! preg_match('/Duration: (\d+):(\d+):([\d.]+)/', $info, $m)) {
                throw new RuntimeException('The video could not be read.');
            }
            $sec = $m[1] * 3600 + $m[2] * 60 + (float) $m[3];
            $quiet = ! preg_match('/mean_volume: (-?[\d.]+) dB/', $info, $v) || (float) $v[1] < -60;
        }
        $fade = sprintf('loudnorm=I=-16:TP=-1.5:LRA=11,afade=t=in:d=0.4,afade=t=out:st=%.2F:d=1.5', max(0, $sec - 1.5));
        $end = ['-t', sprintf('%.2F', $sec), '-c:a', 'aac', '-b:a', '160k', '-ar', '44100', '-ac', '2', '-movflags', '+faststart', '-f', 'mp4', $out];

        $args = match (true) {
            $kind === 'image' => ['-loop', '1', '-framerate', '30', '-i', $in, ...$song, '-map', '0:v:0', '-map', '1:a:0',
                '-vf', 'scale=1080:1920:force_original_aspect_ratio=decrease,pad=1080:1920:(ow-iw)/2:(oh-ih)/2:color=white,format=yuv420p',
                '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '20', '-af', $fade, ...$end],
            $quiet => ['-i', $in, ...$song, '-map', '0:v:0', '-map', '1:a:0', '-c:v', 'copy', '-af', $fade, ...$end],
            // Somebody is talking: keep the voice, the music stays low behind it.
            default => ['-i', $in, ...$song, '-filter_complex', "[1:a]{$fade},volume=0.15[m];[0:a][m]amix=inputs=2:duration=first:normalize=0[a]",
                '-map', '0:v:0', '-map', '[a]', '-c:v', 'copy', ...$end],
        };
        $p = $this->run(['-y', '-loglevel', 'error', ...$args], 300);
        if (! $p->isSuccessful() || ! is_file($out) || filesize($out) < 1000) {
            throw new RuntimeException('Mixing failed: '.trim($p->getErrorOutput()));
        }
    }

    private function run(array $args, int $seconds): Process
    {
        $p = new Process([config('hub.ffmpeg'), '-hide_banner', '-nostdin', ...$args]);
        $p->setTimeout($seconds);
        $p->run();

        return $p;
    }

    /** A song changed or went away: posts that are still waiting get a new copy. */
    public function forget(MusicTrack $track): void
    {
        Post::whereIn('status', ['scheduled', 'draft'])->where('music_media->track', $track->id)->get()->each(fn (Post $p) => $this->drop($p));
    }

    public function drop(Post $post): void
    {
        if ($path = $post->music_media['path'] ?? null) {
            @unlink(public_path('media/'.$path));
        }
        $post->update(['music_media' => null]);
    }
}

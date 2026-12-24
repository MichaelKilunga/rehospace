<?php

namespace App\Services;

use Symfony\Component\Process\Process;

/**
 * Makes a customer's video acceptable to TikTok before upload, so posts do not fail on technical checks.
 * TikTok wants 23-60 frames per second, MP4/MOV/WebM with H.264 (or H.265/VP8/VP9), and at least 360 px.
 * Phones often record slow motion (120/240 fps) or variable frame rates; those are converted to
 * 30 fps H.264 + AAC MP4. A video that already fits is sent as it is (no quality loss).
 */
class VideoPrep
{
    public const MIN_FPS = 23;

    public const MAX_FPS = 60;

    /** @return array{fps: ?float, codec: ?string, width: ?int, height: ?int}|null null when the file cannot be read */
    public function probe(string $path): ?array
    {
        $p = new Process([$this->ffprobe(), '-v', 'error', '-select_streams', 'v:0',
            '-show_entries', 'stream=codec_name,width,height,avg_frame_rate,r_frame_rate', '-of', 'json', $path]);
        $p->setTimeout(60);
        $p->run();
        if (! $p->isSuccessful()) {
            return null;
        }
        $s = json_decode($p->getOutput(), true)['streams'][0] ?? null;
        if (! $s) {
            return null;
        }

        return [
            'fps' => self::rate($s['avg_frame_rate'] ?? null) ?? self::rate($s['r_frame_rate'] ?? null),
            'codec' => $s['codec_name'] ?? null,
            'width' => isset($s['width']) ? (int) $s['width'] : null,
            'height' => isset($s['height']) ? (int) $s['height'] : null,
        ];
    }

    /** Why this video needs converting for TikTok, or null when it can go as it is. */
    public function problem(?array $info): ?string
    {
        if (! $info) {
            return 'unreadable';
        }
        if ($info['fps'] !== null && ($info['fps'] < self::MIN_FPS || $info['fps'] > self::MAX_FPS)) {
            return 'frame rate '.round($info['fps'], 1);
        }
        if (! in_array($info['codec'], ['h264', 'hevc', 'vp8', 'vp9'], true)) {
            return 'codec '.($info['codec'] ?? '?');
        }

        return null;
    }

    /**
     * Convert to TikTok-safe MP4 (30 fps, H.264, AAC, even dimensions, same size).
     * Returns the new file's path; throws when ffmpeg fails.
     */
    public function convert(string $from, string $to): string
    {
        $p = new Process([$this->ffmpeg(), '-hide_banner', '-nostdin', '-y', '-i', $from,
            '-vf', 'fps=30,scale=trunc(iw/2)*2:trunc(ih/2)*2',
            '-c:v', 'libx264', '-preset', 'veryfast', '-crf', '23', '-pix_fmt', 'yuv420p',
            '-c:a', 'aac', '-b:a', '128k', '-movflags', '+faststart', $to]);
        $p->setTimeout(900);
        $p->run();
        if (! $p->isSuccessful() || ! is_file($to) || filesize($to) < 1) {
            @unlink($to);
            throw new \RuntimeException('The video could not be converted for TikTok ('.mb_substr(trim($p->getErrorOutput()), -200).').');
        }

        return $to;
    }

    private static function rate(?string $r): ?float
    {
        if (! $r || ! str_contains($r, '/')) {
            return is_numeric($r) ? (float) $r : null;
        }
        [$a, $b] = array_map('floatval', explode('/', $r, 2));

        return $b > 0 && $a > 0 ? $a / $b : null;
    }

    private function ffmpeg(): string
    {
        return (string) config('hub.ffmpeg', 'ffmpeg');
    }

    private function ffprobe(): string
    {
        $ff = $this->ffmpeg();

        return str_ends_with($ff, 'ffmpeg') ? substr($ff, 0, -6).'ffprobe' : 'ffprobe';
    }
}

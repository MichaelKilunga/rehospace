<?php

namespace App\Support;

/** Every form of YouTube link people paste, read in one place. Vimeo links can be embedded too. */
class YouTube
{
    /** The 11-character video id, or null when it is not a link to one YouTube video. */
    public static function id(?string $url): ?string
    {
        $url = trim((string) $url);
        if (! preg_match('~^(?:https?://)?(?:www\.|m\.|music\.)?(youtube\.com|youtube-nocookie\.com|youtu\.be)/(.+)$~i', $url, $m)) {
            return null;
        }
        [$host, $rest] = [strtolower($m[1]), $m[2]];
        if ($host === 'youtu.be') {
            $ok = preg_match('~^([A-Za-z0-9_-]{11})(?:[?&#/]|$)~', $rest, $v);
        } else {
            $ok = preg_match('~^(?:embed|shorts|live|v)/([A-Za-z0-9_-]{11})(?:[?&#/]|$)~', $rest, $v)
                || preg_match('~^watch/?\?(?:[^#]*&)?v=([A-Za-z0-9_-]{11})(?:[&#]|$)~', $rest, $v);
        }

        return $ok ? $v[1] : null;
    }

    public static function embed(?string $url): ?string
    {
        return ($id = self::id($url)) ? 'https://www.youtube-nocookie.com/embed/'.$id : null;
    }

    public static function watch(string $id): string
    {
        return 'https://www.youtube.com/watch?v='.$id;
    }

    public static function picture(string $id): string
    {
        return 'https://i.ytimg.com/vi/'.$id.'/hqdefault.jpg';
    }

    /** YouTube or Vimeo as an embeddable address; null for anything else (then it is shown as a link). */
    public static function embedAny(?string $url): ?string
    {
        if ($yt = self::embed($url)) {
            return $yt;
        }

        return preg_match('~vimeo\.com/(?:video/)?(\d+)~', (string) $url, $m) ? 'https://player.vimeo.com/video/'.$m[1] : null;
    }

    /** Validation for an optional YouTube field in the admin. */
    public static function rule(): \Closure
    {
        return function (string $field, mixed $value, \Closure $fail) {
            if ((string) $value !== '' && self::id((string) $value) === null) {
                $fail('That is not a link to a YouTube video. Copy it with Share on YouTube, e.g. https://youtu.be/abc123def45.');
            }
        };
    }
}

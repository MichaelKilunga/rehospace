<?php

namespace App\Support;

use App\Models\Post;

/** Where a post's call to action leads. Every target is reached through /go/{code}. */
class Cta
{
    public const LABELS = [
        'download_rehopos' => ['Pakua RehoPOS bure', 'Download RehoPOS free'],
        'download_pillpointone' => ['Pakua PillPointOne bure', 'Download PillPointOne free'],
        'trial_daycare' => ['Jaribu DaycareMIS bure siku 7', 'Try DaycareMIS free for 7 days'],
        'trial_rehopos' => ['Jaribu RehoPOS bure siku 7', 'Try RehoPOS free for 7 days'],
        'trial_pillpointone' => ['Jaribu PillPointOne bure siku 7', 'Try PillPointOne free for 7 days'],
        'pushsms' => ['Fungua akaunti ya PushSMS bure', 'Open a free PushSMS account'],
        'whatsapp' => ['Tuandikie WhatsApp', 'Message us on WhatsApp'],
        'url' => ['Fungua', 'Open'],
    ];

    public static function label(Post $post): string
    {
        return self::LABELS[$post->cta][$post->lang === 'en' ? 1 : 0] ?? self::LABELS['whatsapp'][0];
    }

    /** The final destination of /go/{code}. */
    public static function destination(Post $post, ?string $platform = null): string
    {
        $q = http_build_query(array_filter(['ref' => $post->code, 'p' => $platform]));
        $prefix = $post->lang === 'en' ? '' : '/sw';

        return match ($post->cta) {
            'download_rehopos' => url("$prefix/download/rehopos").'?'.$q,
            'download_pillpointone' => url("$prefix/download/pillpointone").'?'.$q,
            'trial_daycare' => 'https://daycare.rehospace.com/register?ref='.$post->code,
            'trial_rehopos' => 'https://pos.rehospace.com/register?ref='.$post->code,
            'trial_pillpointone' => 'https://pillpointone.com/register?ref='.$post->code,
            'pushsms' => 'https://pushsms.rehospace.com/register?ref='.$post->code,
            'url' => (string) $post->cta_url,
            default => self::whatsapp($post),
        };
    }

    public static function whatsapp(Post $post): string
    {
        $text = $post->lang === 'en'
            ? "Hello RehoSpace, I saw post {$post->code}. Please tell me more."
            : "Habari RehoSpace, nimeona tangazo {$post->code}. Naomba maelezo zaidi.";

        return 'https://wa.me/'.config('site.whatsapp').'?text='.rawurlencode($text);
    }

    /** Targets that must answer before a post that leads there is published (the download gate). */
    public static function needsGate(Post $post): bool
    {
        return in_array($post->cta, ['download_rehopos', 'download_pillpointone', 'trial_daycare', 'trial_rehopos', 'trial_pillpointone', 'pushsms', 'url'], true);
    }
}

<?php

namespace App\Support;

use App\Models\PostTarget;

/** The caption each platform gets: the post's text plus a tracked link where links work. */
class Caption
{
    public static function for(PostTarget $t): string
    {
        $post = $t->post;
        $text = trim($t->captionText());

        return match ($t->platform) {
            // Links in captions are clickable here.
            'facebook', 'linkedin', 'threads', 'whatsapp' => $text."\n\n👉 ".$post->goUrl($t->platform),
            // Not clickable: give a short address people can type.
            'instagram', 'tiktok' => $text."\n\n🔗 ".preg_replace('#^https?://#', '', $post->shareUrl()),
            default => $text,
        };
    }
}

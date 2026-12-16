<?php

namespace App\Console\Commands;

use App\Models\Post;
use App\Models\Setting;
use App\Services\Music;
use Illuminate\Console\Command;

/** Every five minutes: put music under the posts of the next two days, so they can be heard before they go out. */
class MixMusic extends Command
{
    protected $signature = 'hub:mix-music';

    protected $description = 'Prepare the copies with music for posts going out soon';

    public function handle(Music $music): int
    {
        if (! Setting::enabled('post_music') || ! $music->ready()) {
            return self::SUCCESS;
        }
        $made = 0;
        $posts = Post::where('type', 'social')->where('status', 'scheduled')->whereBetween('publish_at', [now(), now()->addDays(2)])->orderBy('publish_at')->get();
        foreach ($posts as $post) {
            $made += (int) $music->prepare($post);
            if ($made >= 4) {
                break;   // the rest on the next run; the server has other work
            }
        }
        $this->line("$made prepared");

        return self::SUCCESS;
    }
}

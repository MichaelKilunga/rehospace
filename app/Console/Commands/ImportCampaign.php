<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\Campaign;
use App\Models\Post;
use App\Models\PostTarget;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Loads a campaign folder made by the poster build (publish.json + PNGs/MP4s) as scheduled social posts.
 * Images are saved as JPEG (Instagram takes JPEG only) under public/media/{folder}/; MP4s are copied as they are.
 * Safe to run again: posts already published are left alone; the others are updated,
 * so running it with another --time moves every post that has not gone out yet.
 */
class ImportCampaign extends Command
{
    protected $signature = 'hub:import-campaign {dir : Folder with publish.json}
        {--time= : Post time for every post, HH:MM East Africa time (default: the time in publish.json)}
        {--folder= : Folder name under public/media (default: from the campaign name)}
        {--dry : Check only, change nothing}';

    protected $description = 'Import a campaign (publish.json + images) as scheduled social posts';

    private const TZ = 'Africa/Dar_es_Salaam';

    public function handle(): int
    {
        $dir = rtrim((string) $this->argument('dir'), '/\\');
        $json = json_decode((string) @file_get_contents($dir.'/publish.json'), true);
        if (! is_array($json) || empty($json['posts'])) {
            $this->error("No posts found in $dir/publish.json");

            return self::FAILURE;
        }

        $time = $this->option('time');
        if ($time !== null && ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $time)) {
            $this->error('--time must look like 05:00 or 19:00');

            return self::FAILURE;
        }

        $name = (string) ($json['campaign'] ?? 'Kampeni');
        $folder = $this->option('folder') ?: 'kampeni-'.Str::slug($name);
        $dry = (bool) $this->option('dry');

        // Check everything before changing anything.
        $problems = [];
        foreach ($json['posts'] as $p) {
            if (! preg_match('/^[A-Z]{2}\d{2}$/', $p['code'] ?? '')) {
                $problems[] = 'bad code: '.json_encode($p['code'] ?? null);
            }
            if (! array_key_exists($p['product'] ?? '', Post::PRODUCTS)) {
                $problems[] = ($p['code'] ?? '?').': unknown product';
            }
            foreach ($p['media'] ?? [] as $m) {
                if (! is_file($dir.'/'.$m['file'])) {
                    $problems[] = $p['code'].': missing '.$m['file'];
                } elseif (! preg_match(($m['kind'] ?? 'image') === 'video' ? '/\.mp4$/i' : '/\.(png|jpe?g)$/i', $m['file'])) {
                    $problems[] = $p['code'].': unsupported file '.$m['file'];
                }
            }
            if (preg_match('/TZS|Tsh|\d{1,3},\d{3}/i', ($p['caption'] ?? '').($p['title'] ?? ''))) {
                $problems[] = $p['code'].': looks like a price';
            }
        }
        if ($problems) {
            $this->error(implode("\n", $problems));

            return self::FAILURE;
        }

        $dates = collect($json['posts'])->pluck('publish_at')->sort()->values();
        $campaign = $dry ? null : Campaign::updateOrCreate(['name' => $name], [
            'starts_on' => substr($dates->first(), 0, 10),
            'ends_on' => substr($dates->last(), 0, 10),
        ]);

        $made = $updated = $skipped = 0;
        foreach ($json['posts'] as $p) {
            $at = CarbonImmutable::parse($p['publish_at'])->setTimezone(self::TZ);
            if ($time !== null) {
                [$h, $i] = array_map('intval', explode(':', $time));
                $at = $at->setTime($h, $i);
            }

            $post = Post::where('code', $p['code'])->first();
            if ($post && $post->status === 'published') {
                $skipped++;
                $this->line("{$p['code']}: already published, left alone");

                continue;
            }
            if ($dry) {
                $this->line("{$p['code']}: ".($post ? 'update' : 'new').' at '.$at->format('D d M H:i').' EAT');

                continue;
            }

            $media = [];
            foreach ($p['media'] as $m) {
                $base = $folder.'/'.strtolower($p['code']).'-'.$m['size'];
                if (($m['kind'] ?? 'image') === 'video') {
                    // MP4 as made (1080x1920 H.264): Reels and TikTok take it as is.
                    $rel = $base.'.mp4';
                    @mkdir(dirname(public_path('media/'.$rel)), 0755, true);
                    copy($dir.'/'.$m['file'], public_path('media/'.$rel));
                    $media[] = ['path' => $rel, 'kind' => 'video', 'size' => $m['size'], 'w' => $m['w'], 'h' => $m['h']];

                    continue;
                }
                $rel = $base.'.jpg';
                $this->saveJpeg($dir.'/'.$m['file'], public_path('media/'.$rel));
                $media[] = ['path' => $rel, 'kind' => 'image', 'size' => $m['size'], 'w' => $m['w'], 'h' => $m['h']];
            }
            $images = collect($media)->where('kind', 'image');

            $fields = [
                'campaign_id' => $campaign->id, 'type' => 'social', 'product' => $p['product'], 'lang' => $p['lang'] ?? 'sw',
                'title' => $p['title'], 'summary' => Str::limit((string) ($p['summary'] ?? ''), 295), 'caption' => $p['caption'],
                // The cover is always a picture (link previews can't show a video).
                'cover' => $images->firstWhere('size', 'feed')['path'] ?? $images->first()['path'] ?? null,
                'media' => $media, 'cta' => $p['cta'] ?? 'whatsapp', 'cta_url' => ($p['cta'] ?? '') === 'url' ? ($p['cta_url'] ?? null) : null,
                'status' => 'scheduled', 'publish_at' => $at->utc(),
            ];
            if ($post) {
                $post->update($fields);
                $updated++;
            } else {
                $post = Post::create($fields + ['code' => $p['code'], 'slug' => strtolower($p['code']).'-'.Str::slug($p['title'])]);
                $made++;
            }
            foreach (PostTarget::PLATFORMS as $platform) {
                $post->targets()->firstOrCreate(['platform' => $platform]);
            }
        }

        if (! $dry) {
            AuditLog::record('campaign.imported', $name, ['new' => $made, 'updated' => $updated, 'skipped' => $skipped, 'time' => $time]);
        }
        $this->info(($dry ? 'Checked' : 'Done').": $made new, $updated updated, $skipped already published.");

        return self::SUCCESS;
    }

    private function saveJpeg(string $from, string $to): void
    {
        @mkdir(dirname($to), 0755, true);
        $img = str_ends_with(strtolower($from), '.png') ? imagecreatefrompng($from) : imagecreatefromjpeg($from);
        if (! $img) {
            throw new \RuntimeException("Cannot read $from");
        }
        // PNG may have transparency: lay it on white.
        $out = imagecreatetruecolor(imagesx($img), imagesy($img));
        imagefill($out, 0, 0, imagecolorallocate($out, 255, 255, 255));
        imagecopy($out, $img, 0, 0, 0, 0, imagesx($img), imagesy($img));
        imageinterlace($out, true);
        imagejpeg($out, $to, 88);
        imagedestroy($img);
        imagedestroy($out);
    }
}

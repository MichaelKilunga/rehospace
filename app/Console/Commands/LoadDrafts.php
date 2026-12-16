<?php

namespace App\Console\Commands;

use App\Http\Controllers\Admin\ArticlesController;
use App\Models\AcademyCourse;
use App\Models\AcademyTrack;
use App\Models\Kit;
use App\Models\LearnCourse;
use App\Models\Post;
use App\Models\Programme;
use App\Models\StoreProduct;
use App\Models\Video;
use App\Services\PrivateFiles;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Loads ready-written content from a folder (index.json plus text and PDF files): free courses, store products,
 * kits, programmes, academy lessons and videos to record. Paid things always arrive as drafts with no price.
 * What is already in the database is never touched, so it is safe to run twice. Paid content must not be in
 * this repository (it is public): keep the folder somewhere private.
 */
class LoadDrafts extends Command
{
    protected $signature = 'hub:load-drafts {folder}';

    protected $description = 'Load courses, products, kits, programmes and video scripts from a folder; existing ones are left alone';

    private string $dir;

    public function handle(PrivateFiles $files): int
    {
        $this->dir = rtrim((string) $this->argument('folder'), '/\\');
        $index = is_file("$this->dir/index.json") ? json_decode(file_get_contents("$this->dir/index.json"), true) : null;
        if (! is_array($index)) {
            $this->error('No valid index.json in that folder.');

            return self::FAILURE;
        }

        foreach ($index['courses'] ?? [] as $c) {
            $course = LearnCourse::firstOrCreate(['slug' => $c['slug']], collect($c)->except(['slug', 'lessons'])->all());
            $this->say('course', $c['slug'], $course->wasRecentlyCreated);
            if ($course->wasRecentlyCreated) {
                foreach ($c['lessons'] as $i => $l) {
                    $course->lessons()->create(['slug' => $l['slug'], 'title' => $l['title'], 'summary' => $l['summary'] ?? null, 'minutes' => $l['minutes'] ?? null,
                        'body' => $this->text($l['file']), 'sort' => $i + 1, 'published_at' => ($c['status'] ?? 'draft') === 'published' ? now() : null]);
                }
            }
        }

        foreach ($index['products'] ?? [] as $p) {
            if (StoreProduct::where('slug', $p['slug'])->exists()) {
                $this->say('product', $p['slug'], false);

                continue;
            }
            $row = collect($p)->except(['file', 'sample', 'cover', 'body_sw', 'body_en'])->all()
                + ['body_sw' => $this->text($p['body_sw'] ?? null), 'body_en' => $this->text($p['body_en'] ?? null)];
            foreach (['file' => 'file_key', 'sample' => 'sample_key'] as $k => $column) {
                if (! empty($p[$k])) {
                    $path = $this->path($p[$k]);
                    $ext = pathinfo($path, PATHINFO_EXTENSION);
                    $row[$column] = $files->put('store/'.$p['slug'].'/'.Str::lower(Str::random(16)).'.'.$ext, $path, StoreProduct::MIME[$ext] ?? 'application/octet-stream');
                    if ($k === 'file') {
                        $row += ['file_name' => basename($path), 'file_size' => filesize($path)];
                    }
                }
            }
            if (! empty($p['cover'])) {
                $name = $p['slug'].'-'.Str::lower(Str::random(6)).'.'.pathinfo($p['cover'], PATHINFO_EXTENSION);
                if (! is_dir(public_path('media/store'))) {
                    mkdir(public_path('media/store'), 0750, true);
                }
                copy($this->path($p['cover']), public_path('media/store/'.$name));
                $row['cover'] = 'store/'.$name;
            }
            StoreProduct::create(['price_tzs' => 0, 'active' => false] + $row);   // the owner sets the price and puts it on sale
            $this->say('product', $p['slug'], true);
        }

        foreach ($index['kits'] ?? [] as $k) {
            $this->say('kit', $k['title_en'], Kit::firstOrCreate(['title_en' => $k['title_en']], ['price_tzs' => 0, 'active' => false] + $k)->wasRecentlyCreated);
        }
        foreach ($index['programmes'] ?? [] as $p) {
            $p['body_sw'] = $this->text($p['body_sw'] ?? null);
            $p['body_en'] = $this->text($p['body_en'] ?? null);
            $this->say('programme', $p['slug'], Programme::firstOrCreate(['slug' => $p['slug']], ['status' => 'draft', 'fee_tzs' => 0] + $p)->wasRecentlyCreated);
        }
        foreach ($index['academy'] ?? [] as $c) {
            $track = AcademyTrack::where('key', $c['track'])->first();
            $made = $track && ! AcademyCourse::where('academy_track_id', $track->id)->where('title_en', $c['title_en'])->exists();
            if ($made) {
                $course = $track->courses()->create(collect($c)->except(['track', 'lessons'])->all() + ['published' => false]);
                foreach ($c['lessons'] as $i => $l) {
                    $course->lessons()->create(collect($l)->except(['body_sw', 'body_en'])->all() + ['published' => false, 'sort' => $i + 1,
                        'body_sw' => $this->text($l['body_sw'] ?? null), 'body_en' => $this->text($l['body_en'] ?? null)]);
                }
            }
            $this->say('academy course', $c['title_en'], $made);
        }
        foreach ($index['articles'] ?? [] as $a) {
            $made = ! Post::where('slug', $a['slug'])->exists();
            if ($made) {
                $cover = null;
                if (! empty($a['cover'])) {
                    $cover = 'blog/'.$a['slug'].'.'.pathinfo($a['cover'], PATHINFO_EXTENSION);
                    is_dir(public_path('media/blog')) || mkdir(public_path('media/blog'), 0750, true);
                    copy($this->path($a['cover']), public_path('media/'.$cover));
                }
                Post::create(collect($a)->except(['file', 'cover'])->all() + ['type' => 'article', 'code' => ArticlesController::nextCode(), 'body' => $this->text($a['file']),
                    'cover' => $cover, 'cta' => 'whatsapp', 'status' => 'published', 'publish_at' => now()]);
            }
            $this->say('article', $a['slug'], $made);
        }
        foreach ($index['videos'] ?? [] as $i => $v) {
            $v['script'] = $this->text($v['script']);
            $this->say('video', $v['code'], Video::firstOrCreate(['code' => $v['code']], $v + ['sort' => $i + 1])->wasRecentlyCreated);
        }

        return self::SUCCESS;
    }

    private function say(string $what, string $name, bool $new): void
    {
        $this->line(($new ? 'new      ' : 'was there')."  $what  $name");
    }

    private function path(string $file): string
    {
        $path = $this->dir.'/'.$file;
        if (str_contains($file, '..') || ! is_file($path)) {
            throw new \RuntimeException("Missing file: $file");
        }

        return $path;
    }

    /** "x.md" is read from the folder; anything else is the text itself. */
    private function text(?string $v): ?string
    {
        return $v !== null && preg_match('/^[\w\/ .-]+\.(md|txt)$/', $v) ? trim(str_replace("\r\n", "\n", file_get_contents($this->path($v)))) : $v;
    }
}

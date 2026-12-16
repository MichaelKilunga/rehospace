<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Video;
use App\Services\Poster;
use App\Support\YouTube;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VideosTest extends TestCase
{
    use RefreshDatabase;

    private const ID = 'dQw4w9WgXcQ';

    private function owner(): static
    {
        return $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function makePost(string $code, array $over = []): Post
    {
        return Post::create($over + ['type' => 'social', 'code' => $code, 'slug' => strtolower($code), 'product' => 'rehopos', 'lang' => 'sw', 'title' => "Kichwa $code",
            'caption' => 'Maelezo', 'cta' => 'whatsapp', 'status' => 'published', 'publish_at' => now()->subHour(), 'cover' => 'k/x.jpg',
            'media' => [['path' => 'k/x.jpg', 'kind' => 'image', 'size' => 'feed']]]);
    }

    public function test_every_kind_of_youtube_link_is_read(): void
    {
        foreach (['https://www.youtube.com/watch?v='.self::ID, 'https://youtu.be/'.self::ID, 'youtu.be/'.self::ID.'?si=abc', 'https://m.youtube.com/watch?app=desktop&v='.self::ID.'&t=10',
            'https://youtube.com/shorts/'.self::ID.'?feature=share', 'https://www.youtube.com/live/'.self::ID, 'https://www.youtube-nocookie.com/embed/'.self::ID] as $u) {
            $this->assertSame(self::ID, YouTube::id($u), $u);
        }
        foreach (['', null, 'https://www.youtube.com/@rehospace', 'https://evil.test/watch?v='.self::ID, 'https://youtube.com.evil.test/watch?v='.self::ID, 'https://youtu.be/short', 'javascript:alert(1)'] as $u) {
            $this->assertNull(YouTube::id($u), (string) $u);
        }
        $this->assertSame('https://player.vimeo.com/video/12345', YouTube::embedAny('https://vimeo.com/12345'));
    }

    public function test_the_page_shows_videos_from_the_list_and_from_posts_once_each(): void
    {
        $this->get('/videos')->assertNotFound();
        Setting::put('switch.videos', '1');
        Setting::put('switch.blog', '1');
        $this->get('/sw/videos')->assertOk()->assertSee('Video zinakuja');

        Video::create(['code' => 'V1', 'title' => 'Uza bila intaneti', 'product' => 'rehopos', 'youtube_url' => YouTube::watch(self::ID), 'published_at' => now()]);
        Video::create(['code' => 'V2', 'title' => 'Bado haijarekodiwa', 'product' => 'daycare']);
        $this->makePost('RP01', ['youtube_url' => 'https://youtu.be/'.self::ID]);
        $this->makePost('PO01', ['youtube_url' => 'https://youtu.be/aaaaaaaaaaa', 'product' => 'pillpointone']);
        $this->makePost('PO02', ['youtube_url' => 'https://youtu.be/bbbbbbbbbbb', 'product' => 'pillpointone', 'status' => 'scheduled', 'publish_at' => now()->addDay()]);

        $html = $this->get('/sw/videos')->assertOk()->assertDontSee('Bado haijarekodiwa')->getContent();
        $this->assertSame(2, substr_count($html, 'data-yt="'));
        $this->assertStringNotContainsString('<iframe', $html);
        $this->assertStringContainsString('"@type":"VideoObject"', $html);
        $this->assertSame(1, substr_count($this->get('/videos?product=pillpointone')->getContent(), 'data-yt="'));
        $this->assertStringContainsString('<loc>https://rehospace.com/videos</loc>', $this->get('/sitemap.xml')->getContent());
    }

    public function test_share_page_plays_the_youtube_video_on_tap(): void
    {
        Setting::put('switch.blog', '1');
        $this->makePost('RP01', ['youtube_url' => 'https://youtu.be/'.self::ID]);
        $this->get('/p/RP01')->assertOk()->assertSee('data-yt="'.self::ID.'"', false)->assertDontSee('<video', false);
    }

    public function test_recording_list_takes_a_link_and_refuses_other_links(): void
    {
        $v = Video::create(['code' => 'V1', 'title' => 'Uza bila intaneti', 'product' => 'rehopos', 'script' => 'Onyesha mauzo.']);
        $this->owner()->get('/admin/videos')->assertOk()->assertSee('Onyesha mauzo.');
        $this->owner()->post('/admin/videos/'.$v->id, ['title' => $v->title, 'product' => 'rehopos', 'youtube_url' => 'https://vimeo.com/1'])->assertSessionHasErrors('youtube_url');
        $this->assertNull($v->fresh()->published_at);
        $this->owner()->post('/admin/videos/'.$v->id, ['title' => $v->title, 'product' => 'rehopos', 'script' => 'Onyesha mauzo.', 'youtube_url' => 'https://youtu.be/'.self::ID.'?si=x'])->assertRedirect('/admin/videos');
        $this->assertSame(YouTube::watch(self::ID), $v->fresh()->youtube_url);
        $this->assertNotNull($v->fresh()->published_at);
        $this->owner()->post('/admin/videos', ['title' => 'Mpya', 'product' => 'daycare'])->assertRedirect();
        $this->assertSame('V2', Video::latest('id')->first()->code);
        $this->owner()->post('/admin/videos/'.$v->id.'/delete')->assertRedirect();
        $this->assertSame(1, Video::count());
    }

    public function test_admin_post_page_saves_the_link_even_after_publishing(): void
    {
        $p = $this->makePost('RP01');
        $this->owner()->post('/admin/posts/'.$p->id.'/youtube', ['youtube_url' => 'https://youtu.be/'.self::ID])->assertRedirect();
        $this->assertSame('https://youtu.be/'.self::ID, $p->fresh()->youtube_url);
        $this->owner()->get('/admin/posts/'.$p->id)->assertOk()->assertSee(YouTube::picture(self::ID));
        $this->owner()->post('/admin/posts/'.$p->id.'/youtube', ['youtube_url' => 'https://rehospace.com'])->assertSessionHasErrors('youtube_url');
    }

    public function test_facebook_gets_the_link_and_instagram_the_picture(): void
    {
        config(['hub.meta.app_id' => '1', 'hub.meta.app_secret' => 's']);
        foreach (['facebook' => '111', 'instagram' => '999'] as $k => $id) {
            PlatformAccount::create(['platform' => $k, 'name' => 'R', 'remote_id' => $id, 'token' => 't', 'enabled' => true]);
        }
        Http::fake([
            'graph.facebook.com/*/111/feed' => Http::response(['id' => '111_1']),
            'graph.facebook.com/*/999/media' => Http::response(['id' => 'c1']),
            'graph.facebook.com/*/c1*' => Http::response(['status_code' => 'FINISHED']),
            'graph.facebook.com/*/999/media_publish' => Http::response(['id' => 'm1']),
            'graph.facebook.com/*' => Http::response(['permalink_url' => 'https://www.facebook.com/1', 'permalink' => 'https://www.instagram.com/p/1']),
        ]);
        $p = $this->makePost('RP01', ['youtube_url' => 'https://youtu.be/'.self::ID]);
        foreach (['facebook', 'instagram'] as $k) {
            app(Poster::class)->run($p->targets()->create(['platform' => $k])->fresh());
        }
        $this->assertSame(['posted', 'posted'], $p->targets()->pluck('status')->all());
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/111/feed') && $r['link'] === YouTube::watch(self::ID));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/999/media') && str_contains($r['image_url'], 'k/x.jpg'));

        // A post with its own video file keeps sending the file.
        $file = $this->makePost('RP02', ['youtube_url' => 'https://youtu.be/'.self::ID, 'media' => [['path' => 'k/v.mp4', 'kind' => 'video', 'size' => 'story']]]);
        $this->assertNull($file->youtubeToPost());
    }
}

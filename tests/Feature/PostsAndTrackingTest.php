<?php

namespace Tests\Feature;

use App\Models\Click;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PostsAndTrackingTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(array $over = []): Post
    {
        return Post::create(array_merge([
            'type' => 'social', 'code' => 'RP01', 'slug' => 'rp01-mteja-hasubiri', 'product' => 'rehopos', 'lang' => 'sw',
            'title' => 'Mteja hasubiri mtandao urudi', 'caption' => "RehoPOS inauza bila internet.\nPakua bure.",
            'cover' => 'kampeni/rp01-feed.jpg', 'cta' => 'whatsapp', 'status' => 'published', 'publish_at' => now()->subHour(),
        ], $over));
    }

    public function test_blog_is_off_until_the_owner_switches_it_on(): void
    {
        $this->makePost();
        $this->get('/p/RP01')->assertNotFound();
        $this->get('/blog')->assertNotFound();

        Setting::put('switch.blog', '1');
        $this->get('/p/RP01')->assertOk();
    }

    public function test_share_page_has_its_own_preview_image_and_share_buttons(): void
    {
        Setting::put('switch.blog', '1');
        $this->makePost();

        $html = $this->get('/p/rp01')->assertOk()->getContent();

        $this->assertStringContainsString('<meta property="og:image" content="https://rehospace.com/media/kampeni/rp01-feed.jpg">', $html);
        $this->assertStringContainsString('<meta property="og:type" content="article">', $html);
        $this->assertStringContainsString('<title>Mteja hasubiri mtandao urudi | RehoSpace</title>', $html);
        $this->assertStringContainsString('https://wa.me/?text=', $html);
        $this->assertStringContainsString('https://www.facebook.com/sharer/sharer.php?u='.rawurlencode('https://rehospace.com/p/RP01?p=facebook'), $html);
        $this->assertStringContainsString('href="https://rehospace.com/go/RP01?p=web"', $html);
        $this->assertStringNotContainsString('{{', $html);
    }

    public function test_drafts_and_future_posts_stay_hidden(): void
    {
        Setting::put('switch.blog', '1');
        $this->makePost(['status' => 'draft']);
        $this->makePost(['code' => 'RP02', 'slug' => 'rp02', 'status' => 'scheduled', 'publish_at' => now()->addDay()]);

        $this->get('/p/RP01')->assertNotFound();
        $this->get('/p/RP02')->assertNotFound();
    }

    public function test_blog_lists_live_articles_only(): void
    {
        Setting::put('switch.blog', '1');
        $this->makePost(['type' => 'article', 'code' => 'B1', 'slug' => 'mfumo-bila-internet', 'title' => 'Mfumo usiohitaji internet', 'body' => "## Kwa nini\n\nMaelezo.", 'lang' => 'sw']);
        $this->makePost(['type' => 'article', 'code' => 'B2', 'slug' => 'rasimu', 'title' => 'Rasimu ya siri', 'status' => 'draft']);

        $this->get('/sw/blog')->assertOk()->assertSee('Mfumo usiohitaji internet')->assertDontSee('Rasimu ya siri');
        $this->get('/sw/blog/mfumo-bila-internet')->assertOk()->assertSee('<h2>Kwa nini</h2>', false);
    }

    public function test_go_counts_the_click_and_opens_whatsapp_with_the_code(): void
    {
        Setting::put('switch.tracking', '1');
        $this->makePost();

        $res = $this->get('/go/RP01?p=facebook');

        $res->assertRedirect();
        $this->assertStringStartsWith('https://wa.me/255745814072?text=', $res->headers->get('Location'));
        $this->assertStringContainsString(rawurlencode('RP01'), $res->headers->get('Location'));
        $this->assertSame(1, Click::where('code', 'RP01')->where('platform', 'facebook')->count());
    }

    public function test_link_preview_bots_are_not_counted(): void
    {
        Setting::put('switch.tracking', '1');
        $this->makePost();

        $this->withHeader('User-Agent', 'facebookexternalhit/1.1')->get('/go/RP01')->assertRedirect();
        $this->assertSame(0, Click::count());
    }

    public function test_download_post_leads_to_the_download_page_with_its_ref(): void
    {
        $this->makePost(['cta' => 'download_rehopos']);

        $loc = $this->get('/go/RP01?p=tiktok')->headers->get('Location');

        $this->assertSame('http://localhost/sw/download/rehopos?ref=RP01&p=tiktok', $loc);
    }
}

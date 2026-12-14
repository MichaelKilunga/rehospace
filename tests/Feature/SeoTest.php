<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Setting;
use App\Support\IndexNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SeoTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(string $code, string $type = 'social', $at = null, string $status = 'scheduled', string $product = 'rehopos'): Post
    {
        return Post::create(['type' => $type, 'code' => $code, 'slug' => strtolower($code), 'product' => $product, 'lang' => 'sw',
            'title' => "Kichwa $code", 'caption' => "Maelezo ya $code", 'cta' => 'whatsapp', 'status' => $status,
            'publish_at' => $at ?? now()->subDay(), 'cover' => 'kampeni/'.strtolower($code).'.jpg']);
    }

    public function test_sitemap_lists_pages_with_language_twins_and_live_posts_only(): void
    {
        Setting::put('switch.blog', true);
        $this->makePost('AP01');
        $this->makePost('AP02', 'social', now()->addDay());
        $this->makePost('AR01', 'article');

        $xml = $this->get('/sitemap.xml')->assertOk()->assertHeader('Content-Type', 'application/xml; charset=utf-8')->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<loc>https://rehospace.com/products</loc><xhtml:link rel="alternate" hreflang="en" href="https://rehospace.com/products"/><xhtml:link rel="alternate" hreflang="sw" href="https://rehospace.com/sw/products"/>', $xml);
        $this->assertStringContainsString('<loc>https://rehospace.com/p/AP01</loc>', $xml);
        $this->assertStringContainsString('<loc>https://rehospace.com/sw/blog/ar01</loc>', $xml);
        $this->assertStringContainsString('<loc>https://rehospace.com/blog</loc>', $xml);
        $this->assertStringNotContainsString('AP02', $xml);
    }

    public function test_sitemap_leaves_out_the_blog_while_it_is_off(): void
    {
        $this->makePost('AP01');
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringNotContainsString('/p/AP01', $xml);
        $this->assertStringNotContainsString('/blog<', $xml);
    }

    public function test_rss_feed_has_the_newest_live_items(): void
    {
        Setting::put('switch.blog', true);
        $this->makePost('AP01');
        $this->makePost('AP02', 'social', now()->addDay());
        $xml = $this->get('/feed.xml')->assertOk()->getContent();
        $this->assertNotFalse(simplexml_load_string($xml));
        $this->assertStringContainsString('<link>https://rehospace.com/p/AP01</link>', $xml);
        $this->assertStringContainsString('media:content url="https://rehospace.com/media/kampeni/ap01.jpg"', $xml);
        $this->assertStringNotContainsString('AP02', $xml);
        $this->get('/')->assertSee('href="https://rehospace.com/feed.xml"', false);
    }

    public function test_post_page_links_out_follows_and_relates(): void
    {
        Setting::put('switch.blog', true);
        $post = $this->makePost('AP01');
        $post->targets()->create(['platform' => 'facebook', 'status' => 'posted', 'permalink' => 'https://www.facebook.com/111/posts/555']);
        $post->targets()->create(['platform' => 'linkedin', 'status' => 'posted', 'permalink' => 'https://www.linkedin.com/feed/update/urn:li:share:7/']);
        $post->targets()->create(['platform' => 'instagram', 'status' => 'failed']);
        $this->makePost('AP02', 'social', now()->subDays(2));              // same product: related
        $this->makePost('AP03', 'social', now()->subDays(2), 'scheduled', 'daycare'); // other product

        $html = $this->get('/p/AP01')->assertOk()->getContent();
        $this->assertStringContainsString('href="https://www.facebook.com/111/posts/555"', $html);
        $this->assertStringContainsString('href="https://www.linkedin.com/feed/update/urn:li:share:7/"', $html);
        $this->assertStringContainsString('Fuatilia RehoSpace', $html);
        $this->assertStringContainsString('href="https://www.pinterest.com/rehospace/"', $html);
        $this->assertStringContainsString('href="/p/AP02"', $html);
        $this->assertStringNotContainsString('href="/p/AP03"', $html);
        $this->assertStringContainsString('"@type":"BlogPosting"', $html);
        $this->assertStringContainsString('"sameAs":["https://www.facebook.com/111/posts/555"', $html);
        $this->assertStringContainsString('"@type":"BreadcrumbList"', $html);
        $this->assertStringContainsString('href="/sw/blog?type=posts"', $html);
    }

    public function test_blog_tabs_have_their_own_canonical_and_structured_data(): void
    {
        Setting::put('switch.blog', true);
        $this->makePost('AP01');
        $this->get('/blog?type=posts')->assertOk()
            ->assertSee('<link rel="canonical" href="https://rehospace.com/blog?type=posts">', false)
            ->assertSee('"@type":"Blog"', false)->assertSee('Follow RehoSpace');
    }

    public function test_indexnow_key_file_and_submission_when_posts_go_live(): void
    {
        Http::fake(['api.indexnow.org/*' => Http::response('', 200), '*' => Http::response('ok')]);
        Setting::put('switch.blog', true);
        Setting::put('switch.poster', true);
        $key = IndexNow::key();
        $this->get("/$key.txt")->assertOk()->assertSeeText($key);
        $this->get('/'.str_repeat('a', 32).'.txt')->assertNotFound();

        $this->makePost('AP09', 'social', now()->subMinute());
        $this->artisan('hub:post-due');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'indexnow'));   // switch off

        Setting::put('switch.indexnow', true);
        $this->makePost('AP10', 'social', now()->subMinute());
        $this->artisan('hub:post-due');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.indexnow.org') && $r['urlList'] === ['https://rehospace.com/p/AP10'] && $r['key'] === $key);
    }
}

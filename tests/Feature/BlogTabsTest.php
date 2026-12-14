<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class BlogTabsTest extends TestCase
{
    use RefreshDatabase;

    private function makePost(string $code, string $type, $at, string $status = 'scheduled'): Post
    {
        return Post::create(['type' => $type, 'code' => $code, 'slug' => strtolower($code), 'product' => 'rehopos', 'lang' => 'sw',
            'title' => "Kichwa $code", 'caption' => "Maelezo ya $code", 'cta' => 'whatsapp', 'status' => $status, 'publish_at' => $at]);
    }

    public function test_posts_tab_lists_social_posts_that_already_went_out(): void
    {
        Setting::put('switch.blog', true);
        $this->makePost('AP01', 'social', now()->subDay());
        $this->makePost('AP02', 'social', now()->addDay());          // not out yet
        $this->makePost('AP03', 'social', now()->subDay(), 'draft'); // paused
        $this->makePost('AR01', 'article', now()->subDays(2));

        // Articles is the default while articles exist.
        $this->get('/blog')->assertOk()->assertSee('Kichwa AR01')->assertDontSee('Kichwa AP01');

        $this->get('/sw/blog?type=posts')->assertOk()
            ->assertSee('Machapisho')->assertSee('Kichwa AP01')->assertSee('href="/p/AP01"', false)->assertSee('Maelezo ya AP01')
            ->assertDontSee('Kichwa AP02')->assertDontSee('Kichwa AP03')->assertDontSee('Kichwa AR01');
    }

    public function test_posts_tab_is_the_default_when_there_are_no_articles(): void
    {
        Setting::put('switch.blog', true);
        $this->makePost('AP01', 'social', now()->subHour());
        $this->get('/blog')->assertOk()->assertSee('Kichwa AP01');
    }
}

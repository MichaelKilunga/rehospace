<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PosterTest extends TestCase
{
    use RefreshDatabase;

    private string $igStatus = 'FINISHED';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072', 'hub.meta.app_id' => '123', 'hub.meta.app_secret' => 'sec']);
        Setting::put('switch.poster', '1');
    }

    private function fakeMeta(int $fbStatus = 200): void
    {
        Http::fake([
            'pushsms.rehospace.com/*' => Http::response(['status' => 'success']),
            'graph.facebook.com/*/oauth/access_token*' => Http::response(['access_token' => 'user-token', 'expires_in' => 5184000]),
            'graph.facebook.com/*/me/accounts*' => Http::response(['data' => [
                ['id' => '111', 'name' => 'RehoSpace', 'access_token' => 'page-token', 'instagram_business_account' => ['id' => '999', 'username' => 'rehospace']],
            ]]),
            'graph.facebook.com/*/me?*' => Http::response(['id' => 'u1', 'name' => 'Owner']),
            'graph.facebook.com/*/111/photos' => Http::response($fbStatus === 200 ? ['id' => 'ph1', 'post_id' => '111_555'] : ['error' => ['message' => 'Temporary error', 'code' => 2]], $fbStatus),
            'graph.facebook.com/*/111/videos' => Http::response(['id' => 'vid1']),
            'graph.facebook.com/*/111_555*' => Http::response(['permalink_url' => 'https://www.facebook.com/111/posts/555']),
            'graph.facebook.com/*/999/media_publish' => Http::response(['id' => 'igm1']),
            'graph.facebook.com/*/999/media' => Http::response(['id' => 'cont1']),
            'graph.facebook.com/*/cont1*' => fn () => Http::response(['status_code' => $this->igStatus]),
            'graph.facebook.com/*/igm1*' => Http::response(['permalink' => 'https://www.instagram.com/p/abc/']),
            'rehospace.com/*' => Http::response('ok'),
            'localhost/*' => Http::response('ok'),
        ]);
    }

    private function signIn(): void
    {
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function connectMeta(): void
    {
        PlatformAccount::create(['platform' => 'facebook', 'name' => 'RehoSpace', 'remote_id' => '111', 'token' => 'page-token', 'enabled' => true]);
        PlatformAccount::create(['platform' => 'instagram', 'name' => '@rehospace', 'remote_id' => '999', 'token' => 'page-token', 'enabled' => true]);
    }

    private function duePost(array $over = [], array $platforms = ['facebook', 'instagram', 'tiktok', 'whatsapp']): Post
    {
        $post = Post::create($over + [
            'type' => 'social', 'code' => 'RP01', 'slug' => 'rp01', 'product' => 'rehopos', 'lang' => 'sw', 'title' => 'Mauzo bila intaneti',
            'caption' => 'Duka lako halisimami hata bila intaneti.', 'cta' => 'whatsapp', 'status' => 'scheduled', 'publish_at' => now()->subMinute(),
            'media' => [['path' => 'kampeni/rp01-feed.jpg', 'kind' => 'image', 'size' => 'feed'], ['path' => 'kampeni/rp01-story.jpg', 'kind' => 'image', 'size' => 'story']],
        ]);
        foreach ($platforms as $p) {
            $post->targets()->create(['platform' => $p]);
        }

        return $post;
    }

    public function test_connect_facebook_saves_the_page_and_its_instagram(): void
    {
        $this->fakeMeta();
        $this->signIn();
        $loc = $this->get('/admin/connect/meta')->headers->get('Location');
        $this->assertStringStartsWith('https://www.facebook.com/v23.0/dialog/oauth?client_id=123', $loc);
        $this->assertStringContainsString('instagram_content_publish', urldecode($loc));
        parse_str(parse_url($loc, PHP_URL_QUERY), $q);

        $this->get('/admin/connect/meta/callback?code=c&state='.$q['state'])->assertRedirect('/admin');

        $fb = PlatformAccount::for('facebook');
        $this->assertSame(['111', 'RehoSpace', 'page-token'], [$fb->remote_id, $fb->name, $fb->token]);
        $this->assertSame('999', PlatformAccount::for('instagram')->remote_id);
        $this->assertStringNotContainsString('page-token', $fb->getRawOriginal('token'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'fb_exchange_token'));
    }

    public function test_due_post_goes_to_facebook_and_instagram_and_the_rest_to_the_hand_list(): void
    {
        $this->fakeMeta();
        $this->connectMeta();
        $post = $this->duePost();

        $this->artisan('hub:post-due')->assertSuccessful();

        $t = $post->targets()->get()->keyBy('platform');
        $this->assertSame(['posted', 'https://www.facebook.com/111/posts/555'], [$t['facebook']->status, $t['facebook']->permalink]);
        $this->assertSame(['posted', 'https://www.instagram.com/p/abc/'], [$t['instagram']->status, $t['instagram']->permalink]);
        $this->assertSame('manual', $t['tiktok']->status);
        $this->assertSame('manual', $t['whatsapp']->status);
        $this->assertSame('published', $post->fresh()->status);

        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/111/photos') && $r['url'] === 'https://rehospace.com/media/kampeni/rp01-feed.jpg'
            && str_contains($r['caption'], 'https://rehospace.com/go/RP01?p=facebook'));
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/999/media') && str_contains($r['caption'], 'rehospace.com/p/RP01'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'pushsms') && str_contains($r['message'], 'Tiktok, Whatsapp') && str_contains($r['message'], '/admin/today'));

        // Running again posts nothing twice and sends no second SMS.
        $this->artisan('hub:post-due');
        Http::assertSentCount(collect(Http::recorded())->count());
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_ends_with($p[0]->url(), '/111/photos'))->count());
    }

    public function test_instagram_video_waits_for_processing_then_publishes(): void
    {
        $this->fakeMeta();
        $this->connectMeta();
        $this->igStatus = 'IN_PROGRESS';
        $post = $this->duePost(['media' => [['path' => 'kampeni/rp01.mp4', 'kind' => 'video', 'size' => 'story']]], ['instagram']);

        $this->artisan('hub:post-due');
        $t = $post->targets()->first();
        $this->assertSame(['posting', 'cont1'], [$t->status, $t->remote_id]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/999/media') && $r['media_type'] === 'REELS');

        $this->igStatus = 'FINISHED';
        $this->travel(2)->minutes();
        $this->artisan('hub:post-due');
        $this->assertSame('posted', $t->fresh()->status);
    }

    public function test_failures_retry_then_text_the_owner(): void
    {
        $this->fakeMeta(500);
        $this->connectMeta();
        $post = $this->duePost([], ['facebook']);

        foreach ([5, 15, 60] as $wait) {
            $this->artisan('hub:post-due');
            $this->assertSame('pending', $post->targets()->first()->status);
            $this->travel($wait + 1)->minutes();
        }
        $this->artisan('hub:post-due');

        $t = $post->targets()->first();
        $this->assertSame('failed', $t->status);
        $this->assertStringContainsString('Temporary error', $t->error);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'pushsms') && str_contains($r['message'], 'failed on facebook'));
    }

    public function test_download_post_is_held_while_downloads_are_off(): void
    {
        $this->fakeMeta();
        $this->connectMeta();
        $post = $this->duePost(['cta' => 'download_rehopos'], ['facebook']);

        $this->artisan('hub:post-due');

        $t = $post->targets()->first();
        $this->assertSame(['held', 'downloads are switched off'], [$t->status, $t->error]);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), '/photos'));

        Setting::put('switch.downloads', '1');
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->post('/admin/targets/'.$t->id.'/retry')->assertRedirect();
        $this->artisan('hub:post-due');
        $this->assertSame('posted', $t->fresh()->status);
    }

    public function test_nothing_moves_while_the_poster_switch_is_off(): void
    {
        $this->fakeMeta();
        $this->connectMeta();
        Setting::put('switch.poster', '0');
        $post = $this->duePost();

        $this->artisan('hub:post-due');

        $this->assertSame('scheduled', $post->fresh()->status);
        Http::assertNothingSent();
    }

    public function test_today_page_gives_media_and_caption_for_hand_posting(): void
    {
        $this->fakeMeta();
        $post = $this->duePost([], ['tiktok', 'whatsapp']);
        $this->artisan('hub:post-due');

        $html = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/today')->assertOk()->getContent();
        $this->assertStringContainsString('https://rehospace.com/media/kampeni/rp01-story.jpg', $html);
        $this->assertStringContainsString('Duka lako halisimami hata bila intaneti.', $html);
        $this->assertStringContainsString('I posted it', $html);

        $tiktok = PostTarget::where('platform', 'tiktok')->first();
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->post('/admin/targets/'.$tiktok->id.'/done')->assertRedirect();
        $this->assertSame('posted', $tiktok->fresh()->status);
    }
}

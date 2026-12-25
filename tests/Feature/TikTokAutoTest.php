<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Setting;
use App\Services\Poster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TikTokAutoTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.tiktok.mode' => 'production', 'hub.tiktok.production' => ['key' => 'k', 'secret' => 's'], 'hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072']);
        $this->dir = public_path('media/tt-auto');
        @mkdir($this->dir, 0777, true);
        file_put_contents($this->dir.'/v.mp4', str_repeat('v', 1000));
        Http::fake([
            'pushsms.rehospace.com/*' => Http::response(['status' => 'success']),
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => [
                'creator_username' => 'rehospace', 'privacy_level_options' => ['PUBLIC_TO_EVERYONE', 'FOLLOWER_OF_CREATOR', 'SELF_ONLY'],
                'comment_disabled' => false, 'duet_disabled' => false, 'stitch_disabled' => true, 'max_video_post_duration_sec' => 600,
            ], 'error' => ['code' => 'ok']]),
            'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response(['data' => ['publish_id' => 'v_pub_9', 'upload_url' => 'https://open-upload.tiktokapis.com/u'], 'error' => ['code' => 'ok']]),
            'open-upload.tiktokapis.com/*' => Http::response('', 201),
            'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE', 'publicaly_available_post_id' => [7451234567890]], 'error' => ['code' => 'ok']]),
        ]);
        PlatformAccount::create(['platform' => 'tiktok', 'name' => 'RehoSpace', 'remote_id' => 'oid', 'token' => 'at', 'refresh_token' => 'rt',
            'token_expires_at' => now()->addHour(), 'enabled' => true, 'extra' => ['mode' => 'production']]);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir.'/v.mp4');
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function target(array $media): PostTarget
    {
        $p = Post::create(['type' => 'social', 'code' => 'TA01', 'slug' => 'ta01', 'product' => 'rehopos', 'lang' => 'sw', 'title' => 'TA01',
            'caption' => 'Mauzo bila intaneti', 'cta' => 'none', 'status' => 'published', 'publish_at' => now()->subMinute(), 'media' => $media]);

        return $p->targets()->create(['platform' => 'tiktok', 'status' => 'pending']);
    }

    private function saveChoices(bool $on = true): void
    {
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])
            ->post('/admin/tiktok/auto', ['privacy_level' => 'PUBLIC_TO_EVERYONE', 'allow_comment' => '1', 'allow_duet' => '1', 'allow_stitch' => '1',
                'disclose' => '1', 'your_brand' => '1', 'on' => $on ? '1' : null])
            ->assertRedirect('/admin/tiktok/auto');
    }

    public function test_nothing_posts_by_itself_until_the_choices_are_saved(): void
    {
        $t = $this->target([['path' => 'tt-auto/v.mp4', 'kind' => 'video']]);
        app(Poster::class)->run($t->load('post'));
        $this->assertSame('manual', $t->fresh()->status);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'video/init'));
    }

    public function test_a_scheduled_video_goes_out_with_the_saved_choices_and_gets_its_link(): void
    {
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])
            ->get('/admin/tiktok/auto')->assertOk()->assertSee('Not saved yet');
        $this->saveChoices();
        $this->assertTrue(Setting::enabled('tiktok_auto'));

        $t = $this->target([['path' => 'tt-auto/v.mp4', 'kind' => 'video']]);
        app(Poster::class)->run($t->load('post'));
        $t->refresh();
        $this->assertSame('posting', $t->status);
        $this->assertSame('v_pub_9', $t->remote_id);
        Http::assertSent(function ($r) {
            if (! str_contains($r->url(), 'video/init')) {
                return false;
            }
            $p = $r['post_info'];

            return $p['privacy_level'] === 'PUBLIC_TO_EVERYONE' && $p['disable_comment'] === false && $p['disable_duet'] === false
                && $p['disable_stitch'] === true   // the creator turned stitch off: their setting wins
                && $p['brand_organic_toggle'] === true && $p['brand_content_toggle'] === false && str_contains($p['title'], 'Mauzo bila intaneti');
        });

        app(Poster::class)->run($t->load('post'));
        $t->refresh();
        $this->assertSame('posted', $t->status);
        $this->assertSame('https://www.tiktok.com/@rehospace/video/7451234567890', $t->permalink);
    }

    public function test_a_picture_without_a_video_copy_and_a_switched_off_poster_stay_on_today(): void
    {
        $this->saveChoices();
        $pic = $this->target([['path' => 'tt-auto/none.jpg', 'kind' => 'image', 'size' => 'feed']]);
        app(Poster::class)->run($pic->load('post'));
        $this->assertSame('manual', $pic->fresh()->status);

        $this->saveChoices(false);
        $vid = Post::create(['type' => 'social', 'code' => 'TA02', 'slug' => 'ta02', 'title' => 'x', 'caption' => 'x', 'cta' => 'none', 'status' => 'published',
            'publish_at' => now(), 'media' => [['path' => 'tt-auto/v.mp4', 'kind' => 'video']]])->targets()->create(['platform' => 'tiktok', 'status' => 'pending']);
        app(Poster::class)->run($vid->load('post'));
        $this->assertSame('manual', $vid->fresh()->status);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'video/init'));
    }

    public function test_disclosure_needs_a_choice(): void
    {
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])
            ->post('/admin/tiktok/auto', ['privacy_level' => 'PUBLIC_TO_EVERYONE', 'disclose' => '1', 'on' => '1'])
            ->assertSessionHas('error');
        $this->assertNull(Poster::tiktokChoices());
    }
}

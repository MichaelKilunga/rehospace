<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminTikTokTest extends TestCase
{
    use RefreshDatabase;

    private ?string $smsCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072',
            'hub.tiktok.mode' => 'sandbox', 'hub.tiktok.sandbox' => ['key' => 'sbkey', 'secret' => 'sbsecret'],
        ]);
    }

    private function fakeTikTok(array $creator = [], string $creatorError = 'ok'): void
    {
        Http::fake([
            'pushsms.rehospace.com/*' => function ($r) {
                preg_match('/code: (\d{6})/', $r['message'], $m);
                $this->smsCode = $m[1] ?? null;

                return Http::response(['status' => 'success']);
            },
            'open.tiktokapis.com/v2/oauth/token/' => Http::response(['access_token' => 'at1', 'refresh_token' => 'rt1', 'expires_in' => 7200, 'refresh_expires_in' => 15552000, 'open_id' => 'oid', 'scope' => 'user.info.basic,video.publish']),
            'open.tiktokapis.com/v2/user/info/*' => Http::response(['data' => ['user' => ['open_id' => 'oid', 'display_name' => 'RehoSpace', 'avatar_url' => 'https://p.tiktokcdn.com/a.jpg']], 'error' => ['code' => 'ok']]),
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => Http::response(['data' => $creator + [
                'creator_nickname' => 'RehoSpace', 'creator_username' => 'rehospace', 'privacy_level_options' => ['FOLLOWER_OF_CREATOR', 'MUTUAL_FOLLOW_FRIENDS', 'SELF_ONLY'],
                'comment_disabled' => false, 'duet_disabled' => true, 'stitch_disabled' => true, 'max_video_post_duration_sec' => 600,
            ], 'error' => ['code' => $creatorError, 'message' => '']]),
            'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response(['data' => ['publish_id' => 'v_pub_1', 'upload_url' => 'https://open-upload.tiktokapis.com/upload/?id=1'], 'error' => ['code' => 'ok']]),
            'open-upload.tiktokapis.com/*' => Http::response('', 201),
            'open.tiktokapis.com/v2/post/publish/status/fetch/' => Http::response(['data' => ['status' => 'PUBLISH_COMPLETE'], 'error' => ['code' => 'ok']]),
        ]);
    }

    private function signIn(): void
    {
        $this->post('/admin/login/send')->assertRedirect('/admin/login?via=sms');
        $this->assertNotNull($this->smsCode, 'no code in the SMS');
        $this->post('/admin/login/verify', ['code' => $this->smsCode])->assertRedirect('/admin');
    }

    public function test_admin_needs_the_sms_code(): void
    {
        $this->fakeTikTok();
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login')->assertOk()->assertSee('Email')->assertSee('Password');
        $this->get('/admin/login?via=sms')->assertOk()->assertSee('Send code');

        $this->post('/admin/login/send');
        Http::assertSent(fn ($r) => str_contains($r->url(), 'pushsms') && $r['to'] === '255745814072');
        $this->post('/admin/login/verify', ['code' => '000000'])->assertRedirect('/admin/login?via=sms');
        $this->get('/admin')->assertRedirect('/admin/login');

        $this->post('/admin/login/verify', ['code' => $this->smsCode])->assertRedirect('/admin');
        $this->get('/admin')->assertOk()->assertSee('Connect TikTok')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    }

    public function test_code_stops_working_after_five_wrong_tries(): void
    {
        $this->fakeTikTok();
        $this->post('/admin/login/send');
        foreach (range(1, 5) as $i) {
            $this->post('/admin/login/verify', ['code' => '000001']);
        }
        $this->post('/admin/login/verify', ['code' => $this->smsCode])->assertRedirect('/admin/login?via=sms');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_switches_start_off_and_the_owner_turns_them_on(): void
    {
        $this->fakeTikTok();
        $this->signIn();
        $this->assertFalse(Setting::enabled('blog'));
        $this->post('/admin/switch/blog')->assertRedirect('/admin');
        $this->assertTrue(Setting::enabled('blog'));
        $this->post('/admin/switch/nope')->assertNotFound();
    }

    public function test_connect_tiktok_checks_state_and_stores_tokens_encrypted(): void
    {
        $this->fakeTikTok();
        $this->signIn();

        $loc = $this->get('/admin/connect/tiktok')->headers->get('Location');
        $this->assertStringStartsWith('https://www.tiktok.com/v2/auth/authorize/?client_key=sbkey', $loc);
        $this->assertStringContainsString(rawurlencode('https://rehospace.com/admin/connect/tiktok/callback'), $loc);
        parse_str(parse_url($loc, PHP_URL_QUERY), $q);

        $this->get('/admin/connect/tiktok/callback?code=abc&state=wrong')->assertRedirect('/admin');
        $this->assertNull(PlatformAccount::for('tiktok'));

        $this->get('/admin/connect/tiktok')->assertRedirect();
        parse_str(parse_url($this->get('/admin/connect/tiktok')->headers->get('Location'), PHP_URL_QUERY), $q);
        $this->get('/admin/connect/tiktok/callback?code=abc&state='.$q['state'])->assertRedirect('/admin/tiktok/post');

        $acc = PlatformAccount::for('tiktok');
        $this->assertSame('RehoSpace', $acc->name);
        $this->assertSame('at1', $acc->token);
        $this->assertStringNotContainsString('at1', $acc->getRawOriginal('token'));
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth/token') && $r['client_secret'] === 'sbsecret' && $r['grant_type'] === 'authorization_code');
    }

    public function test_post_screen_follows_tiktok_rules(): void
    {
        $this->fakeTikTok();
        $this->signIn();
        $this->connectedAccount();

        $html = $this->get('/admin/tiktok/post')->assertOk()->getContent();
        $this->assertStringContainsString('Posting to <strong>RehoSpace</strong>', $html);
        $this->assertMatchesRegularExpression('#<option value="" selected disabled>#', $html);       // no default privacy
        $this->assertStringNotContainsString('PUBLIC_TO_EVERYONE', $html);                           // only the creator's options
        $this->assertMatchesRegularExpression('#name="allow_duet" value="1"\s+disabled#', $html);   // creator turned duet off
        $this->assertDoesNotMatchRegularExpression('#<input[^>]*\schecked[\s>]#', $html);                   // nothing ticked by default
        $this->assertStringContainsString('Music Usage Confirmation', $html);
        $this->assertStringContainsString('may take a few minutes', $html);
    }

    public function test_posting_sends_the_owners_choices_and_shows_status(): void
    {
        $this->fakeTikTok();
        $this->signIn();
        $this->connectedAccount();
        $video = UploadedFile::fake()->create('rp01.mp4', 2048, 'video/mp4');

        $this->post('/admin/tiktok/post', ['video' => $video, 'title' => 'Mauzo hata bila intaneti #RehoPOS', 'privacy_level' => 'SELF_ONLY',
            'allow_comment' => '1', 'disclose' => '1', 'your_brand' => '1'])
            ->assertRedirect('/admin/tiktok/status/v_pub_1');

        Http::assertSent(function ($r) {
            if (! str_contains($r->url(), 'video/init')) {
                return false;
            }
            $p = $r['post_info'];

            return $p['privacy_level'] === 'SELF_ONLY' && $p['disable_comment'] === false && $p['disable_duet'] === true
                && $p['brand_organic_toggle'] === true && $p['brand_content_toggle'] === false
                && $r['source_info']['source'] === 'FILE_UPLOAD' && $r['source_info']['total_chunk_count'] === 1;
        });
        Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->hasHeader('Content-Range', 'bytes 0-2097151/2097152'));

        $this->getJson('/admin/tiktok/status/v_pub_1')->assertJson(['status' => 'PUBLISH_COMPLETE']);
    }

    public function test_branded_content_cannot_be_private_and_disclosure_needs_a_choice(): void
    {
        $this->fakeTikTok();
        $this->signIn();
        $this->connectedAccount();
        $v = fn () => UploadedFile::fake()->create('v.mp4', 100, 'video/mp4');

        $this->post('/admin/tiktok/post', ['video' => $v(), 'privacy_level' => 'SELF_ONLY', 'disclose' => '1', 'branded_content' => '1'])
            ->assertSessionHas('error', 'Branded content visibility cannot be set to private.');
        $this->post('/admin/tiktok/post', ['video' => $v(), 'privacy_level' => 'SELF_ONLY', 'disclose' => '1'])
            ->assertSessionHas('error', 'You need to indicate if your content promotes yourself, a third party, or both.');
        $this->post('/admin/tiktok/post', ['video' => $v(), 'privacy_level' => 'PUBLIC_TO_EVERYONE'])
            ->assertSessionHas('error');
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'video/init'));
    }

    public function test_expired_access_token_is_refreshed_and_the_new_refresh_token_kept(): void
    {
        $this->fakeTikTok();
        $this->signIn();
        $acc = $this->connectedAccount();
        $acc->update(['token_expires_at' => now()->subMinute()]);

        $this->get('/admin/tiktok/post')->assertOk();
        Http::assertSent(fn ($r) => str_contains($r->url(), 'oauth/token') && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'old-rt');
        $this->assertSame('rt1', $acc->fresh()->refresh_token);
    }

    public function test_creator_who_cannot_post_now_is_stopped(): void
    {
        $this->fakeTikTok([], 'spam_risk_too_many_posts');
        $this->signIn();
        $this->connectedAccount();
        $this->get('/admin/tiktok/post')->assertOk()->assertSee('daily post limit')->assertDontSee('id="tt-form"', false);
    }

    public function test_a_post_from_today_opens_with_its_video_and_caption_and_is_marked_posted(): void
    {
        $this->fakeTikTok();
        $this->signIn();
        $this->connectedAccount();
        $dir = public_path('media/tt-test');
        @mkdir($dir, 0777, true);
        file_put_contents("$dir/tt01.mp4", str_repeat('v', 4096));
        try {
            $post = \App\Models\Post::create(['type' => 'social', 'code' => 'TT01', 'slug' => 'tt01', 'product' => 'rehopos', 'lang' => 'sw', 'title' => 'TT01',
                'caption' => 'Mauzo bila intaneti', 'status' => 'published', 'publish_at' => now(), 'media' => [['path' => 'tt-test/tt01.mp4', 'kind' => 'video']]]);
            $t = $post->targets()->create(['platform' => 'tiktok', 'status' => 'manual']);

            $this->get('/admin/today?post='.$post->id)->assertOk()->assertSee('/admin/tiktok/post?target='.$t->id, false);
            $html = $this->get('/admin/tiktok/post?target='.$t->id)->assertOk()->getContent();
            $this->assertStringContainsString('media/tt-test/tt01.mp4', $html);
            $this->assertStringContainsString('Mauzo bila intaneti', $html);
            $this->assertMatchesRegularExpression('#<option value="" selected disabled>#', $html);   // still no default privacy

            $this->post('/admin/tiktok/post', ['target' => $t->id, 'title' => 'Mauzo bila intaneti', 'privacy_level' => 'SELF_ONLY'])
                ->assertRedirect('/admin/tiktok/status/v_pub_1');
            Http::assertSent(fn ($r) => $r->method() === 'PUT' && $r->hasHeader('Content-Range', 'bytes 0-4095/4096'));
            $t->refresh();
            $this->assertSame('posted', $t->status);
            $this->assertSame('v_pub_1', $t->remote_id);

            // Already posted: the screen no longer offers that post's video, and a file is needed again.
            $this->post('/admin/tiktok/post', ['target' => $t->id, 'privacy_level' => 'SELF_ONLY'])->assertSessionHasErrors('video');
        } finally {
            @unlink("$dir/tt01.mp4");
            @rmdir($dir);
        }
    }

    private function connectedAccount(): PlatformAccount
    {
        return PlatformAccount::create(['platform' => 'tiktok', 'name' => 'RehoSpace', 'remote_id' => 'oid', 'token' => 'live-at',
            'refresh_token' => 'old-rt', 'token_expires_at' => now()->addHour(), 'enabled' => true]);
    }
}

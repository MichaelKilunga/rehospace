<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\Setting;
use App\Models\WorkspaceAccount;
use App\Models\WorkspacePost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkspaceTikTokTest extends TestCase
{
    use RefreshDatabase;

    private array $creator = [];

    private string $status = 'PUBLISH_COMPLETE';

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072',
            'hub.tiktok.mode' => 'sandbox', 'hub.tiktok.sandbox' => ['key' => 'sbkey', 'secret' => 'sbsecret']]);
        Setting::put('switch.accounts', '1');
        Setting::put('switch.workspace', '1');
        $this->creator = [
            'creator_nickname' => 'Duka la Neema', 'creator_username' => 'dukaneema',
            'privacy_level_options' => ['FOLLOWER_OF_CREATOR', 'MUTUAL_FOLLOW_FRIENDS', 'SELF_ONLY'],
            'comment_disabled' => false, 'duet_disabled' => true, 'stitch_disabled' => false, 'max_video_post_duration_sec' => 600,
        ];
        Http::fake([
            'pushsms.rehospace.com/*' => Http::response(['status' => 'success']),
            'open.tiktokapis.com/v2/oauth/token/' => Http::response(['access_token' => 'cat', 'refresh_token' => 'crt', 'expires_in' => 7200, 'refresh_expires_in' => 15552000, 'open_id' => 'neema-oid', 'scope' => 'user.info.basic,video.publish']),
            'open.tiktokapis.com/v2/user/info/*' => Http::response(['data' => ['user' => ['open_id' => 'neema-oid', 'display_name' => 'Duka la Neema', 'avatar_url' => 'https://p.tiktokcdn.com/n.jpg']], 'error' => ['code' => 'ok']]),
            'open.tiktokapis.com/v2/post/publish/creator_info/query/' => fn () => Http::response(['data' => $this->creator, 'error' => ['code' => 'ok', 'message' => '']]),
            'open.tiktokapis.com/v2/post/publish/video/init/' => Http::response(['data' => ['publish_id' => 'v_pub_9', 'upload_url' => 'https://open-upload.tiktokapis.com/upload/?id=9'], 'error' => ['code' => 'ok']]),
            'open-upload.tiktokapis.com/*' => Http::response('', 201),
            'open.tiktokapis.com/v2/post/publish/status/fetch/' => fn () => Http::response(['data' => ['status' => $this->status, 'fail_reason' => $this->status === 'FAILED' ? 'video_pull_failed' : null], 'error' => ['code' => 'ok']]),
            '*' => Http::response('ok'),
        ]);
        Storage::fake('local');
    }

    private function customer(string $phone = '255712000101'): Customer
    {
        return Customer::create(['phone' => $phone, 'name' => 'Neema', 'business_name' => 'Duka la Neema', 'lang' => 'sw']);
    }

    private function connected(Customer $c): WorkspaceAccount
    {
        return WorkspaceAccount::create(['customer_id' => $c->id, 'platform' => 'tiktok', 'remote_id' => 'neema-oid', 'name' => 'Duka la Neema',
            'token' => 'cat', 'refresh_token' => 'crt', 'token_expires_at' => now()->addHour(), 'extra' => ['refresh_expires_at' => now()->addMonths(5)->toIso8601String()]]);
    }

    private function postData(array $over = []): array
    {
        return $over + [
            'video' => UploadedFile::fake()->create('clip.mp4', 2048, 'video/mp4'),
            'title' => 'Ofa ya leo #duka', 'privacy_level' => 'FOLLOWER_OF_CREATOR', 'allow_comment' => '1',
            'when' => 'later', 'publish_at' => now('Africa/Dar_es_Salaam')->addDay()->format('Y-m-d\TH:i'), 'consent' => '1',
        ];
    }

    public function test_off_until_both_switches_are_on_and_signed_out_people_go_to_sign_in(): void
    {
        Setting::put('switch.workspace', '0');
        $this->get('/sw/account/workspace')->assertNotFound();
        Setting::put('switch.workspace', '1');
        $this->get('/sw/account/workspace')->assertRedirect('/sw/account');
    }

    public function test_a_customer_connects_their_own_tiktok(): void
    {
        $c = $this->customer();
        $this->actingAs($c, 'customer');

        $loc = $this->get('/sw/account/workspace/tiktok/connect')->headers->get('Location');
        $this->assertStringStartsWith('https://www.tiktok.com/v2/auth/authorize/?', $loc);
        parse_str(parse_url($loc, PHP_URL_QUERY), $q);
        $this->assertSame(['sbkey', 'user.info.basic,video.publish', 'https://rehospace.com/account/workspace/tiktok/callback'], [$q['client_key'], $q['scope'], $q['redirect_uri']]);

        $this->get('/account/workspace/tiktok/callback?code=c&state=wrong')->assertRedirect('/sw/account/workspace')->assertSessionHas('error');
        $this->get('/sw/account/workspace/tiktok/connect');
        $state = session('ws_tiktok')['state'];
        $this->get('/account/workspace/tiktok/callback?code=c&state='.$state)->assertRedirect('/sw/account/workspace')->assertSessionHas('status');

        $acc = WorkspaceAccount::where('customer_id', $c->id)->firstOrFail();
        $this->assertSame(['neema-oid', 'Duka la Neema', 'cat'], [$acc->remote_id, $acc->name, $acc->token]);
        $this->assertStringNotContainsString('crt', $acc->getRawOriginal('refresh_token'));
        $this->assertSame('trial', CustomerProduct::where('customer_id', $c->id)->where('product_key', 'workspace')->value('status'));
        $this->get('/sw/account/workspace')->assertOk()->assertSee('Duka la Neema')->assertSee('Posti mpya');
    }

    public function test_one_tiktok_account_belongs_to_one_customer(): void
    {
        $this->connected($this->customer());
        $other = $this->customer('255712000102');
        $this->actingAs($other, 'customer');
        $this->get('/account/workspace/tiktok/connect');
        $this->get('/account/workspace/tiktok/callback?code=c&state='.session('ws_tiktok')['state'])->assertSessionHas('error');
        $this->assertFalse(WorkspaceAccount::where('customer_id', $other->id)->exists());
    }

    public function test_the_post_page_follows_tiktok_rules(): void
    {
        $c = $this->customer();
        $acc = $this->connected($c);
        $this->actingAs($c, 'customer');

        $html = $this->get("/account/workspace/tiktok/{$acc->id}/new")->assertOk()
            ->assertSee('Posting to')->assertSee('Duka la Neema')->assertSee('dukaneema')
            ->assertSee('Choose who can see this')->assertSee('Music Usage Confirmation')->getContent();
        $this->assertStringContainsString('<option value="" selected disabled>', $html, 'No default privacy.');
        $this->assertMatchesRegularExpression('/name="allow_duet" value="1"\s+disabled/', $html, 'Duet off when the creator turned it off.');

        // Someone else's account cannot be used.
        $this->actingAs($this->customer('255712000103'), 'customer');
        $this->get("/account/workspace/tiktok/{$acc->id}/new")->assertNotFound();
    }

    public function test_scheduling_checks_consent_privacy_and_branded_content(): void
    {
        $c = $this->customer();
        $acc = $this->connected($c);
        $this->actingAs($c, 'customer');
        $url = "/sw/account/workspace/tiktok/{$acc->id}/new";

        $this->post($url, $this->postData(['consent' => null]))->assertSessionHasErrors('consent');
        $this->post($url, $this->postData(['privacy_level' => 'PUBLIC_TO_EVERYONE']))->assertSessionHas('error');
        $this->post($url, $this->postData(['privacy_level' => 'SELF_ONLY', 'disclose' => '1', 'branded_content' => '1']))->assertSessionHas('error');
        $this->post($url, $this->postData(['disclose' => '1']))->assertSessionHas('error');
        $this->assertSame(0, WorkspacePost::count());

        $this->post($url, $this->postData(['disclose' => '1', 'your_brand' => '1']))->assertRedirect('/sw/account/workspace')->assertSessionHas('status');
        $p = WorkspacePost::firstOrFail();
        $this->assertSame('scheduled', $p->status);
        $this->assertSame(['privacy_level' => 'FOLLOWER_OF_CREATOR', 'disable_comment' => false, 'disable_duet' => true, 'disable_stitch' => true,
            'brand_organic_toggle' => true, 'brand_content_toggle' => false], $p->settings);
        $this->assertNotNull($p->confirmed_at);
        $this->assertTrue($p->publish_at->between(now()->addDay()->subMinutes(2), now()->addDay()->addMinute()));
        Storage::disk('local')->assertExists($p->media_path);
    }

    private function duePost(Customer $c, WorkspaceAccount $acc, array $settings = []): WorkspacePost
    {
        Storage::disk('local')->put('workspace/'.$c->id.'/v.mp4', str_repeat('v', 4096));

        return WorkspacePost::create(['customer_id' => $c->id, 'workspace_account_id' => $acc->id, 'platform' => 'tiktok', 'caption' => 'Habari',
            'media_path' => 'workspace/'.$c->id.'/v.mp4', 'media_mime' => 'video/mp4', 'media_size' => 4096,
            'settings' => $settings + ['privacy_level' => 'MUTUAL_FOLLOW_FRIENDS', 'disable_comment' => false, 'disable_duet' => false, 'disable_stitch' => true, 'brand_organic_toggle' => false, 'brand_content_toggle' => false],
            'confirmed_at' => now(), 'publish_at' => now()->subMinute(), 'status' => 'scheduled']);
    }

    public function test_a_due_post_is_sent_then_marked_posted_when_tiktok_finishes(): void
    {
        $c = $this->customer();
        $acc = $this->connected($c);
        $post = $this->duePost($c, $acc);

        $this->artisan('workspace:post-due')->assertSuccessful();
        $post->refresh();
        $this->assertSame(['processing', 'v_pub_9'], [$post->status, $post->remote_id]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/video/init/')
            && $r['post_info']['privacy_level'] === 'MUTUAL_FOLLOW_FRIENDS' && $r['post_info']['disable_duet'] === true   // creator turned duet off
            && $r['source_info']['source'] === 'FILE_UPLOAD' && $r['source_info']['video_size'] === 4096);

        $this->travel(2)->minutes();
        $this->artisan('workspace:post-due');
        $this->assertSame('posted', $post->fresh()->status);
    }

    public function test_a_refused_post_fails_and_the_customer_gets_an_sms(): void
    {
        $c = $this->customer();
        $acc = $this->connected($c);
        $post = $this->duePost($c, $acc, ['privacy_level' => 'PUBLIC_TO_EVERYONE']);   // no longer offered

        $this->artisan('workspace:post-due');

        $post->refresh();
        $this->assertSame('failed', $post->status);
        $this->assertStringContainsString('no longer available', $post->error);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'pushsms') && $r['to'] === '255712000101' && str_contains($r['message'], 'haikuchapishwa'));
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/video/init/'));
    }

    public function test_a_slow_motion_video_is_converted_before_upload(): void
    {
        $c = $this->customer();
        $post = $this->duePost($c, $this->connected($c));
        $this->app->instance(\App\Services\VideoPrep::class, new class extends \App\Services\VideoPrep {
            public function probe(string $path): ?array { return ['fps' => 120.0, 'codec' => 'h264', 'width' => 1080, 'height' => 1920]; }
            public function convert(string $from, string $to): string { file_put_contents($to, str_repeat('c', 3000)); return $to; }
        });

        $this->artisan('workspace:post-due');

        $post->refresh();
        $this->assertSame('processing', $post->status);
        $this->assertSame('frame rate 120', $post->settings['converted']);
        $this->assertStringEndsWith('-tiktok.mp4', $post->media_path);
        $this->assertSame([3000, 'video/mp4'], [(int) $post->media_size, $post->media_mime]);
        Storage::disk('local')->assertMissing('workspace/'.$c->id.'/v.mp4');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/video/init/') && $r['source_info']['video_size'] === 3000);
    }

    public function test_a_tiktok_refusal_is_explained_and_the_post_can_be_tried_again(): void
    {
        $c = $this->customer();
        $post = $this->duePost($c, $this->connected($c));
        $this->status = 'FAILED';
        $this->artisan('workspace:post-due');                       // sent
        $this->travel(2)->minutes();
        $this->artisan('workspace:post-due');                       // TikTok says FAILED
        $post->refresh();
        $this->assertSame('failed', $post->status);
        $this->assertStringContainsString('TikTok could not fetch the video', $post->error);   // video_pull_failed in plain words

        $this->actingAs($c, 'customer');
        $this->get('/sw/account/workspace')->assertSee('Jaribu tena');
        $this->post("/sw/account/workspace/posts/{$post->id}/retry")->assertSessionHas('status');
        $this->assertSame(['scheduled', 0, null], [$post->fresh()->status, (int) $post->fresh()->attempts, $post->fresh()->error]);
        $this->post("/sw/account/workspace/posts/{$post->id}/retry")->assertSessionHas('error');   // only failed posts
    }

    public function test_cancel_only_while_scheduled_and_nothing_posts_with_the_switch_off(): void
    {
        $c = $this->customer();
        $acc = $this->connected($c);
        $post = $this->duePost($c, $acc);
        $this->actingAs($c, 'customer');

        Setting::put('switch.workspace', '0');
        $this->artisan('workspace:post-due');
        $this->assertSame('scheduled', $post->fresh()->status);
        Setting::put('switch.workspace', '1');

        $this->post("/sw/account/workspace/posts/{$post->id}/cancel")->assertSessionHas('status');
        $this->assertSame('cancelled', $post->fresh()->status);
        $this->post("/sw/account/workspace/posts/{$post->id}/cancel")->assertSessionHas('error');
    }

    public function test_staff_see_workspace_with_the_area_and_the_account_page_offers_it(): void
    {
        $c = $this->customer();
        $this->actingAs($c, 'customer');
        $this->get('/sw/account')->assertOk()->assertSee('RehoSpace Workspace');

        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])
            ->get('/admin/workspace')->assertOk()->assertSee('RehoSpace Workspace')->assertSee('sandbox');
    }
}

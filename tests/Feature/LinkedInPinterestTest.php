<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\Setting;
use App\Services\LinkedIn;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LinkedInPinterestTest extends TestCase
{
    use RefreshDatabase;

    private string $videoStatus = 'PROCESSING';

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072',
            'hub.linkedin.client_id' => 'li-id', 'hub.linkedin.client_secret' => 'li-secret',
            'hub.pinterest.app_id' => '1234567', 'hub.pinterest.app_secret' => 'pin-secret', 'hub.pinterest.mode' => 'production',
        ]);
        Setting::put('switch.poster', '1');
        $this->dir = public_path('media/zz-test');
        @mkdir($this->dir, 0755, true);
        file_put_contents($this->dir.'/feed.jpg', str_repeat('j', 2048));
        file_put_contents($this->dir.'/clip.mp4', str_repeat('v', 3000));

        Http::fake([
            'pushsms.rehospace.com/*' => Http::response(['status' => 'success']),
            'www.linkedin.com/oauth/v2/accessToken' => Http::response(['access_token' => 'li-token', 'expires_in' => 5184000, 'scope' => 'openid,profile,w_member_social']),
            'api.linkedin.com/v2/userinfo' => Http::response(['sub' => 'abc123', 'name' => 'Owner Name']),
            'api.linkedin.com/rest/images?action=initializeUpload' => Http::response(['value' => ['uploadUrl' => 'https://upload.linkedin.test/img', 'image' => 'urn:li:image:I1']]),
            'upload.linkedin.test/img' => Http::response('', 201),
            'api.linkedin.com/rest/videos?action=initializeUpload' => Http::response(['value' => ['video' => 'urn:li:video:V1', 'uploadToken' => '',
                'uploadInstructions' => [['uploadUrl' => 'https://upload.linkedin.test/v1', 'firstByte' => 0, 'lastByte' => 1999], ['uploadUrl' => 'https://upload.linkedin.test/v2', 'firstByte' => 2000, 'lastByte' => 2999]]]]),
            'upload.linkedin.test/v1' => Http::response('', 200, ['ETag' => '"e1"']),
            'upload.linkedin.test/v2' => Http::response('', 200, ['ETag' => '"e2"']),
            'api.linkedin.com/rest/videos?action=finalizeUpload' => Http::response('', 200),
            'api.linkedin.com/rest/videos/*' => fn () => Http::response(['status' => $this->videoStatus]),
            'api.linkedin.com/rest/posts' => Http::response('', 201, ['x-restli-id' => 'urn:li:share:777']),
            'api.pinterest.com/v5/oauth/token' => Http::response(['access_token' => 'pin-token', 'refresh_token' => 'pin-refresh', 'expires_in' => 2592000, 'refresh_token_expires_in' => 31536000]),
            'api.pinterest.com/v5/user_account' => Http::response(['username' => 'rehospace']),
            'api.pinterest.com/v5/boards*' => Http::response(['items' => [['id' => 'B1', 'name' => 'RehoSpace']]]),
            'api.pinterest.com/v5/pins' => Http::response(['id' => 'P9']),
            'api-sandbox.pinterest.com/v5/pins' => Http::response(['id' => 'S1']),
            '*' => Http::response('ok'),
        ]);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dir.'/*') as $f) {
            @unlink($f);
        }
        @rmdir($this->dir);
        parent::tearDown();
    }

    private function owner(): void
    {
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function duePost(array $media, array $platforms): Post
    {
        $post = Post::create([
            'type' => 'social', 'code' => 'PS03', 'slug' => 'ps03', 'product' => 'pushsms', 'lang' => 'sw', 'title' => 'SMS kwa wateja wote',
            'caption' => 'Tuma salamu za sikukuu (bure) kwa #wateja wako', 'cta' => 'whatsapp', 'status' => 'scheduled', 'publish_at' => now()->subMinute(),
            'media' => $media,
        ]);
        foreach ($platforms as $p) {
            $post->targets()->create(['platform' => $p]);
        }

        return $post;
    }

    public function test_connect_linkedin_saves_the_profile_with_a_60_day_token(): void
    {
        $this->owner();
        $loc = $this->get('/admin/connect/linkedin')->headers->get('Location');
        $this->assertStringStartsWith('https://www.linkedin.com/oauth/v2/authorization?', $loc);
        parse_str(parse_url($loc, PHP_URL_QUERY), $q);
        $this->assertSame('openid profile w_member_social', $q['scope']);
        $this->assertSame('https://rehospace.com/admin/connect/linkedin/callback', $q['redirect_uri']);

        $this->get('/admin/connect/linkedin/callback?code=c&state=wrong')->assertSessionHas('error');
        $this->get('/admin/connect/linkedin');
        $state = session('linkedin_state');
        $this->get('/admin/connect/linkedin/callback?code=c&state='.$state)->assertRedirect('/admin#accounts');

        $acc = PlatformAccount::for('linkedin');
        $this->assertSame(['abc123', 'Owner Name', 'li-token'], [$acc->remote_id, $acc->name, $acc->token]);
        $this->assertStringNotContainsString('li-token', $acc->getRawOriginal('token'));
        $this->assertTrue($acc->token_expires_at->between(now()->addDays(59), now()->addDays(61)));
    }

    public function test_due_post_with_a_picture_goes_to_linkedin(): void
    {
        PlatformAccount::create(['platform' => 'linkedin', 'name' => 'Owner', 'remote_id' => 'abc123', 'token' => 'li-token', 'enabled' => true, 'token_expires_at' => now()->addDays(50)]);
        $post = $this->duePost([['path' => 'zz-test/feed.jpg', 'kind' => 'image', 'size' => 'feed']], ['linkedin']);

        $this->artisan('hub:post-due')->assertSuccessful();

        $t = $post->targets()->first();
        $this->assertSame(['posted', 'urn:li:share:777', 'https://www.linkedin.com/feed/update/urn:li:share:777/'], [$t->status, $t->remote_id, $t->permalink]);
        Http::assertSent(fn ($r) => $r->url() === 'https://upload.linkedin.test/img' && $r->method() === 'PUT' && strlen($r->body()) === 2048);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/rest/posts')
            && $r['author'] === 'urn:li:person:abc123' && $r['content']['media']['id'] === 'urn:li:image:I1'
            && str_contains($r['commentary'], '\\(bure\\)') && str_contains($r['commentary'], '{hashtag|\\#|wateja}')
            && str_contains($r['commentary'], 'https://rehospace.com/go/PS03?p=linkedin')
            && $r->header('LinkedIn-Version')[0] === config('hub.linkedin.version') && $r->header('X-Restli-Protocol-Version')[0] === '2.0.0');
    }

    public function test_linkedin_video_is_uploaded_in_parts_and_posted_once_processed(): void
    {
        PlatformAccount::create(['platform' => 'linkedin', 'name' => 'Owner', 'remote_id' => 'abc123', 'token' => 'li-token', 'enabled' => true, 'token_expires_at' => now()->addDays(50)]);
        $post = $this->duePost([['path' => 'zz-test/clip.mp4', 'kind' => 'video', 'size' => 'story']], ['linkedin']);

        $this->artisan('hub:post-due');
        $t = $post->targets()->first();
        $this->assertSame(['posting', 'urn:li:video:V1'], [$t->status, $t->remote_id]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'finalizeUpload') && $r['finalizeUploadRequest']['uploadedPartIds'] === ['e1', 'e2']);
        Http::assertNotSent(fn ($r) => str_ends_with($r->url(), '/rest/posts'));

        $this->videoStatus = 'AVAILABLE';
        $this->travel(2)->minutes();
        $this->artisan('hub:post-due');
        $this->assertSame('posted', $t->fresh()->status);
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'initializeUpload'))->count());
    }

    public function test_linkedin_not_connected_stays_on_the_hand_list(): void
    {
        $post = $this->duePost([['path' => 'zz-test/feed.jpg', 'kind' => 'image', 'size' => 'feed']], ['linkedin']);
        $this->artisan('hub:post-due');
        $this->assertSame('manual', $post->targets()->first()->status);
    }

    public function test_little_text_escapes_reserved_characters(): void
    {
        $this->assertSame('Bei \\<5\\> \\@duka \\*bure\\* {hashtag|\\#|RehoPOS} \\[x\\]', LinkedIn::littleText('Bei <5> @duka *bure* #RehoPOS [x]'));
    }

    public function test_connect_pinterest_then_pick_a_board_and_pins_go_out(): void
    {
        $this->owner();
        $loc = $this->get('/admin/connect/pinterest')->headers->get('Location');
        $this->assertStringStartsWith('https://www.pinterest.com/oauth/?', $loc);
        $state = session('pinterest_state');
        $this->get('/admin/connect/pinterest/callback?code=c&state='.$state)->assertRedirect('/admin/connect/pinterest/boards');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/v5/oauth/token') && $r->hasHeader('Authorization', 'Basic '.base64_encode('1234567:pin-secret')));

        $this->get('/admin/connect/pinterest/boards')->assertOk()->assertSee('RehoSpace');
        $this->post('/admin/connect/pinterest/boards', ['board' => 'B1'])->assertRedirect('/admin#accounts');
        $acc = PlatformAccount::for('pinterest');
        $this->assertSame(['B1', 'rehospace', 'pin-refresh'], [$acc->extra['board_id'], $acc->name, $acc->refresh_token]);

        $post = $this->duePost([['path' => 'zz-test/feed.jpg', 'kind' => 'image', 'size' => 'feed'], ['path' => 'zz-test/pin.jpg', 'kind' => 'image', 'size' => 'pin']], ['pinterest']);
        $this->artisan('hub:post-due');
        $t = $post->targets()->first();
        $this->assertSame(['posted', 'https://www.pinterest.com/pin/P9/'], [$t->status, $t->permalink]);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), 'api.pinterest.com/v5/pins') && $r['board_id'] === 'B1'
            && $r['media_source']['url'] === 'https://rehospace.com/media/zz-test/pin.jpg' && $r['link'] === 'https://rehospace.com/go/PS03?p=pinterest');
    }

    public function test_pinterest_refreshes_an_old_token_by_itself(): void
    {
        PlatformAccount::create(['platform' => 'pinterest', 'name' => 'rehospace', 'remote_id' => null, 'token' => 'old', 'refresh_token' => 'pin-refresh',
            'enabled' => true, 'token_expires_at' => now()->subDay(), 'extra' => ['board_id' => 'B1']]);
        $post = $this->duePost([['path' => 'zz-test/feed.jpg', 'kind' => 'image', 'size' => 'pin']], ['pinterest']);
        $this->artisan('hub:post-due');
        $this->assertSame('posted', $post->targets()->first()->status);
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/oauth/token') && $r['grant_type'] === 'refresh_token');
        $this->assertSame('pin-token', PlatformAccount::for('pinterest')->token);
    }

    public function test_pinterest_trial_mode_keeps_posts_on_the_hand_list_but_test_pin_works(): void
    {
        config(['hub.pinterest.mode' => 'sandbox']);
        PlatformAccount::create(['platform' => 'pinterest', 'name' => 'rehospace', 'token' => 'pin-token', 'refresh_token' => 'r',
            'enabled' => true, 'token_expires_at' => now()->addDays(20), 'extra' => ['board_id' => 'B1', 'mode' => 'sandbox']]);
        $due = $this->duePost([['path' => 'zz-test/feed.jpg', 'kind' => 'image', 'size' => 'pin']], ['pinterest']);
        $this->artisan('hub:post-due');
        $this->assertSame('manual', $due->targets()->first()->status);

        $due->fresh()->update(['publish_at' => now()->addDay(), 'status' => 'scheduled']);
        $this->owner();
        $this->post('/admin/connect/pinterest/test')->assertRedirect('/admin#accounts')->assertSessionHas('status', fn ($m) => str_contains($m, 'only you can see it'));
        Http::assertSent(fn ($r) => str_starts_with($r->url(), 'https://api-sandbox.pinterest.com/v5/pins'));
    }

    public function test_dashboard_shows_connect_buttons(): void
    {
        $this->owner();
        $this->get('/admin')->assertOk()->assertSee('/admin/connect/linkedin', false)->assertSee('/admin/connect/pinterest', false);
    }
}

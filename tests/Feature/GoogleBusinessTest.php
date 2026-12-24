<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\Setting;
use App\Services\GoogleBusiness;
use App\Services\Poster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GoogleBusinessTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072',
            'hub.google.client_id' => 'g-id', 'hub.google.client_secret' => 'g-secret']);
        Setting::put('switch.poster', '1');
        Http::fake([
            'pushsms.rehospace.com/*' => Http::response(['status' => 'success']),
            'oauth2.googleapis.com/token' => Http::response(['access_token' => 'g-token', 'refresh_token' => 'g-refresh', 'expires_in' => 3599, 'scope' => 'https://www.googleapis.com/auth/business.manage']),
            'mybusinessaccountmanagement.googleapis.com/v1/accounts' => Http::response(['accounts' => [['name' => 'accounts/111', 'accountName' => 'RehoSpace']]]),
            'mybusinessbusinessinformation.googleapis.com/v1/accounts/111/locations*' => Http::response(['locations' => [
                ['name' => 'locations/222', 'title' => 'RehoSpace', 'storefrontAddress' => ['addressLines' => ['Mbezi'], 'locality' => 'Dar es Salaam']],
            ]]),
            'mybusiness.googleapis.com/v4/accounts/111/locations/222/localPosts' => Http::response(['name' => 'accounts/111/locations/222/localPosts/333', 'searchUrl' => 'https://local.google.com/place?id=1&use=posts&lpsid=333']),
            '*' => Http::response('ok'),
        ]);
    }

    private function owner(): void
    {
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function scheduled(string $code, $publishAt, array $platforms = ['facebook', 'google']): Post
    {
        $post = Post::create([
            'type' => 'social', 'code' => $code, 'slug' => strtolower($code), 'product' => 'pushsms', 'lang' => 'sw', 'title' => 'SMS kwa wateja',
            'caption' => "Tuma SMS kwa wateja wako leo.\nPiga 0745 814 072 au +255 745 814 072 kwa msaada.",
            'cta' => 'whatsapp', 'status' => 'scheduled', 'publish_at' => $publishAt,
            'media' => [['path' => 'kampeni/ps-feed.jpg', 'kind' => 'image', 'size' => 'feed'], ['path' => 'kampeni/ps.mp4', 'kind' => 'video']],
        ]);
        foreach ($platforms as $p) {
            $post->targets()->create(['platform' => $p]);
        }

        return $post;
    }

    private function connected(bool $withBusiness = true): PlatformAccount
    {
        return PlatformAccount::create(['platform' => 'google', 'name' => 'RehoSpace', 'token' => 'g-token', 'refresh_token' => 'g-refresh',
            'enabled' => true, 'token_expires_at' => now()->addHour(),
            'extra' => $withBusiness ? ['account' => 'accounts/111', 'location' => 'locations/222', 'business' => 'RehoSpace'] : []]);
    }

    public function test_connect_asks_for_offline_access_and_choosing_the_business_adds_it_to_future_posts(): void
    {
        $this->owner();
        $loc = $this->get('/admin/connect/google')->headers->get('Location');
        $this->assertStringStartsWith('https://accounts.google.com/o/oauth2/v2/auth?', $loc);
        parse_str(parse_url($loc, PHP_URL_QUERY), $q);
        $this->assertSame(['https://www.googleapis.com/auth/business.manage', 'offline', 'consent', 'https://rehospace.com/admin/connect/google/callback'],
            [$q['scope'], $q['access_type'], $q['prompt'], $q['redirect_uri']]);

        $this->get('/admin/connect/google/callback?code=c&state=wrong')->assertSessionHas('error');
        $this->get('/admin/connect/google');
        $this->get('/admin/connect/google/callback?code=c&state='.session('google_state'))->assertRedirect('/admin/connect/google/business');
        $this->assertSame('g-refresh', PlatformAccount::for('google')->refresh_token);

        // Already-scheduled posts: one imported before Google existed (no target), one with a skipped target, one already out.
        $future = $this->scheduled('PS10', now()->addDay(), ['facebook']);
        $skipped = $this->scheduled('PS11', now()->addDays(2), ['facebook']);
        $skipped->targets()->create(['platform' => 'google', 'status' => 'skipped', 'error' => Poster::GOOGLE_NOT_CONNECTED]);
        $past = $this->scheduled('PS09', now()->subDay(), ['facebook']);
        $past->update(['status' => 'published']);

        $this->get('/admin/connect/google/business')->assertOk()->assertSee('RehoSpace')->assertSee('Dar es Salaam');
        $this->post('/admin/connect/google/business', ['location' => 'locations/222'])->assertRedirect('/admin#accounts')->assertSessionHas('status');

        $this->assertSame('locations/222', PlatformAccount::for('google')->extra['location']);
        $this->assertSame('pending', $future->targets()->where('platform', 'google')->value('status'));
        $this->assertSame('pending', $skipped->targets()->where('platform', 'google')->value('status'));
        $this->assertFalse($past->targets()->where('platform', 'google')->exists());
    }

    public function test_due_post_goes_to_google_with_the_picture_a_button_and_no_phone_numbers(): void
    {
        $this->connected();
        $post = $this->scheduled('PS12', now()->subMinute(), ['google']);

        $this->artisan('hub:post-due')->assertSuccessful();

        $t = $post->targets()->where('platform', 'google')->first();
        $this->assertSame(['posted', 'accounts/111/locations/222/localPosts/333'], [$t->status, $t->remote_id]);
        Http::assertSent(function ($r) {
            if (! str_ends_with($r->url(), '/localPosts')) {
                return false;
            }

            return $r['topicType'] === 'STANDARD' && $r['languageCode'] === 'sw'
                && $r['media'][0] === ['mediaFormat' => 'PHOTO', 'sourceUrl' => 'https://rehospace.com/media/kampeni/ps-feed.jpg']
                && $r['callToAction'] === ['actionType' => 'LEARN_MORE', 'url' => 'https://rehospace.com/go/PS12?p=google']
                && str_contains($r['summary'], 'Tuma SMS kwa wateja wako leo.')
                && ! preg_match('/745\s?814/', $r['summary'])
                && $r->hasHeader('Authorization', 'Bearer g-token');
        });
    }

    public function test_without_a_connected_business_google_posts_are_skipped_not_handed_out(): void
    {
        $post = $this->scheduled('PS13', now()->subMinute(), ['google']);

        $this->artisan('hub:post-due')->assertSuccessful();

        $t = $post->targets()->where('platform', 'google')->first();
        $this->assertSame(['skipped', Poster::GOOGLE_NOT_CONNECTED], [$t->status, $t->error]);
        Http::assertNotSent(fn ($r) => str_contains($r->url(), 'localPosts'));
    }

    public function test_an_expired_access_token_is_renewed_with_the_refresh_token(): void
    {
        $acc = $this->connected();
        $acc->update(['token_expires_at' => now()->subMinute()]);
        $post = $this->scheduled('PS14', now()->subMinute(), ['google']);

        $this->artisan('hub:post-due');

        Http::assertSent(fn ($r) => $r->url() === 'https://oauth2.googleapis.com/token' && $r['grant_type'] === 'refresh_token' && $r['refresh_token'] === 'g-refresh');
        $this->assertSame('posted', $post->targets()->where('platform', 'google')->value('status'));
        $this->assertTrue(PlatformAccount::for('google')->token_expires_at->isFuture());
    }

    public function test_posting_now_from_the_dashboard_does_not_post_again_later(): void
    {
        $this->owner();
        $this->connected();
        $post = $this->scheduled('PS15', now()->addHours(3), ['google']);

        $this->post('/admin/connect/google/test')->assertRedirect('/admin#accounts')->assertSessionHas('status');
        $this->assertSame('posted', $post->targets()->where('platform', 'google')->value('status'));

        $this->travel(4)->hours();
        $this->artisan('hub:post-due');
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'localPosts'))->count());
    }

    public function test_while_google_has_not_opened_access_posts_wait_quietly_with_one_sms_a_day(): void
    {
        Http::swap(new \Illuminate\Http\Client\Factory);   // drop setUp's "posted" answers
        Http::fake([
            'mybusiness.googleapis.com/*' => Http::response(['error' => ['code' => 429, 'message' => "Quota exceeded for quota metric 'Requests' ... limit 0", 'status' => 'RESOURCE_EXHAUSTED']], 429),
            'pushsms.rehospace.com/*' => Http::response(['status' => 'success']),
            '*' => Http::response('ok'),
        ]);
        $this->connected();
        $a = $this->scheduled('PS20', now()->subMinute(), ['google']);
        $b = $this->scheduled('PS21', now()->subMinutes(2), ['google']);
        $old = $this->scheduled('PS22', now()->subDays(4), ['google']);

        $this->artisan('hub:post-due');

        foreach ([$a, $b] as $p) {
            $t = $p->targets()->where('platform', 'google')->first();
            $this->assertSame('pending', $t->status);
            $this->assertSame(0, (int) $t->attempts, 'Waiting for Google is not a failure.');
            $this->assertTrue($t->next_try_at->between(now()->addHours(Poster::GOOGLE_WAIT_HOURS)->subMinute(), now()->addHours(Poster::GOOGLE_WAIT_HOURS)->addMinute()));
        }
        $this->assertSame('skipped', $old->targets()->where('platform', 'google')->value('status'));
        $this->assertSame(1, collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'pushsms'))->count(), 'One SMS for all waiting posts.');

        // Next tries the same day: still no second SMS, still not failed.
        $this->travel(Poster::GOOGLE_WAIT_HOURS * 60 + 1)->minutes();
        $this->artisan('hub:post-due');
        $this->assertSame('pending', $a->targets()->where('platform', 'google')->value('status'));
        $this->assertLessThanOrEqual(2, collect(Http::recorded())->filter(fn ($p) => str_contains($p[0]->url(), 'pushsms'))->count());
    }

    public function test_summary_drops_phone_numbers_and_keeps_google_length(): void
    {
        $s = GoogleBusiness::summary("Karibu! Piga 0745814072 au +255 745 814 072 au 255745814072.\nOfa ya leo.");
        $this->assertStringNotContainsString('745', $s);
        $this->assertStringContainsString('Ofa ya leo.', $s);
        $this->assertSame(GoogleBusiness::SUMMARY_MAX, mb_strlen(GoogleBusiness::summary(str_repeat('a', 2000))));
    }
}

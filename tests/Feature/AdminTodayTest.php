<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\Setting;
use App\Services\AccountHealth;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminTodayTest extends TestCase
{
    use RefreshDatabase;

    private bool $facebookWorks = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-16 18:00:00');
        Setting::put('switch.poster', '1');
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255700000001']);
        Http::fake([
            'graph.facebook.com/*/me/accounts*' => fn () => Http::response(['data' => [['id' => '111', 'name' => 'RehoSpace']]]),
            'graph.facebook.com/*' => fn () => $this->facebookWorks ? Http::response(['id' => '111'])
                : Http::response(['error' => ['code' => 190, 'message' => "Any of the permission(s)\n   must be granted"]], 400),
            '*' => Http::response(['status' => 'success']),
        ]);
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function makePost(string $code, string $at, array $targets): Post
    {
        $p = Post::create(['type' => 'social', 'code' => $code, 'slug' => strtolower($code), 'product' => 'rehopos', 'lang' => 'sw', 'title' => 'Title '.$code,
            'caption' => 'Habari', 'cta' => 'whatsapp', 'status' => 'published', 'publish_at' => $at, 'media' => [['path' => 'kampeni/x.jpg', 'kind' => 'image', 'size' => 'feed']]]);
        foreach ($targets as $platform => $row) {
            $p->targets()->create(['platform' => $platform] + $row);
        }

        return $p;
    }

    public function test_the_first_post_of_today_with_work_is_open_and_old_work_is_not_lost(): void
    {
        $old = $this->makePost('OLD1', '2026-12-01 10:00:00', ['tiktok' => ['status' => 'manual']]);
        $this->makePost('DONE', '2026-12-16 03:30:00', ['facebook' => ['status' => 'posted']]);
        $third = $this->makePost('THIRD', '2026-12-16 16:00:00', ['tiktok' => ['status' => 'manual'], 'threads' => ['status' => 'manual']]);

        $html = $this->get('/admin/today')->assertOk()->assertSee('3 to post by hand')->assertSee('Earlier, still to do')->getContent();
        $this->assertMatchesRegularExpression('/data-panel="'.$third->id.'"\s*>/', $html);
        $this->assertMatchesRegularExpression('/data-panel="'.$old->id.'"\s+hidden/', $html);
        $this->assertMatchesRegularExpression('/data-panel="'.$old->id.'"\s*>/', $this->get('/admin/today?post='.$old->id)->getContent());

        $this->from('/admin/today?post='.$third->id)->post('/admin/posts/'.$third->id.'/done-by-hand')->assertRedirect('/admin/today?post='.$third->id);
        $this->assertSame(['posted'], $third->targets()->pluck('status')->unique()->all());
        $this->get('/admin/today?post='.$third->id)->assertSee('Next: OLD1');
    }

    public function test_try_now_stays_while_the_hub_waits_between_tries(): void
    {
        $p = $this->makePost('WAIT', '2026-12-16 16:00:00', ['facebook' => ['status' => 'pending', 'attempts' => 2, 'error' => 'Refused', 'next_try_at' => now()->addMinutes(15)],
            'instagram' => ['status' => 'pending']]);
        [$fb, $ig] = $p->targets()->orderBy('id')->get()->all();
        $this->get('/admin/today')->assertSee('/admin/targets/'.$fb->id.'/retry', false)->assertDontSee('/admin/targets/'.$ig->id.'/retry', false)
            ->assertSee('next try at 21:15')->assertSee('data-live', false);
        $this->get('/admin/posts/'.$p->id)->assertSee('/admin/targets/'.$fb->id.'/retry', false);

        $this->post('/admin/targets/'.$fb->id.'/retry')->assertRedirect();
        $this->assertSame([0, null], [$fb->fresh()->attempts, $fb->fresh()->next_try_at]);
        $this->post('/admin/targets/'.$ig->id.'/retry')->assertStatus(422);
    }

    public function test_connection_check_and_the_owner_is_told_once_after_two_failures(): void
    {
        foreach (['meta_user' => 'u1', 'facebook' => '111', 'instagram' => '999'] as $platform => $id) {
            PlatformAccount::create(['platform' => $platform, 'name' => $platform, 'remote_id' => $id, 'token' => 't', 'enabled' => true]);
        }
        $this->from('/admin')->post('/admin/connect/meta/check')->assertSessionHas('status', 'Facebook + Instagram: the connection works.');
        $this->get('/admin')->assertOk()->assertSee('Reconnect')->assertDontSee('Not working');

        $this->facebookWorks = false;
        $this->from('/admin')->post('/admin/connect/meta/check')->assertSessionHas('error');
        $this->get('/admin')->assertSee('Not working')->assertSee('Any of the permission(s) must be granted');

        $sms = fn () => Http::recorded(fn ($r) => str_contains($r->body(), 'connection') && ! str_contains($r->url(), 'facebook'))->count();
        PlatformAccount::where('platform', 'instagram')->delete();
        $this->assertSame(0, $sms());
        app(AccountHealth::class)->watch();
        $this->assertSame(1, $sms());
    }

    public function test_every_admin_page_has_the_new_frame(): void
    {
        foreach (['', '/today', '/posts', '/leads', '/subscribers', '/messages', '/store', '/orders', '/agents', '/partners', '/programmes', '/learning', '/academy',
            '/website', '/stats', '/audit', '/server', '/staff', '/payments', '/security'] as $path) {
            $this->get('/admin'.$path)->assertOk()->assertSee('id="a-side"', false)->assertSee('id="a-main"', false)->assertSee('/js/admin.js', false);
        }
        $this->flushSession();
        $this->get('/admin/login')->assertOk()->assertDontSee('id="a-side"', false);
    }
}

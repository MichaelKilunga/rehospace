<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Visit;
use App\Models\VisitPage;
use App\Services\Visitors;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class VisitorsTest extends TestCase
{
    use RefreshDatabase;

    private const PHONE = 'Mozilla/5.0 (Linux; Android 13; TECNO KI5k) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36';

    private const PC = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 Chrome/130.0 Safari/537.36';

    protected function setUp(): void
    {
        parent::setUp();
        Setting::put('switch.visitors', '1');
    }

    private function key(int $n): string
    {
        return str_pad((string) $n, 20, 'a', STR_PAD_LEFT);
    }

    private function open(int $n, array $data = [], array $server = [])
    {
        return $this->call('POST', '/api/visit/open', $data + ['k' => $this->key($n), 'page' => '/'], [], [],
            $server + ['HTTP_USER_AGENT' => self::PHONE, 'HTTP_CF_IPCOUNTRY' => 'TZ', 'HTTP_CF_IPCITY' => 'Morogoro']);
    }

    private function time(int $n, int $s, string $action = '', bool $human = false)
    {
        return $this->call('POST', '/api/visit/time', array_filter(['k' => $this->key($n), 's' => (string) $s, 'a' => $action, 'h' => $human ? '1' : ''], fn ($v) => $v !== ''), [], [], ['HTTP_USER_AGENT' => self::PHONE]);
    }

    public function test_nothing_is_added_or_counted_while_the_switch_is_off(): void
    {
        Setting::put('switch.visitors', '0');
        $this->assertStringNotContainsString('visit.js', $this->get('/')->getContent());
        $this->open(1)->assertNoContent();
        $this->assertSame(0, Visit::count());
    }

    public function test_public_pages_carry_the_counter_but_not_for_the_owner_or_staff(): void
    {
        $this->assertStringContainsString('data-page="/sw/products"', $this->get('/sw/products')->assertOk()->getContent());
        $this->assertStringContainsString('data-page="/404"', $this->get('/no-such-page')->assertNotFound()->getContent());
        $this->assertStringContainsString('data-post="RP01"', $this->get('/products?ref=rp01')->getContent());
        $this->assertStringNotContainsString('visit.js', $this->withSession(['owner' => true])->get('/')->getContent());
        $this->flushSession();
        $this->assertStringNotContainsString('visit.js', $this->withSession(['staff_id' => 1])->get('/')->getContent());
    }

    public function test_a_visit_records_place_source_pages_time_and_a_whatsapp_tap(): void
    {
        $this->freezeTime();
        Post::create(['type' => 'social', 'code' => 'RP01', 'slug' => 'rp01', 'product' => 'rehopos', 'title' => 'Mteja', 'caption' => 'x', 'cta' => 'whatsapp', 'status' => 'published']);
        $this->open(1, ['post' => 'rp01', 'via' => 'facebook', 'page' => '/products'])->assertNoContent();
        $this->open(1, ['page' => '/products']);                 // the same page view sent twice
        $this->travel(40)->seconds();
        $this->time(1, 30);
        $this->time(1, 35);                                      // totals, not additions
        $this->open(2, ['page' => '/contact', 'from' => 'https://rehospace.com/products']);
        $this->travel(5)->seconds();
        $this->time(2, 9000, 'whatsapp');                        // a false time is cut to what has passed

        $v = Visit::sole();
        $this->assertSame(['TZ', 'Morogoro', 'facebook', 'RP01', '/products', '/contact', 2, 'Phone', 'Android'],
            [$v->country, $v->city, $v->source, $v->post_code, $v->landing, $v->exit_page, $v->pages, $v->device, $v->system]);
        $this->assertSame(45, $v->seconds);
        $this->assertTrue($v->whatsapp);
        $this->assertFalse($v->called);
        $this->assertSame([35, 10], VisitPage::orderBy('id')->pluck('seconds')->all());
        // Only the scrambled form of the address is kept.
        $this->assertStringNotContainsString('127.0.0.1', json_encode(DB::table('visits')->get()));
    }

    public function test_a_new_visit_starts_after_half_an_hour_away(): void
    {
        $this->open(1);
        $this->travel(31)->minutes();
        $this->open(2);
        $this->open(3, [], ['HTTP_USER_AGENT' => self::PC]);
        $this->assertSame(3, Visit::count());
        $this->assertSame(2, Visit::distinct()->count('visitor'));
    }

    public function test_robots_and_bad_reports_are_ignored(): void
    {
        $this->open(1, [], ['HTTP_USER_AGENT' => 'Googlebot/2.1']);
        $this->open(2, ['page' => 'javascript:alert(1)']);
        $this->open(3, ['page' => '/<script>']);
        $this->call('POST', '/api/visit/open', ['page' => '/'], [], [], ['HTTP_USER_AGENT' => self::PHONE])->assertNoContent();
        $this->time(9, 20)->assertNoContent();
        $this->assertSame(0, Visit::count());
    }

    public function test_place_headers_are_believed_only_from_cloudflare(): void
    {
        $this->open(1, [], ['REMOTE_ADDR' => '41.59.1.1']);
        $this->assertNull(Visit::sole()->country);
        $this->assertNull(Visit::sole()->city);
    }

    public function test_sources(): void
    {
        foreach ([
            ['facebook', 'fb', '', self::PC], ['google', '', 'https://www.google.co.tz/', self::PC], ['facebook', '', 'https://l.facebook.com/l.php', self::PC],
            ['instagram', '', '', self::PHONE.' Instagram 300'], ['direct', '', 'https://rehospace.com/about', self::PC], ['x', '', 'https://t.co/abc', self::PC],
            ['website', '', 'https://notfacebook.com/x', self::PC], ['ours', '', 'https://pushsms.rehospace.com/', self::PC], ['whatsapp', '', 'android-app://com.whatsapp/', self::PHONE],
        ] as [$want, $via, $from, $ua]) {
            $this->assertSame($want, Visitors::source($via, $from, $ua)[0], "$via $from");
        }
    }

    public function test_leaving_a_number_marks_the_visit(): void
    {
        $this->open(1);
        $this->withServerVariables(['HTTP_USER_AGENT' => self::PHONE])->withHeader('User-Agent', self::PHONE)
            ->postJson('/lead', ['name' => 'Asha', 'phone' => '0712345678', 'message' => 'Naomba maelezo'])->assertSuccessful();
        $this->assertSame(1, Lead::count());
        $this->assertTrue(Visit::sole()->left_number);
    }

    public function test_the_report_needs_access_and_shows_the_numbers(): void
    {
        $this->get('/admin/visitors')->assertRedirect('/admin/login');
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/visitors')->assertOk()->assertSee('No visits in this period yet.');
        $this->open(1, ['via' => 'tiktok']);
        $this->travel(20)->seconds();
        $this->time(1, 15, 'whatsapp');
        $this->open(2, [], ['HTTP_USER_AGENT' => self::PC, 'HTTP_CF_IPCOUNTRY' => 'KE', 'HTTP_CF_IPCITY' => '=1+1']);

        foreach ([1, 7, 30, 90] as $d) {
            $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get("/admin/visitors?who=all&days=$d")->assertOk()->assertSee('Morogoro, Tanzania')->assertSee('TikTok')->assertSee('Kenya');
        }
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/visitors?who=all&country=KE')->assertOk()->assertDontSee('Morogoro');
        $csv = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/visitors.csv?who=all&days=7')->assertOk()->streamedContent();
        $this->assertStringContainsString('Morogoro', $csv);
        $this->assertStringContainsString("'=1+1", $csv);
        $this->assertStringNotContainsString(Visit::first()->visitor, $csv);
    }

    public function test_people_unconfirmed_visits_and_robots_are_kept_apart(): void
    {
        $cubot = 'Mozilla/5.0 (Linux; Android 12; CUBOT NOTE 20) AppleWebKit/537.36 Chrome/130.0 Mobile Safari/537.36';
        $this->open(1, [], ['HTTP_USER_AGENT' => $cubot]);          // a phone brand, not a robot
        $this->time(1, 0, '', true);
        $this->open(2);                                              // opened, nobody did anything
        $this->open(3, ['auto' => '1'], ['HTTP_USER_AGENT' => self::PC]);
        $this->get('/', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)'])->assertOk();
        $this->get('/products', ['User-Agent' => 'Mozilla/5.0 (compatible; Googlebot/2.1)']);
        $this->get('/', ['User-Agent' => 'WhatsApp/2.23']);
        $this->get('/', ['User-Agent' => 'python-requests/2.31']);

        $this->assertSame([true, false], Visit::orderBy('id')->get()->map(fn ($v) => $v->human)->all());
        $this->assertEquals(['Automated browser' => 1, 'Google' => 2, 'Scripts and scanners' => 1, 'WhatsApp' => 1], DB::table('robot_hits')->orderBy('name')->pluck('n', 'name')->all());

        $owner = fn (string $q) => $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/visitors'.$q)->assertOk();
        foreach (['' => 1, '?who=unsure' => 1, '?who=all' => 2, '?who[]=x' => 1] as $q => $n) {
            $this->assertSame($n, $owner($q)->viewData('now')->visits, $q);
        }
        $owner('')->assertViewHas('robotTotal', 5)->assertSee('Search engine');
    }

    public function test_text_numbers_from_mysql_become_numbers(): void
    {
        $this->assertSame(['visits' => 0, 'seconds' => 0, 'pages' => 0, 'avg' => 12.5],
            (array) \App\Http\Controllers\Admin\VisitorsController::numbers((object) ['visits' => 0, 'seconds' => '0.0000', 'pages' => null, 'avg' => '12.5000']));
    }

    public function test_old_visits_are_removed(): void
    {
        $this->open(1);
        $this->travel(101)->days();
        Visitors::prune();
        $this->assertSame('', Visit::sole()->visitor);
        $this->travel(12)->months();
        Visitors::prune();
        $this->assertSame([0, 0], [Visit::count(), VisitPage::count()]);
    }
}

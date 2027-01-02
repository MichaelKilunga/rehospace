<?php

namespace Tests\Feature;

use App\Models\Download;
use App\Models\Lead;
use App\Models\Release;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class DownloadsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.pushsms.key' => 'test|key', 'hub.owner_phone' => '255745814072',
            'hub.r2' => ['account_id' => 'acc', 'key' => 'AKID', 'secret' => 'SECRET', 'bucket' => 'rehospace-downloads', 'endpoint' => null],
        ]);
        Http::fake(['pushsms.rehospace.com/*' => Http::response(['status' => 'success'])]);
        Release::create(['product' => 'rehopos', 'version' => '2.4.0', 'file_key' => 'rehopos/VJS-POS-2.4.0-Setup.exe',
            'file_name' => 'RehoPOS-2.4.0-Setup.exe', 'size' => 117_000_000, 'sha256' => str_repeat('a', 64), 'current' => true]);
    }

    public function test_footer_privacy_and_terms_links_work_from_nested_pages(): void
    {
        $this->get('/download/rehopos')->assertSee('href="/privacy.html"', false)->assertSee('href="/terms.html"', false);
        $this->get('/sw/download/rehopos')->assertSee('href="/sw/privacy.html"', false);
    }

    public function test_page_asks_for_details_only_when_downloads_are_on(): void
    {
        $this->get('/sw/download/rehopos')->assertOk()->assertSee('Upakuaji unaandaliwa')->assertDontSee('name="business_name"', false);

        Setting::put('switch.downloads', '1');
        $this->get('/sw/download/rehopos?ref=rp01&p=tiktok')->assertOk()
            ->assertSee('name="business_name"', false)
            ->assertSee('name="ref" value="RP01"', false)
            ->assertSee('name="p" value="tiktok"', false);
    }

    public function test_the_phone_app_is_offered_only_when_switched_on(): void
    {
        foreach (['/download', '/sw/download', '/download/rehopos'] as $page) {
            $this->get($page)->assertOk()->assertDontSee('rehopos.com/app', false);
        }
        Setting::put('switch.rehopos_app', '1');
        foreach (['/download', '/sw/download', '/download/rehopos'] as $page) {
            $this->get($page)->assertOk()->assertSee('href="https://rehopos.com/app"', false);
        }
        $this->get('/download/pillpointone')->assertDontSee('rehopos.com/app', false);
    }

    public function test_giving_name_and_phone_creates_a_code_lead_and_sms(): void
    {
        Setting::put('switch.downloads', '1');
        Setting::put('switch.lead_followups', '1');

        $res = $this->post('/sw/download/rehopos', ['business_name' => 'Duka la Baraka', 'phone' => '0712 345 678', 'ref' => 'RP01', 'p' => 'tiktok']);

        $d = Download::sole();
        $res->assertRedirect('/sw/d/'.$d->code);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{6}$/', $d->code);
        $this->assertSame('255712345678', $d->phone);
        $this->assertSame('RP01', $d->ref);
        $this->assertSame(1, Lead::where('source', 'download')->where('ref', 'RP01')->count());
        $this->assertTrue(Lead::sole()->followup_at->isFuture());
        Http::assertSent(fn ($r) => $r['to'] === '255712345678' && str_contains($r['message'], $d->code) && $r->hasHeader('X-API-KEY', 'test|key'));
        $this->assertNotNull($d->fresh()->sms_sent_at);
    }

    public function test_same_phone_on_the_same_day_keeps_one_code(): void
    {
        Setting::put('switch.downloads', '1');
        $this->post('/download/rehopos', ['business_name' => 'Baraka', 'phone' => '0712345678']);
        $this->post('/download/rehopos', ['business_name' => 'Baraka', 'phone' => '+255 712 345 678']);

        $this->assertSame(1, Download::count());
    }

    public function test_bad_phone_is_refused_in_swahili(): void
    {
        Setting::put('switch.downloads', '1');

        $this->post('/sw/download/rehopos', ['business_name' => 'Baraka', 'phone' => '12345'])
            ->assertSessionHasErrors(['phone' => 'Namba ya simu si sahihi. Mfano: 0712 345 678.']);
        $this->assertSame(0, Download::count());
    }

    public function test_ready_page_shows_the_code_and_a_signed_link_that_redirects_to_r2(): void
    {
        Setting::put('switch.downloads', '1');
        $this->post('/download/rehopos', ['business_name' => 'Baraka', 'phone' => '0712345678']);
        $d = Download::sole();

        $html = $this->get('/d/'.$d->code)->assertOk()->assertSee($d->code)->getContent();
        preg_match('#href="([^"]*/download-file/[^"]+)"#', $html, $m);
        $this->assertNotEmpty($m, 'no signed download link on the page');

        $res = $this->get(html_entity_decode($m[1]));
        $loc = $res->headers->get('Location');
        $this->assertStringStartsWith('https://acc.r2.cloudflarestorage.com/rehospace-downloads/rehopos/VJS-POS-2.4.0-Setup.exe?', $loc);
        $this->assertStringContainsString('X-Amz-Signature=', $loc);
        $this->assertStringContainsString(rawurlencode('attachment; filename="RehoPOS-2.4.0-Setup.exe"'), $loc);
        $this->assertSame(1, $d->fresh()->fetches);
    }

    public function test_release_published_as_a_link_redirects_there_without_r2(): void
    {
        config(['hub.r2' => ['account_id' => null, 'key' => null, 'secret' => null, 'bucket' => null, 'endpoint' => null]]);
        $url = 'https://rehopos.com/downloads/abc123/VJS-POS-2.4.1-Setup.exe';
        $this->artisan('hub:release', ['product' => 'rehopos', 'version' => '2.4.1', 'file' => $url,
            '--sha256' => str_repeat('B', 64), '--size' => 117_964_800])->assertSuccessful();
        $this->assertSame('2.4.1', Release::currentFor('rehopos')->version);

        Setting::put('switch.downloads', '1');
        $this->post('/download/rehopos', ['business_name' => 'Baraka', 'phone' => '0712345678']);
        $html = $this->get('/d/'.Download::sole()->code)->assertOk()->assertSee(str_repeat('b', 64))->getContent();
        preg_match('#href="([^"]*/download-file/[^"]+)"#', $html, $m);

        $this->get(html_entity_decode($m[1]))->assertRedirect($url);
        $this->artisan('hub:release', ['product' => 'rehopos', 'version' => '2.4.2', 'file' => $url])->assertFailed();
    }

    public function test_unsigned_file_link_is_refused(): void
    {
        Setting::put('switch.downloads', '1');
        $this->post('/download/rehopos', ['business_name' => 'Baraka', 'phone' => '0712345678']);

        $this->get('/download-file/'.Download::sole()->code)->assertForbidden();
    }

    public function test_honeypot_stops_bots(): void
    {
        Setting::put('switch.downloads', '1');
        $this->post('/download/rehopos', ['business_name' => 'Bot', 'phone' => '0712345678', 'website' => 'http://spam']);

        $this->assertSame(0, Download::count());
    }
}

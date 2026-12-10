<?php

namespace Tests\Feature;

use App\Models\Download;
use App\Models\InstallEvent;
use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class InstallEventsTest extends TestCase
{
    use RefreshDatabase;

    private function send(array $body, ?string $secret = 'shh')
    {
        $raw = json_encode($body);

        return $this->call('POST', '/api/leads/install', [], [], [], [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_ACCEPT' => 'application/json',
            'HTTP_X_HUB_SIGNATURE' => hash_hmac('sha256', $raw, (string) $secret),
        ], $raw);
    }

    private function event(array $over = []): array
    {
        return array_merge([
            'event' => 'install_registered', 'product' => 'rehopos', 'machine_hash' => hash('sha256', 'machine-1'),
            'business_name' => 'Duka la Baraka', 'phone' => '0712345678', 'download_code' => 'k7p4qx', 'at' => '2026-12-18T10:00:00Z',
        ], $over);
    }

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.webhook_secret' => 'shh']);
    }

    public function test_wrong_signature_is_refused(): void
    {
        $this->send($this->event(), 'wrong')->assertStatus(401);
        $this->assertSame(0, InstallEvent::count());
    }

    public function test_install_links_to_the_download_by_code_and_is_stored_once(): void
    {
        $d = Download::create(['code' => 'K7P4QX', 'product' => 'rehopos', 'business_name' => 'Baraka', 'phone' => '255712345678', 'ref' => 'RP01']);

        $this->send($this->event())->assertOk()->assertJson(['ok' => true, 'linked_download' => 'K7P4QX']);
        $this->send($this->event())->assertOk();

        $e = InstallEvent::sole();
        $this->assertSame($d->id, $e->download_id);
        $this->assertSame('RP01', $e->ref);
        $this->assertSame('255712345678', $e->phone);
        $this->assertSame(1, Lead::where('source', 'install')->count());
    }

    public function test_without_a_code_it_links_by_phone(): void
    {
        $d = Download::create(['code' => 'ABCDEF', 'product' => 'rehopos', 'business_name' => 'Baraka', 'phone' => '255712345678']);

        $this->send($this->event(['download_code' => null]))->assertOk();

        $this->assertSame($d->id, InstallEvent::sole()->download_id);
    }

    public function test_purchase_is_a_won_lead_with_the_amount(): void
    {
        $this->send($this->event(['event' => 'licence_bought', 'offer' => 'year', 'amount_tzs' => 110000]))->assertOk();

        $lead = Lead::sole();
        $this->assertSame('won', $lead->status);
        $this->assertStringContainsString('110,000', $lead->message);
    }

    public function test_raw_machine_codes_are_rejected(): void
    {
        $this->send($this->event(['machine_hash' => 'ABC-RAW-MACHINE']))->assertStatus(422);
    }
}

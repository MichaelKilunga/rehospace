<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PangoTest extends TestCase
{
    use RefreshDatabase;

    public function test_pango_shows_only_when_switched_on(): void
    {
        foreach (['accounts', 'workspace', 'payments_campaign'] as $s) {
            Setting::put('switch.'.$s, '1');
        }
        $c = Customer::create(['phone' => '255712000001', 'name' => 'Asha', 'source' => 'signup', 'lang' => 'sw']);
        $pages = ['/sw/account', '/sw/account/workspace', '/sw/malipo-kidijitali?kwa=kodi', '/digital-payments?kwa=kodi'];
        foreach ($pages as $u) {
            $this->actingAs($c, 'customer')->get($u)->assertOk()->assertDontSee('pango.rehospace.com');
        }
        Setting::put('switch.pango', '1');
        foreach ($pages as $u) {
            $this->actingAs($c, 'customer')->get($u)->assertOk()->assertSee('pango.rehospace.com');
        }
    }

    public function test_pango_reports_its_clients(): void
    {
        Setting::put('switch.accounts', '1');
        config(['hub.webhook_secret' => 's']);
        $body = json_encode(['event' => 'account_upserted', 'product' => 'pango', 'external_ref' => '1', 'phone' => '0712000001', 'status' => 'active', 'open_url' => 'https://pango.rehospace.com/ingia', 'at' => now()->toIso8601String()]);
        $this->call('POST', '/api/customers/events', [], [], [], ['HTTP_X-Hub-Signature' => hash_hmac('sha256', $body, 's'), 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        $this->assertDatabaseHas('customer_products', ['product_key' => 'pango', 'external_ref' => '1']);
    }
}
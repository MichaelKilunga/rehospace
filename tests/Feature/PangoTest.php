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

    public function test_an_app_can_ask_for_a_sign_in_screen_every_time(): void
    {
        foreach (['accounts', 'accounts_apps'] as $s) {
            Setting::put('switch.'.$s, '1');
        }
        config(['hub.pushsms.key' => 'k']);
        $sms = '';
        \Illuminate\Support\Facades\Http::fake(function ($r) use (&$sms) {
            $sms = $r['message'];

            return \Illuminate\Support\Facades\Http::response(['ok' => 1]);
        });
        $key = \phpseclib4\Crypt\RSA::createKey(2048);
        config(['passport.private_key' => (string) $key, 'passport.public_key' => (string) $key->getPublicKey()]);
        $client = app(\Laravel\Passport\ClientRepository::class)->createAuthorizationCodeGrantClient('Pango', ['https://pango.rehospace.com/auth/rehospace/callback']);
        $url = '/oauth/authorize?'.http_build_query(['client_id' => $client->getKey(), 'redirect_uri' => 'https://pango.rehospace.com/auth/rehospace/callback', 'response_type' => 'code',
            'scope' => 'profile', 'state' => 's', 'code_challenge' => str_repeat('a', 43), 'code_challenge_method' => 'S256', 'ui_locales' => 'sw']);
        $back = 'https://pango.rehospace.com/auth/rehospace/callback?';

        // New person: straight to the phone number, the app named, and no second question afterwards.
        $this->get($url.'&confirm=1&new=1')->assertRedirect('/sw/account');
        $this->get('/sw/account')->assertSee('Fungua akaunti: Pango')->assertSee('name="phone"', false)->assertDontSee('name="email"', false);
        $this->post('/sw/account/code', ['phone' => '0712000031']);
        preg_match('/(\d{6})/', $sms, $m);
        $to = $this->post('/sw/account/code/confirm', ['code' => $m[1]])->headers->get('Location');
        $this->assertStringStartsWith($back, (string) $this->get($to)->headers->get('Location'));

        // Already signed in here: a screen all the same, every time.
        $this->get($url.'&confirm=1')->assertRedirect('/sw/account/continue');
        $this->get('/sw/account/continue')->assertOk()->assertSee('Ingia: Pango')->assertSee('+255 712 000 031')->assertSee('Endelea');
        $to = $this->post('/sw/account/continue', ['as' => 'me'])->headers->get('Location');
        $this->assertStringStartsWith($back, (string) $this->get($to)->headers->get('Location'));
        $this->get($url.'&confirm=1')->assertRedirect('/sw/account/continue');

        // Another number: signed out here, then back to the app after signing in.
        $this->post('/sw/account/continue', ['as' => 'other'])->assertRedirect('/sw/account?way=sms');
        $this->assertGuest('customer');
        $this->get('/sw/account?way=sms')->assertSee('Ingia: Pango');

        // Apps that do not ask keep working as before.
        $this->actingAs(Customer::first(), 'customer');
        $this->assertStringStartsWith($back, (string) $this->get($url)->headers->get('Location'));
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
<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Laravel\Passport\ClientRepository;
use Tests\TestCase;

class CustomerAccountsTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.webhook_secret' => 's3cret']);
        Http::fake([
            'pushsms.rehospace.com/*' => function ($r) {
                $this->sms[] = ['to' => $r['to'], 'message' => $r['message']];

                return Http::response(['status' => 'success']);
            },
        ]);
        // Signing keys for the tests only; on the server they are made there (php artisan passport:keys).
        self::$keys ??= (function () {
            $key = \phpseclib4\Crypt\RSA::createKey(2048);

            return [(string) $key, (string) $key->getPublicKey()];
        })();
        config(['passport.private_key' => self::$keys[0], 'passport.public_key' => self::$keys[1]]);
    }

    private static ?array $keys = null;

    private function on(bool $apps = false): void
    {
        Setting::put('switch.accounts', '1');
        if ($apps) {
            Setting::put('switch.accounts_apps', '1');
        }
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    private function report(array $payload)
    {
        $body = json_encode($payload + ['at' => now()->toIso8601String()]);

        return $this->call('POST', '/api/customers/events', [], [], [], [
            'HTTP_X-Hub-Signature' => hash_hmac('sha256', $body, 's3cret'), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json',
        ], $body);
    }

    private function codeFromSms(): string
    {
        preg_match('/(\d{6})/', end($this->sms)['message'], $m);

        return $m[1];
    }

    public function test_everything_is_off_until_the_owner_switches_it_on(): void
    {
        $this->get('/sw/account')->assertNotFound();
        $this->get('/oauth/authorize')->assertNotFound();
        $this->report(['event' => 'account_upserted', 'product' => 'rehopos', 'external_ref' => '1', 'phone' => '0712000001'])->assertNotFound();

        $this->on();
        $this->get('/sw/account')->assertOk()->assertSee('Barua pepe')->assertSee('Code ya SMS');
        $this->get('/oauth/authorize')->assertNotFound(); // apps have their own switch
        $this->assertContains($this->getJson('/api/account/me')->getStatusCode(), [401, 404]);
    }

    public function test_both_ways_to_sign_in_are_offered_with_email_first(): void
    {
        $this->on();
        $this->get('/sw/account')->assertOk()->assertSee('name="email"', false)->assertDontSee('name="phone"', false);
        $this->get('/sw/account?way=sms')->assertOk()->assertSee('name="phone"', false)->assertSee('Nitumie code');
        $this->get('/account')->assertOk()->assertSee('Email')->assertSee('SMS code');
        $this->get('/account?way=sms')->assertOk()->assertSee('Send me a code');
    }

    public function test_the_first_sms_sign_in_opens_an_account_and_asks_the_name(): void
    {
        $this->on();
        $this->post('/sw/account/code', ['phone' => '0712 000 001'])->assertRedirect('/sw/account/code');
        $this->assertSame('255712000001', $this->sms[0]['to']);
        $this->assertStringContainsString('Usimpe mtu yeyote', $this->sms[0]['message']);
        $this->assertSame(0, Customer::count());

        $this->post('/sw/account/code/confirm', ['code' => '000000'])->assertRedirect();
        $this->post('/sw/account/code/confirm', ['code' => $this->codeFromSms()])->assertRedirect('/sw/account');

        $c = Customer::sole();
        $this->assertSame('255712000001', $c->phone);
        $this->assertSame('signup', $c->source);
        $this->get('/sw/account')->assertOk()->assertSee('Karibu RehoSpace!')->assertSee('Ongeza jina'); // a phone number is enough

        $this->post('/sw/account/details', ['name' => 'Asha Juma', 'business_name' => 'Asha Duka', 'lang' => 'sw'])->assertRedirect('/sw/account/details');
        $this->get('/sw/account')->assertOk()->assertSee('Habari, Asha Juma')->assertSee('Bado hatujaunganisha');

        $this->post('/sw/account/signout')->assertRedirect('/sw/account');
        $this->get('/sw/account')->assertSee('Code ya SMS');
    }

    public function test_too_many_wrong_codes_end_the_try(): void
    {
        $this->on();
        $this->post('/sw/account/code', ['phone' => '0712000002']);
        $good = $this->codeFromSms();
        foreach (range(1, 4) as $i) {
            $this->post('/sw/account/code/confirm', ['code' => '111111'])->assertSessionHas('error');
        }
        $this->post('/sw/account/code/confirm', ['code' => '111111'])->assertRedirect('/sw/account?way=sms');
        $this->post('/sw/account/code/confirm', ['code' => $good])->assertRedirect('/sw/account?way=sms');
        $this->assertSame(0, Customer::count());
    }

    public function test_email_and_password_sign_in_once_a_password_is_set(): void
    {
        $this->on();
        $c = Customer::create(['phone' => '255712000003', 'name' => 'Peter', 'email' => 'peter@example.com', 'password' => 'siri-ndefu-1']);

        $this->post('/sw/account/password', ['email' => 'peter@example.com', 'password' => 'wrong-one'])->assertSessionHasErrors('email');
        $this->post('/sw/account/password', ['email' => 'PETER@example.com', 'password' => 'siri-ndefu-1'])->assertRedirect('/sw/account');
        $this->get('/sw/account')->assertSee('Habari, Peter');
        $this->assertNotNull($c->fresh()->last_login_at);
    }

    public function test_a_customer_sets_details_and_a_password(): void
    {
        $this->on();
        $c = Customer::create(['phone' => '255712000004', 'name' => 'Neema']);
        Customer::create(['phone' => '255712000005', 'name' => 'Other', 'email' => 'taken@example.com']);
        $this->actingAs($c, 'customer');

        $this->post('/sw/account/details', ['name' => 'Neema', 'email' => 'taken@example.com', 'lang' => 'sw'])->assertSessionHasErrors('email');
        $this->post('/sw/account/details', ['name' => 'Neema M', 'business_name' => 'Neema Pharmacy', 'email' => 'Neema@Example.com', 'lang' => 'en',
            'password' => 'siri-ndefu-2', 'password_confirmation' => 'siri-ndefu-2'])->assertRedirect('/sw/account/details');

        $c->refresh();
        $this->assertSame('neema@example.com', $c->email);
        $this->assertSame('Neema Pharmacy', $c->business_name);
        $this->assertTrue($c->hasPassword());
    }

    public function test_an_account_on_hold_cannot_sign_in(): void
    {
        $this->on();
        Customer::create(['phone' => '255712000006', 'name' => 'Held', 'blocked' => true, 'email' => 'held@example.com', 'password' => 'siri-ndefu-3']);
        $this->post('/sw/account/code', ['phone' => '0712000006'])->assertSessionHasErrors('phone');
        $this->assertSame([], $this->sms);
        $this->post('/sw/account/password', ['email' => 'held@example.com', 'password' => 'siri-ndefu-3'])->assertSessionHasErrors('email');
    }

    public function test_sign_in_with_rehospace_round_trip(): void
    {
        $this->on(apps: true);
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('RehoPOS', ['https://pos.example.com/auth/rehospace/callback']);
        $verifier = Str::random(64);
        $query = http_build_query([
            'client_id' => $client->getKey(), 'redirect_uri' => 'https://pos.example.com/auth/rehospace/callback', 'response_type' => 'code',
            'scope' => 'profile products', 'state' => 'st4te', 'code_challenge_method' => 'S256',
            'code_challenge' => strtr(rtrim(base64_encode(hash('sha256', $verifier, true)), '='), '+/', '-_'),
        ]);

        // Signed out: the app's visitor lands on our sign-in page (Swahili), signs in, and goes straight back.
        $this->get('/oauth/authorize?'.$query)->assertRedirect('/sw/account');
        $this->get('/sw/account?way=sms')->assertSee('urudi kwenye mfumo wako');
        $this->post('/sw/account/code', ['phone' => '0712000007']);
        $back = $this->post('/sw/account/code/confirm', ['code' => $this->codeFromSms()])->assertRedirect()->headers->get('Location'); // straight back, no name needed
        $this->assertStringContainsString('/oauth/authorize?', $back);

        $callback = $this->get($back)->assertRedirect()->headers->get('Location');
        $this->assertStringStartsWith('https://pos.example.com/auth/rehospace/callback?', $callback);
        parse_str(parse_url($callback, PHP_URL_QUERY), $cb);
        $this->assertSame('st4te', $cb['state']);

        $token = $this->post('/oauth/token', [
            'grant_type' => 'authorization_code', 'client_id' => $client->getKey(), 'client_secret' => $client->plainSecret,
            'redirect_uri' => 'https://pos.example.com/auth/rehospace/callback', 'code' => $cb['code'], 'code_verifier' => $verifier,
        ])->assertOk()->json();
        $this->assertNotEmpty($token['access_token']);
        $this->assertNotEmpty($token['refresh_token']);

        $c = Customer::sole();
        $c->products()->create(['product_key' => 'rehopos', 'external_ref' => '42', 'label' => 'Juma Shop', 'status' => 'active']);

        app('auth')->forgetGuards();
        $me = $this->withHeader('Authorization', 'Bearer '.$token['access_token'])->getJson('/api/account/me')->assertOk()->json();
        $this->assertSame('255712000007', $me['customer']['phone']);
        $this->assertNull($me['customer']['name']); // signed in with the phone only: the app asks for more if it needs it
        $this->assertSame('42', $me['products'][0]['external_ref']);
        $this->assertArrayNotHasKey('password', $me['customer']);

        // Held: the app loses access at once.
        $this->withSession($this->owner())->post("/admin/customers/{$c->id}/hold")->assertRedirect();
        app('auth')->forgetGuards();
        $this->withHeader('Authorization', 'Bearer '.$token['access_token'])->getJson('/api/account/me')->assertUnauthorized();
    }

    public function test_an_unknown_redirect_address_is_refused(): void
    {
        $this->on(apps: true);
        $client = app(ClientRepository::class)->createAuthorizationCodeGrantClient('RehoPOS', ['https://pos.example.com/cb']);
        $this->actingAs(Customer::create(['phone' => '255712000008', 'name' => 'X']), 'customer');
        $r = $this->get('/oauth/authorize?'.http_build_query(['client_id' => $client->getKey(), 'redirect_uri' => 'https://evil.example.com/cb', 'response_type' => 'code', 'state' => 's']));
        $this->assertFalse(str_starts_with((string) $r->headers->get('Location'), 'https://evil.example.com'));
        $this->assertContains($r->getStatusCode(), [400, 401]);
    }

    public function test_apps_report_their_owners_and_link_them_by_phone(): void
    {
        $this->on();
        $this->call('POST', '/api/customers/events', [], [], [], ['HTTP_X-Hub-Signature' => 'bad', 'CONTENT_TYPE' => 'application/json'], '{}')->assertUnauthorized();

        $this->report(['event' => 'account_upserted', 'product' => 'rehopos', 'external_ref' => 'shop-9', 'phone' => '+255 712 000 010',
            'name' => 'Mama Neema', 'business_name' => 'Neema Store', 'email' => 'neema@example.com', 'label' => 'Neema Store Mbezi',
            'plan' => 'Biashara', 'status' => 'active', 'expires_at' => '2027-01-31', 'open_url' => 'https://rehopos.com/login'])->assertOk();
        $c = Customer::sole();
        $this->assertSame('app', $c->source);
        $this->assertSame('Mama Neema', $c->name);
        $this->assertSame('neema@example.com', $c->email);
        $this->assertSame('Neema Store Mbezi', $c->products()->sole()->label);

        // A second product with the same phone joins the same account; the name the customer typed is kept.
        $c->update(['name' => 'Neema Mushi']);
        $this->report(['event' => 'account_upserted', 'product' => 'pushsms', 'external_ref' => 'u-77', 'phone' => '0712000010', 'name' => 'NEEMA'])->assertOk();
        $this->assertSame(1, Customer::count());
        $this->assertSame('Neema Mushi', $c->fresh()->name);
        $this->assertSame(2, $c->products()->count());

        // Updates change the same row; an older report changes nothing; javascript: links are refused.
        $this->report(['event' => 'account_upserted', 'product' => 'rehopos', 'external_ref' => 'shop-9', 'phone' => '0712000010', 'status' => 'expired'])->assertOk();
        $this->assertSame('expired', CustomerProduct::where('external_ref', 'shop-9')->value('status'));
        $old = json_encode(['event' => 'account_upserted', 'product' => 'rehopos', 'external_ref' => 'shop-9', 'phone' => '0712000010', 'status' => 'active', 'at' => now()->subDay()->toIso8601String()]);
        $this->call('POST', '/api/customers/events', [], [], [], ['HTTP_X-Hub-Signature' => hash_hmac('sha256', $old, 's3cret'), 'CONTENT_TYPE' => 'application/json'], $old)->assertJson(['stale' => true]);
        $this->assertSame('expired', CustomerProduct::where('external_ref', 'shop-9')->value('status'));
        $this->report(['event' => 'account_upserted', 'product' => 'rehopos', 'external_ref' => 'shop-9', 'open_url' => 'javascript:alert(1)'])->assertStatus(422);

        // Closed in the app: kept, marked cancelled.
        $this->report(['event' => 'account_removed', 'product' => 'pushsms', 'external_ref' => 'u-77'])->assertOk();
        $this->assertSame('cancelled', CustomerProduct::where('external_ref', 'u-77')->value('status'));
        $this->assertSame(2, CustomerProduct::count());
    }

    public function test_a_staff_link_is_not_moved_by_a_report(): void
    {
        $this->on();
        $a = Customer::create(['phone' => '255712000011', 'name' => 'Owner A']);
        $this->withSession($this->owner())->post("/admin/customers/{$a->id}/links", ['product_key' => 'pillpointone', 'external_ref' => 'ph-5', 'status' => 'active'])->assertRedirect();

        $this->report(['event' => 'account_upserted', 'product' => 'pillpointone', 'external_ref' => 'ph-5', 'phone' => '0712000099', 'plan' => 'Pro'])->assertOk();
        $link = CustomerProduct::sole();
        $this->assertSame($a->id, $link->customer_id);
        $this->assertSame('Pro', $link->plan);
    }

    public function test_staff_need_the_customers_area(): void
    {
        $c = Customer::create(['phone' => '255712000012', 'name' => 'Rehema', 'notes' => 'Pays on Fridays']);
        Setting::put('switch.staff_access', '1');
        $none = Role::create(['name' => 'Posts only', 'permissions' => ['posts' => 'edit']]);
        $view = Role::create(['name' => 'Support', 'permissions' => ['customers' => 'view']]);
        $u1 = User::create(['name' => 'A', 'email' => 'a@example.com', 'password' => 'x-password-1', 'role_id' => $none->id, 'active' => true]);
        $u2 = User::create(['name' => 'B', 'email' => 'b@example.com', 'password' => 'x-password-2', 'role_id' => $view->id, 'active' => true]);

        $this->actingAs($u1)->withSession(['staff_id' => $u1->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0])->get('/admin/customers')->assertForbidden();

        $this->actingAs($u2)->withSession(['staff_id' => $u2->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0])->get('/admin/customers')->assertOk()->assertSee('Rehema');
        $this->get("/admin/customers/{$c->id}")->assertOk()->assertSee('Pays on Fridays')->assertDontSee('Put on hold');
        $this->post("/admin/customers/{$c->id}/hold")->assertForbidden();
    }

    public function test_the_owner_adds_and_links_a_customer(): void
    {
        $this->withSession($this->owner())->get('/admin/customers')->assertOk()->assertSee('switch is <strong>OFF</strong>', false);
        $this->post('/admin/customers', ['phone' => '0712 000 013', 'name' => 'Baraka'])->assertRedirect();
        $c = Customer::sole();
        $this->assertSame('staff', $c->source);
        $this->post('/admin/customers', ['phone' => '255712000013'])->assertRedirect("/admin/customers/{$c->id}");
        $this->assertSame(1, Customer::count());

        $this->post("/admin/customers/{$c->id}/links", ['product_key' => 'rehopos_offline', 'external_ref' => 'LIC-1', 'status' => 'active', 'open_url' => 'http://insecure.example.com'])->assertSessionHasErrors('open_url');
        $this->post("/admin/customers/{$c->id}/links", ['product_key' => 'rehopos_offline', 'external_ref' => 'LIC-1', 'status' => 'active', 'expires_at' => '2027-03-01'])->assertRedirect();
        $this->get("/admin/customers/{$c->id}")->assertOk()->assertSee('RehoPOS (offline)')->assertSee('01 Mar 2027');

        $other = Customer::create(['phone' => '255712000014']);
        $this->post("/admin/customers/{$other->id}/links", ['product_key' => 'rehopos_offline', 'external_ref' => 'LIC-1', 'status' => 'active'])->assertSessionHas('error');

        $link = CustomerProduct::sole();
        $this->post("/admin/customers/{$other->id}/links/{$link->id}/delete")->assertNotFound();
        $this->post("/admin/customers/{$c->id}/links/{$link->id}/delete")->assertRedirect();
        $this->assertSame(0, CustomerProduct::count());
    }

    public function test_the_menu_button_is_the_door_to_the_account(): void
    {
        Setting::put('switch.subscribers', '1');
        $this->get('/sw')->assertSee('href="/sw/familia" class="btn btn-sm nav-login"', false);

        $this->on();
        $this->get('/sw')->assertSee('href="/sw/account" class="btn btn-sm nav-login"', false)->assertSee('Ingia');
        $this->get('/sw/familia')->assertSee('Fungua akaunti yangu');

        $this->actingAs(Customer::create(['phone' => '255712000020', 'name' => 'Zawadi']), 'customer');
        $this->get('/sw')->assertSee('Akaunti yangu');
        $this->get('/sw/account')->assertSee('href="/sw/familia"', false)->assertSee('Maktaba na malipo')->assertSee('class="acc-tabs"', false);
    }

    public function test_one_sign_in_for_the_account_and_familia(): void
    {
        Setting::put('switch.subscribers', '1');
        $this->on();

        // Account first: Familia is signed in too, without joining the SMS list.
        $this->post('/sw/account/code', ['phone' => '0712000030']);
        $this->post('/sw/account/code/confirm', ['code' => $this->codeFromSms()]);

        $member = \App\Models\Subscriber::sole();
        $this->assertSame('255712000030', $member->phone);
        $this->assertFalse($member->sms_ok);
        $this->assertSame($member->id, session('member_id'));

        // Signing out of one signs out of both.
        $this->post('/sw/familia/signout');
        $this->get('/sw/account')->assertSee('Code ya SMS');

        // Familia first: the RehoSpace account is signed in too.
        $this->post('/sw/familia/signin', ['phone' => '0712000031']);
        $this->post('/sw/familia/signin/confirm', ['code' => $this->codeFromSms()]);
        $this->assertTrue(\Illuminate\Support\Facades\Auth::guard('customer')->check());
        $this->assertSame(1, Customer::where('phone', '255712000031')->count());
        $this->post('/sw/account/signout');
        $this->assertNull(session('member_id'));
    }

    public function test_the_account_page_shows_renew_computers_more_and_can_hide_more(): void
    {
        $this->on();
        $c = Customer::create(['phone' => '255712000040', 'name' => 'Musa']);
        $c->products()->create(['product_key' => 'rehopos', 'external_ref' => '5', 'label' => 'Musa Shop', 'status' => 'active',
            'expires_at' => now()->addDays(3), 'open_url' => 'https://rehopos.com/auth/rehospace', 'meta' => ['shops' => 2]]);
        $c->products()->create(['product_key' => 'rehopos_offline', 'external_ref' => 'licence-9', 'status' => 'active', 'meta' => ['computers' => 3]]);
        $this->actingAs($c, 'customer');

        $this->get('/sw/account')->assertOk()->assertSee('Lipia')->assertSee('Kompyuta 3')->assertSee('Maduka 2')
            ->assertSee('Zaidi kutoka RehoSpace')->assertSee('PillPointOne')->assertDontSee('rehopos.com/register');

        $this->post('/sw/account/more')->assertRedirect('/sw/account');
        $this->get('/sw/account')->assertDontSee('Zaidi kutoka RehoSpace');
        $this->get('/sw/account/details')->assertSee('Onyesha tena');
        $this->post('/sw/account/more?show=1');
        $this->assertFalse($c->fresh()->hide_more);
    }

    public function test_expiry_reminders_go_once_and_only_when_switched_on(): void
    {
        $this->on();
        $c = Customer::create(['phone' => '255712000041', 'name' => 'Amina', 'lang' => 'sw']);
        $p = $c->products()->create(['product_key' => 'pillpointone', 'external_ref' => 'ph-1', 'label' => 'Amina Pharmacy', 'status' => 'active',
            'expires_at' => now('Africa/Dar_es_Salaam')->addDays(7)->setTime(12, 0)->utc()]);
        $off = Customer::create(['phone' => '255712000042', 'reminders_off' => true]);
        $off->products()->create(['product_key' => 'rehopos', 'external_ref' => '9', 'status' => 'active', 'expires_at' => now()->addDays(7)]);

        $this->artisan('hub:account-reminders')->assertSuccessful();
        $this->assertSame([], $this->sms); // switch off

        Setting::put('switch.account_reminders', '1');
        $this->artisan('hub:account-reminders')->assertSuccessful();
        $this->artisan('hub:account-reminders')->assertSuccessful();
        $this->assertCount(1, $this->sms);
        $this->assertSame('255712000041', $this->sms[0]['to']);
        $this->assertStringContainsString('PillPointOne (Amina Pharmacy) kinaisha', $this->sms[0]['message']);
        $this->assertStringContainsString('/sw/account', $this->sms[0]['message']);
        $this->assertNotNull($p->fresh()->reminded_key);
    }
}

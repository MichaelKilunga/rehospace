<?php

namespace Tests\Feature;

use App\Models\AgentSale;
use App\Models\Bundle;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\Earning;
use App\Models\HubAgent;
use App\Models\Lead;
use App\Models\Offer;
use App\Models\OfferContact;
use App\Models\Referral;
use App\Models\Setting;
use App\Services\AgentSales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CrossSellingTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.webhook_secret' => 's3cret']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            $this->sms[] = ['to' => $r['to'], 'message' => $r['message']];

            return Http::response(['status' => 'success']);
        }]);
        Setting::put('switch.accounts', '1');
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    private function shop(string $phone = '255712000001', array $meta = ['receipts_month' => 80]): Customer
    {
        $c = Customer::create(['phone' => $phone, 'name' => 'Asha']);
        CustomerProduct::create(['customer_id' => $c->id, 'product_key' => 'rehopos', 'external_ref' => $phone, 'status' => 'active', 'meta' => $meta, 'linked_by' => 'app']);

        return $c;
    }

    private function offer(array $more = []): Offer
    {
        return Offer::create($more + ['name' => 'POS to SMS', 'product_key' => 'pushsms', 'has' => ['rehopos'], 'meta_key' => 'receipts_month', 'meta_min' => 50,
            'headline_sw' => 'Tuma SMS kwa wateja wako', 'body_sw' => 'Kwa jina la duka lako.', 'sms_sw' => 'Ofa: SMS kwa wateja wako.', 'active' => true]);
    }

    private function signed(string $url, array $payload)
    {
        $body = json_encode($payload);

        return $this->call('POST', $url, [], [], [], ['HTTP_X-Hub-Signature' => hash_hmac('sha256', $body, 's3cret'), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    public function test_rules_match_only_who_they_should(): void
    {
        $o = $this->offer();
        $busy = $this->shop();
        $quiet = $this->shop('255712000002', ['receipts_month' => 10]);
        $has = $this->shop('255712000003');
        CustomerProduct::create(['customer_id' => $has->id, 'product_key' => 'pushsms', 'external_ref' => 'x', 'linked_by' => 'app']);

        $this->assertSame([$busy->id], $o->audience()->pluck('id')->all());
        $this->assertFalse($o->matches($quiet->products));
    }

    public function test_suggestions_show_only_when_on_open_with_one_tap_and_can_be_hidden(): void
    {
        $o = $this->offer(['product_key' => 'rehopos', 'has' => [], 'meta_key' => null, 'meta_min' => null, 'headline_sw' => 'Jaribu RehoPOS']);
        $c = Customer::create(['phone' => '255712000009']);
        $this->actingAs($c, 'customer');

        $this->get('/sw/account')->assertOk()->assertDontSee('Jaribu RehoPOS');
        Setting::put('switch.offers', '1');
        $this->get('/sw/account')->assertSee('Jaribu RehoPOS')->assertSee('Jaribu bure siku 7');

        $this->post("/sw/account/offers/{$o->id}/go")->assertRedirect('https://rehopos.com/auth/rehospace');
        $this->assertSame(1, OfferContact::where('channel', 'tap')->count());

        $this->post("/sw/account/offers/{$o->id}/hide")->assertRedirect('/sw/account');
        $this->get('/sw/account')->assertDontSee('Jaribu RehoPOS');
    }

    public function test_apps_get_the_same_suggestions_and_hiding_there_hides_everywhere(): void
    {
        Setting::put('switch.offers', '1');
        $o = $this->offer();
        $this->shop();
        $this->signed('/api/offers', ['phone' => '0712000001'])->assertOk()->assertJsonPath('offers.0.id', $o->id)->assertJsonPath('offers.0.product', 'pushsms');
        $this->call('POST', '/api/offers', [], [], [], ['CONTENT_TYPE' => 'application/json'], '{"phone":"0712000001"}')->assertStatus(401);
        $this->signed('/api/offers/hide', ['phone' => '0712000001', 'offer_id' => $o->id])->assertOk();
        $this->signed('/api/offers', ['phone' => '0712000001'])->assertOk()->assertJsonCount(0, 'offers');
    }

    public function test_offer_sms_has_a_stop_link_skips_those_who_stopped_and_goes_once(): void
    {
        $o = $this->offer();
        $a = $this->shop();
        $b = $this->shop('255712000002');
        $b->update(['offers_sms_off' => true]);

        $this->withSession($this->owner())->post("/admin/offers/{$o->id}/sms")->assertForbidden();
        Setting::put('switch.offer_sms', '1');
        $this->withSession($this->owner())->post("/admin/offers/{$o->id}/sms")->assertRedirect();
        $this->withSession($this->owner())->post("/admin/offers/{$o->id}/sms")->assertRedirect();

        $this->assertCount(1, $this->sms);
        $this->assertSame('255712000001', $this->sms[0]['to']);
        preg_match('#/stop/([A-Za-z0-9]{10})#', $this->sms[0]['message'], $m);
        $this->get('/stop/'.$m[1])->assertOk()->assertSee('Hutapokea tena');
        $this->assertTrue($a->fresh()->offers_sms_off);
    }

    public function test_bundles_put_the_customer_on_the_call_list(): void
    {
        Setting::put('switch.bundles', '1');
        $x = Bundle::create(['name_sw' => 'Duka Kamili', 'products' => ['rehopos', 'pushsms'], 'discount_percent' => 15, 'active' => true]);
        $c = $this->shop();
        $this->actingAs($c, 'customer');
        $this->get('/sw/account')->assertSee('Duka Kamili')->assertSee('Punguzo 15%');
        $this->post("/sw/account/bundles/{$x->id}")->assertRedirect('/sw/account');
        $this->post("/sw/account/bundles/{$x->id}");
        $this->assertSame(1, Lead::where('phone', '255712000001')->count());
    }

    public function test_a_referral_earns_sms_when_the_new_business_pays(): void
    {
        Setting::put('switch.account_referrals', '1');
        Setting::put('referrals.credits', '200');
        $by = $this->shop();
        $code = $by->refCode();

        $this->get('/sw/account?ref='.$code)->assertOk();
        $this->post('/sw/account/code', ['phone' => '0713 000 111']);
        preg_match('/(\d{6})/', end($this->sms)['message'], $m);
        $this->post('/sw/account/code/confirm', ['code' => $m[1]])->assertRedirect();
        $new = Customer::where('phone', '255713000111')->sole();
        $this->assertSame('waiting', Referral::sole()->status);

        $this->signed('/api/customers/events', ['event' => 'account_upserted', 'product' => 'pushsms', 'external_ref' => '9', 'phone' => '255713000111',
            'status' => 'active', 'at' => now()->toIso8601String()])->assertOk();
        $r = Referral::sole();
        $this->assertSame(['earned', 200], [$r->status, $r->credits]);
        $this->assertSame($new->id, $r->referred_id);

        $this->withSession($this->owner())->post("/admin/referrals/{$r->id}/given")->assertRedirect();
        $this->assertSame('given', $r->fresh()->status);
        $this->assertStringContainsString('SMS 200', end($this->sms)['message']);
    }

    public function test_agents_earn_the_lower_cross_sale_rate(): void
    {
        Setting::put('agents.mode', 'flat');
        Setting::put('agents.flat', '20');
        $s = \App\Models\Subscriber::create(['name' => 'Wakala', 'phone' => '255788000001', 'topics' => [], 'confirmed_at' => now()]);
        $agent = HubAgent::create(['subscriber_id' => $s->id, 'code' => 'RSABC23', 'status' => 'active']);
        $this->shop();

        app(AgentSales::class)->paid($agent, ['product' => 'pushsms', 'reference' => 'p1', 'customer' => '1', 'phone' => '255712000001', 'amount' => 100000, 'at' => now()]);
        $this->assertSame(20000, (int) Earning::sole()->amount_tzs);

        Setting::put('agents.cross', '5');
        app(AgentSales::class)->paid($agent, ['product' => 'pushsms', 'reference' => 'p2', 'customer' => '1', 'phone' => '255712000001', 'amount' => 100000, 'at' => now()]);
        app(AgentSales::class)->paid($agent, ['product' => 'rehopos', 'reference' => 'p3', 'customer' => '2', 'phone' => '255799000000', 'amount' => 100000, 'at' => now()]);
        $this->assertSame([20000, 5000, 20000], Earning::orderBy('id')->pluck('amount_tzs')->map(fn ($v) => (int) $v)->all());
        $this->assertSame('cross', Earning::orderBy('id')->skip(1)->first()->mode);
    }

    public function test_the_admin_pages_open(): void
    {
        $o = $this->offer();
        $this->shop();
        $this->withSession($this->owner())->get('/admin/offers')->assertOk()->assertSee('POS to SMS')->assertSee('matches 1');
        $this->withSession($this->owner())->get("/admin/offers/{$o->id}")->assertOk()->assertSee('Asha');
        $this->withSession($this->owner())->post('/admin/bundles', ['name_sw' => 'Pamoja', 'products' => ['rehopos', 'pushsms'], 'discount_percent' => 10, 'active' => 1])->assertRedirect();
        $this->assertSame(1, Bundle::count());
    }
}

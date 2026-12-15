<?php

namespace Tests\Feature;

use App\Models\ClientOrder;
use App\Models\ClientPayment;
use App\Models\Earning;
use App\Models\HubAgent;
use App\Models\Kit;
use App\Models\Lead;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\ClientOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ClientOrdersTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private array $pushes = [];

    private array $remote = ['status' => 'pending'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072', 'services.snippe.api_key' => 'sk_test', 'services.snippe.base_url' => 'https://api.snippe.test']);
        Http::fake([
            'pushsms.rehospace.com/*' => function ($r) {
                $this->sms[] = ['to' => $r['to'], 'message' => $r['message']];

                return Http::response(['status' => 'success']);
            },
            'api.snippe.test/*' => function ($r) {
                if ($r->method() === 'POST') {
                    $this->pushes[] = $r->data();

                    return Http::response(['status' => 'success', 'data' => ['reference' => 'SNP'.count($this->pushes), 'status' => 'pending']]);
                }

                return Http::response(['status' => 'success', 'data' => $this->remote]);
            },
            '*' => Http::response('ok'),
        ]);
        foreach (['client_orders', 'kits', 'agents'] as $s) {
            Setting::put('switch.'.$s, '1');
        }
    }

    private function owner(): self
    {
        return $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function order(array $over = []): ClientOrder
    {
        return ClientOrder::create($over + ['kind' => 'setup', 'title' => 'Kufunga RehoPOS', 'client_name' => 'Asha Juma', 'phone' => '255712000001', 'lang' => 'sw', 'amount_tzs' => 100000, 'status' => 'sent', 'pay_token' => Str::random(32)]);
    }

    private function agent(string $phone = '255712000009'): HubAgent
    {
        $s = Subscriber::create(['phone' => $phone, 'name' => 'Juma Wakala', 'lang' => 'sw', 'topics' => [], 'sms_ok' => false, 'confirmed_at' => now(), 'source' => 'agent']);

        return HubAgent::create(['subscriber_id' => $s->id, 'code' => HubAgent::newCode(), 'status' => 'active']);
    }

    private function asMember(HubAgent $a): self
    {
        return $this->withSession(['member_id' => $a->subscriber_id, 'member_since' => time()]);
    }

    public function test_everything_is_hidden_while_the_switches_are_off(): void
    {
        $o = $this->order();
        $a = $this->agent();
        foreach (['client_orders', 'kits', 'agents'] as $s) {
            Setting::put('switch.'.$s, '0');
        }
        foreach (['/sw/order/'.$o->pay_token, '/sw/kits', '/sw/agent', '/a/'.$a->code] as $u) {
            $this->get($u)->assertNotFound();
        }
    }

    public function test_staff_make_an_order_send_the_link_and_the_client_pays_once(): void
    {
        $kit = Kit::create(['title_sw' => 'Seti ya duka', 'title_en' => 'Shop set', 'price_tzs' => 900000, 'stock' => 3, 'active' => true]);
        $this->owner()->post('/admin/orders', ['kind' => 'kit', 'title' => 'Seti ya duka', 'client_name' => 'Asha Juma', 'phone' => '0712000001', 'lang' => 'sw', 'amount_tzs' => 900000, 'kit_id' => $kit->id])->assertRedirect();
        $o = ClientOrder::sole();
        $this->get('/sw/order/'.$o->pay_token)->assertNotFound();   // a draft is not open yet
        $this->post("/admin/orders/{$o->id}/act", ['do' => 'send'])->assertSessionHas('status');
        $this->assertStringContainsString('/sw/order/'.$o->pay_token, $this->sms[0]['message']);

        $this->flushSession();
        $this->get('/sw/order/'.$o->pay_token)->assertOk()->assertSee('900,000');
        $this->post('/sw/order/'.$o->pay_token, ['phone' => '0712000001'])->assertRedirect();
        $pay = ClientPayment::sole();
        $this->assertSame(900000, $this->pushes[0]['details']['amount']);
        $this->remote = ['status' => 'completed', 'amount' => ['value' => 900000, 'currency' => 'TZS']];
        $this->post('/webhooks/snippe', ['data' => ['reference' => 'SNP1', 'metadata' => ['payment_reference' => $pay->reference]]])->assertOk();
        $this->getJson('/order/'.$o->pay_token.'/status')->assertJson(['status' => 'completed', 'paid' => true]);
        $this->assertSame('paid', $o->fresh()->status);
        $this->assertSame(2, $kit->fresh()->stock);
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m['message'], $pay->reference) && $m['to'] === '255712000001'));
        $this->get('/sw/order/'.$o->pay_token)->assertOk()->assertSee($pay->reference);
        $this->post('/sw/order/'.$o->pay_token, ['phone' => '0712000001']);
        $this->assertSame(1, ClientPayment::count(), 'A paid order cannot be paid again');
    }

    public function test_a_smaller_amount_is_not_accepted_and_a_second_payment_alerts_the_owner(): void
    {
        $svc = app(ClientOrders::class);
        $o = $this->order();
        $p = $svc->checkout($o, '255712000001');
        $this->remote = ['status' => 'completed', 'amount' => 500];
        $this->assertSame('amount_mismatch', $svc->sync($p));
        $this->assertSame('sent', $o->fresh()->status);

        $a = $svc->checkout($o->fresh(), '255712000001');
        $b = $svc->checkout($o->fresh(), '255712000001');
        $this->remote = ['status' => 'completed', 'amount' => 100000];
        $svc->sync($a);
        $svc->sync($b);
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m['message'], 'paid AGAIN')));
    }

    public function test_agent_commission_follows_the_rate_of_the_day_and_is_paid_out_once(): void
    {
        $agent = $this->agent();
        $this->owner()->post('/admin/agents/rates', ['mode' => 'flat', 'flat' => 10])->assertRedirect();
        $o = $this->order(['hub_agent_id' => $agent->id]);
        $this->post("/admin/orders/{$o->id}/act", ['do' => 'hand', 'note' => 'Cash'])->assertSessionHas('status');
        $this->post('/admin/agents/rates', ['mode' => 'per_kind', 'flat' => 10, 'rate' => ['support' => 20, 'setup' => 0]]);
        app(ClientOrders::class)->payByHand($this->order(['kind' => 'support', 'hub_agent_id' => $agent->id]), 'Cash');
        app(ClientOrders::class)->payByHand($this->order(['hub_agent_id' => $agent->id]), 'Cash');   // setup: 0%
        $this->assertSame([10000, 20000], Earning::orderBy('id')->pluck('amount_tzs')->all());

        $this->post('/admin/payouts/agent/'.$agent->id, ['note' => 'M-Pesa', 'total' => 10000])->assertSessionHas('error');
        $this->post('/admin/payouts/agent/'.$agent->id, ['note' => 'M-Pesa X1', 'total' => 30000])->assertSessionHas('status');
        $this->assertSame(0, Earning::where('status', 'owed')->count());
        $this->get('/admin/agents/'.$agent->id)->assertOk()->assertSee('M-Pesa X1');
        $this->get('/admin/agents')->assertOk();

        $this->flushSession();
        $this->asMember($agent)->get('/sw/agent')->assertOk()->assertSee($agent->code)->assertSee('30,000');
    }

    public function test_refund_drops_what_is_still_owed(): void
    {
        Setting::put('agents.flat', '10');
        $o = $this->order(['hub_agent_id' => $this->agent()->id]);
        app(ClientOrders::class)->payByHand($o, 'Cash');
        $this->owner()->post("/admin/orders/{$o->id}/act", ['do' => 'refund'])->assertSessionHas('status');
        $this->assertSame('void', Earning::sole()->status);
        $this->assertSame('refunded', $o->fresh()->status);
    }

    public function test_approving_an_agent_and_the_clients_they_bring(): void
    {
        $lead = Lead::create(['source' => 'agent', 'name' => 'Neema', 'phone' => '255712000005', 'business' => 'Dodoma']);
        $this->owner()->post('/admin/agents', ['name' => 'Neema', 'phone' => '255712000005', 'area' => 'Dodoma', 'lead_id' => $lead->id])->assertRedirect();
        $a = HubAgent::sole();
        $this->assertStringContainsString($a->code, $this->sms[0]['message']);
        $this->assertSame('won', $lead->fresh()->status);
        $this->post('/admin/agents', ['name' => 'Neema', 'phone' => '0712000005'])->assertSessionHasErrors('phone');

        $this->flushSession();
        $this->get('/a/'.strtolower($a->code))->assertRedirect('/sw/products')->assertCookie(HubAgent::COOKIE, $a->code);
        $this->withCookie(HubAgent::COOKIE, $a->code)->post('/lead', ['source' => 'kit', 'phone' => '0713000001', 'message' => 'Nataka printer', 'lang' => 'sw'])->assertRedirect();
        $this->assertSame($a->id, (int) Lead::where('phone', '255713000001')->value('hub_agent_id'));

        $client = ['name' => 'Duka la Ali', 'phone' => '0713000002', 'need' => 'RehoPOS'];
        $this->asMember($a)->post('/sw/agent/client', $client)->assertSessionHas('status');
        $other = $this->agent('255712000077');
        $this->asMember($other)->post('/sw/agent/client', $client)->assertSessionHasErrors('phone');
        $other->update(['status' => 'suspended']);
        $this->post('/sw/agent/client', ['phone' => '0713000003'] + $client)->assertForbidden();
        $this->assertSame(1, Lead::where('source', 'agent-client')->count());

        $this->owner()->get('/admin/orders/new?lead='.Lead::where('source', 'agent-client')->value('id'))->assertOk()->assertSee('Duka la Ali')->assertSee($a->code);
    }

    public function test_support_contract_renews_two_weeks_before_and_loses_no_days(): void
    {
        $this->travelTo('2027-01-10 08:00:00');
        $o = $this->order(['kind' => 'support', 'renew_months' => 12]);
        app(ClientOrders::class)->payByHand($o, 'Cash');
        $this->assertSame('2028-01-10', $o->fresh()->renews_on->toDateString());
        $this->travelTo('2027-12-20 08:00:00');
        $this->artisan('hub:order-renewals');
        $this->assertSame(1, ClientOrder::count(), 'Too early');
        $this->travelTo('2027-12-28 08:00:00');
        $this->artisan('hub:order-renewals');
        $this->artisan('hub:order-renewals');
        $this->assertSame(2, ClientOrder::count());
        $next = ClientOrder::latest('id')->first();
        $this->assertSame('sent', $next->status);
        app(ClientOrders::class)->payByHand($next, 'Cash');
        $this->assertSame('2029-01-10', $next->fresh()->renews_on->toDateString());
    }

    public function test_kits_page_never_shows_prices_and_pages_open_in_the_admin(): void
    {
        $this->owner()->post('/admin/orders/kits', ['title_sw' => 'Seti ya duka', 'title_en' => 'Shop set', 'body_sw' => "Printer\nScanner", 'price_tzs' => 987654, 'active' => '1', 'stock' => '', 'sort' => ''])->assertRedirect();
        $this->post('/admin/orders/kits/'.Kit::sole()->id, ['title_sw' => 'Seti ya duka', 'title_en' => 'Shop set', 'body_sw' => "Printer\nScanner", 'price_tzs' => 987654, 'active' => '1'])->assertRedirect();
        $this->assertSame(1, Kit::count());
        $this->get('/sw/kits')->assertOk()->assertSee('Scanner')->assertDontSee('987');
        $o = $this->order();
        $this->get('/admin/orders')->assertOk()->assertSee('987,654');
        $this->get('/admin/orders/'.$o->id)->assertOk()->assertSee($o->pay_token);
        $this->get("/admin/orders/{$o->id}/edit")->assertRedirect();
        $this->post("/admin/orders/{$o->id}/act", ['do' => 'draft']);
        $this->get("/admin/orders/{$o->id}/edit")->assertOk();
        $this->post("/admin/orders/{$o->id}/act", ['do' => 'deliver'])->assertSessionHas('error');
    }

    public function test_staff_levels(): void
    {
        $o = $this->order();
        $role = Role::create(['name' => 'Sales', 'permissions' => ['orders' => 'edit', 'agents' => 'view']]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'S', 'email' => 's@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);
        $this->get('/admin/orders')->assertOk();
        $this->post("/admin/orders/{$o->id}/act", ['do' => 'hand', 'note' => 'Cash'])->assertSessionHas('status');
        $this->post("/admin/orders/{$o->id}/act", ['do' => 'refund'])->assertForbidden();
        $this->get('/admin/agents')->assertOk()->assertDontSee('Save commission');
        $this->post('/admin/agents/rates', ['mode' => 'flat', 'flat' => 50])->assertForbidden();
        $this->post('/admin/payouts/agent/1', ['note' => 'x', 'total' => 1])->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\AgentSale;
use App\Models\Download;
use App\Models\Earning;
use App\Models\HubAgent;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\Subscriber;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AgentSalesTest extends TestCase
{
    use RefreshDatabase;

    private HubAgent $agent;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.webhook_secret' => 's3cret']);
        Http::fake(['*' => Http::response(['status' => 'success'])]);
        Setting::put('switch.agents', '1');
        Setting::put('agents.mode', 'per_kind');
        Setting::put('agents.rate.rehopos', '20');
        $s = Subscriber::create(['name' => 'Wakala', 'phone' => '255712000001', 'topics' => [], 'confirmed_at' => now()]);
        $this->agent = HubAgent::create(['subscriber_id' => $s->id, 'code' => 'RSABC23', 'status' => 'active']);
    }

    private function event(array $d, ?string $secret = 's3cret')
    {
        $body = json_encode($d + ['product' => 'rehopos', 'agent' => 'RSABC23', 'customer' => '7', 'name' => 'Duka la Asha', 'phone' => '0754000111']);

        return $this->call('POST', '/api/agents/events', [], [], [], ['HTTP_X-Hub-Signature' => hash_hmac('sha256', $body, $secret), 'CONTENT_TYPE' => 'application/json', 'HTTP_ACCEPT' => 'application/json'], $body);
    }

    private function pay(string $ref, array $d = [])
    {
        return $this->event($d + ['event' => 'customer_paid', 'reference' => $ref, 'amount_tzs' => 15000, 'what' => 'Monthly']);
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    public function test_bad_signatures_and_bad_input_are_refused(): void
    {
        $this->event(['event' => 'customer_joined'], 'wrong')->assertStatus(401);
        $this->event(['event' => 'customer_paid', 'reference' => 'P1'])->assertStatus(422);
        $this->event(['event' => 'customer_joined', 'product' => 'other'])->assertStatus(422);
        $this->event(['event' => 'customer_joined', 'agent' => 'RSZZZZZ'])->assertOk()->assertJson(['ignored' => 'unknown agent']);
        $this->assertSame(0, Lead::count() + AgentSale::count());
    }

    public function test_joined_then_paid_earns_once_at_the_rate_of_the_day(): void
    {
        $this->event(['event' => 'customer_joined'])->assertOk();
        $this->event(['event' => 'customer_joined'])->assertOk();
        $this->assertSame(1, Lead::where('hub_agent_id', $this->agent->id)->count());

        $this->pay('P1')->assertOk();
        $this->pay('P1')->assertOk();
        $e = Earning::sole();
        $this->assertSame([3000, 'owed', 20.0], [$e->amount_tzs, $e->status, $e->percent]);
        $this->assertSame('won', Lead::sole()->status);

        Setting::put('agents.rate.rehopos', '10');
        $this->pay('P2');
        $this->assertSame([3000, 1500], Earning::orderBy('id')->pluck('amount_tzs')->all());
    }

    public function test_limit_own_number_paused_and_zero_rate_earn_nothing(): void
    {
        Setting::put('agents.app_limit', '1');
        $this->pay('A1');
        $this->pay('A2');
        $this->pay('B1', ['customer' => '8', 'phone' => '0712000001']);
        $this->pay('C1', ['product' => 'daycare', 'customer' => '9']);
        $this->agent->update(['status' => 'suspended']);
        $this->pay('D1', ['customer' => '10']);
        $this->assertSame([null, 'limit', 'own', 'no_rate', 'paused'], AgentSale::orderBy('id')->pluck('no_earning')->all());
        $this->assertSame(1, Earning::count());
    }

    public function test_reversal_and_cancel_by_hand_void_only_what_is_owed(): void
    {
        $this->pay('P1');
        $this->pay('P2');
        Earning::where('id', 1)->update(['status' => 'paid']);
        $this->event(['event' => 'payment_reversed', 'reference' => 'P1'])->assertOk();
        $this->assertSame('paid', Earning::find(1)->status);

        $this->withSession($this->owner())->get('/admin/agents/'.$this->agent->id)->assertOk()->assertSee('RehoPOS: Duka la Asha (Monthly)');
        $this->post('/admin/agents/sales/2/cancel')->assertRedirect();
        $this->assertSame('void', Earning::find(2)->status);
        $this->post('/admin/agents/sales/2/cancel')->assertStatus(422);
    }

    public function test_offline_licence_bought_after_an_agent_link_counts(): void
    {
        $release = \App\Models\Release::create(['product' => 'rehopos', 'version' => '1.0', 'file_name' => 'a.exe', 'file_key' => 'x/a.exe', 'size' => 1, 'sha256' => str_repeat('a', 64)]);
        Download::create(['code' => 'ABCD1234', 'release_id' => $release->id, 'product' => 'rehopos', 'business_name' => 'Duka', 'phone' => '255754000111', 'hub_agent_id' => $this->agent->id]);
        $body = json_encode(['event' => 'licence_bought', 'product' => 'rehopos', 'machine_hash' => str_repeat('b', 64), 'phone' => '0754000111', 'amount_tzs' => 100000, 'at' => '2026-12-15T10:00:00Z']);
        foreach ([1, 2] as $i) {
            $this->call('POST', '/api/leads/install', [], [], [], ['HTTP_X-Hub-Signature' => hash_hmac('sha256', $body, 's3cret'), 'CONTENT_TYPE' => 'application/json'], $body)->assertOk();
        }
        $this->assertSame(20000, Earning::sole()->amount_tzs);
    }

    public function test_agent_sees_links_and_earnings_and_owner_sets_rates(): void
    {
        $this->pay('P1');
        $this->withSession(['member_id' => $this->agent->subscriber_id, 'member_since' => time()])->get('/sw/agent')->assertOk()
            ->assertSee('rehopos.com/register?agent=RSABC23', false)->assertSee('RehoPOS: Duka la Asha');

        $this->withSession($this->owner())->get('/admin/agents')->assertOk()->assertSee('rate[pushsms]', false);
        $this->post('/admin/agents/rates', ['mode' => 'per_kind', 'rate' => ['pushsms' => 5, 'rehopos' => 15], 'app_limit' => 12])->assertRedirect();
        $this->assertSame(['per_kind', 5.0], HubAgent::rate('pushsms'));
        $this->assertSame('12', Setting::get('agents.app_limit'));
    }
}

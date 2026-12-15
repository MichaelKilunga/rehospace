<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\ClientOrder;
use App\Models\Earning;
use App\Models\Professional;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\ClientOrders;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PartnersTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private array $profile = ['name' => 'Baraka Mushi', 'headline' => 'Natengeneza mifumo', 'skills' => 'PHP, Laravel', 'references' => 'Mwalimu 0712999999', 'public_ok' => '1'];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            $this->sms[] = ['to' => $r['to'], 'message' => $r['message']];

            return Http::response(['status' => 'success']);
        }, '*' => Http::response('ok')]);
        foreach (['partners', 'talent', 'client_orders'] as $s) {
            Setting::put('switch.'.$s, '1');
        }
    }

    private function owner(): self
    {
        $this->flushSession();

        return $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function member(string $phone = '255712000001'): self
    {
        $s = Subscriber::firstOrCreate(['phone' => $phone], ['name' => 'Baraka', 'lang' => 'sw', 'topics' => [], 'sms_ok' => false, 'confirmed_at' => now(), 'source' => 'store']);
        $this->flushSession();

        return $this->withSession(['member_id' => $s->id, 'member_since' => time()]);
    }

    private function partner(float $share = 70): Professional
    {
        $this->member()->post('/sw/partners/me', $this->profile)->assertRedirect();
        Setting::put('partners.agreement_ready', '1');
        $p = Professional::where('kind', 'partner')->sole();
        $this->owner()->post("/admin/partners/{$p->id}/act", ['do' => 'approve', 'share' => $share])->assertSessionHas('status');

        return $p->fresh();
    }

    private function sign(): void
    {
        $this->member()->post('/sw/partners/me/code')->assertSessionHas('status');
        preg_match('/\d{6}/', end($this->sms)['message'], $m);
        $this->post('/sw/partners/me/sign', ['code' => $m[0], 'accept' => '1'])->assertRedirect('/sw/partners/me');
    }

    public function test_hidden_while_off(): void
    {
        foreach (['partners', 'talent'] as $s) {
            Setting::put('switch.'.$s, '0');
            $this->get("/sw/$s")->assertNotFound();
            $this->get("/sw/$s/me")->assertNotFound();
        }
    }

    public function test_apply_approve_sign_and_then_shown(): void
    {
        $this->get('/sw/partners/me')->assertRedirect('/sw/familia');
        $p = $this->partner();
        $this->assertSame('approved', $p->status);
        $this->get('/sw/partners')->assertOk()->assertDontSee('Baraka Mushi');
        $this->get('/sw/partners/'.$p->slug)->assertNotFound();

        $this->member()->get('/sw/partners/me')->assertOk()->assertSee('asilimia 70')->assertSee('Baraka Mushi');
        $this->post('/sw/partners/me/sign', ['code' => '000000', 'accept' => '1'])->assertSessionHas('error');
        $this->sign();
        $p->refresh();
        $this->assertSame('active', $p->status);
        $this->assertStringContainsString('asilimia 70', $p->agreement_text);
        $this->assertSame(hash('sha256', $p->agreement_text), $p->agreement_hash);
        $this->get('/partners/me/agreement')->assertOk()->assertSee($p->agreement_hash);

        $this->flushSession();
        $this->get('/sw/partners')->assertSee('Baraka Mushi');
        $this->get('/sw/partners/'.$p->slug)->assertOk()->assertDontSee('0712999999')->assertDontSee('712000001');
        $this->get('/partners/me/agreement')->assertNotFound();
        $this->owner()->post("/admin/partners/{$p->id}/act", ['do' => 'pause']);
        $this->get('/sw/partners/'.$p->slug)->assertNotFound();
    }

    public function test_nobody_signs_before_the_owner_approves_the_text_or_after_it_changed(): void
    {
        $this->partner();
        Setting::put('partners.agreement_ready', '0');
        $this->member()->post('/sw/partners/me/code')->assertForbidden();
        $this->owner()->get('/admin/partners')->assertOk()->assertSee('still a draft');
        $this->post('/admin/partners/agreement', ['sw' => 'Bila maneno', 'en' => 'x', 'ready' => '1'])->assertSessionHas('error');
        $this->assertFalse(Professional::agreementReady());
        $text = Professional::agreementTemplate('sw');
        $this->post('/admin/partners/agreement', ['sw' => $text, 'en' => Professional::agreementTemplate('en'), 'ready' => '1'])->assertSessionHas('status');

        $this->member()->post('/sw/partners/me/code');
        preg_match('/\d{6}/', end($this->sms)['message'], $m);
        Setting::put('partners.agreement_sw', $text."\nKipengele kipya.");
        $this->post('/sw/partners/me/sign', ['code' => $m[0], 'accept' => '1'])->assertSessionHas('error');
        $this->assertSame('approved', Professional::sole()->status);
    }

    public function test_share_is_owed_only_after_the_client_paid_and_the_work_was_delivered(): void
    {
        $p = $this->partner();
        $job = ['kind' => 'project', 'title' => 'Mfumo wa shule', 'client_name' => 'Shule ya Msingi', 'phone' => '0713000001', 'lang' => 'sw', 'amount_tzs' => 1000000, 'partner_id' => $p->id];
        $this->owner()->post('/admin/orders', $job)->assertSessionHasErrors('partner_id');   // not signed yet
        $this->sign();
        $this->owner()->get('/admin/orders/new')->assertOk()->assertSee('Baraka Mushi');
        $this->post('/admin/orders', $job)->assertRedirect();
        $o = ClientOrder::sole();
        app(ClientOrders::class)->payByHand($o, 'Bank');
        $this->assertSame(0, Earning::count());

        // A new share does not change a job already given.
        $this->post("/admin/partners/{$p->id}/act", ['do' => 'approve', 'share' => 50]);
        $this->assertSame('approved', $p->fresh()->status);
        $this->assertSame(1, AuditLog::where('action', 'partner.agreement_replaced')->count());
        $this->post("/admin/orders/{$o->id}/act", ['do' => 'deliver'])->assertSessionHas('status');
        $this->assertSame(700000, Earning::sole()->amount_tzs);
        $this->get('/admin/partners/'.$p->id)->assertOk()->assertSee('700,000');
        $this->get('/admin/orders/'.$o->id)->assertOk()->assertSee('Baraka Mushi');
        $this->post('/admin/payouts/partner/'.$p->id, ['note' => 'Bank', 'total' => 700000])->assertSessionHas('status');
        $this->member()->get('/sw/partners/me')->assertOk()->assertSee('700,000');
    }

    public function test_talent_shows_first_name_only_with_consent(): void
    {
        $this->member('255712000002')->post('/sw/talent/me', $this->profile)->assertRedirect();
        $t = Professional::where('kind', 'talent')->sole();
        $this->get('/sw/talent')->assertOk()->assertDontSee('Baraka');
        $this->owner()->post("/admin/partners/{$t->id}/act", ['do' => 'approve'])->assertSessionHas('status');
        $this->get('/sw/talent')->assertSee('Baraka')->assertDontSee('Mushi');
        $this->get('/sw/partners/'.$t->slug)->assertNotFound();
        $this->member('255712000002')->post('/sw/talent/me', ['public_ok' => null] + $this->profile);
        $this->get('/sw/talent')->assertDontSee('Baraka');
        $this->post('/lead', ['source' => 'talent', 'phone' => '0713000009', 'message' => 'Natafuta developer', 'lang' => 'sw'])->assertRedirect();
        $this->assertDatabaseHas('leads', ['source' => 'talent', 'phone' => '255713000009']);
        $this->owner()->get('/admin/partners?kind=talent')->assertOk()->assertSee('Baraka Mushi');
    }

    public function test_staff_cannot_set_a_share_or_the_agreement(): void
    {
        $this->member()->post('/sw/partners/me', $this->profile);
        $p = Professional::sole();
        $role = Role::create(['name' => 'Coach', 'permissions' => ['partners' => 'edit']]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'C', 'email' => 'c@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->flushSession();
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);
        $this->get('/admin/partners/'.$p->id)->assertOk();
        $this->post("/admin/partners/{$p->id}/act", ['do' => 'approve', 'share' => 99])->assertForbidden();
        $this->post('/admin/partners/agreement', ['sw' => 'x', 'en' => 'x'])->assertForbidden();
        $this->post('/admin/payouts/agent/1', ['note' => 'x', 'total' => 1])->assertForbidden();
        $this->post("/admin/partners/{$p->id}/act", ['do' => 'decline'])->assertSessionHas('status');
        $this->member()->post('/sw/partners/me', $this->profile)->assertForbidden();
    }
}

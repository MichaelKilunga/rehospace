<?php

namespace Tests\Feature;

use App\Models\Programme;
use App\Models\ProgrammeApplication;
use App\Models\ProgrammePayment;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\Programmes;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ProgrammesTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private array $pushes = [];

    private array $remote = ['status' => 'pending'];

    private string $secret = 'a-test-secret-that-is-long-enough';

    private array $owner = ['owner' => true, 'owner_since' => 0, 'owner_epoch' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner['owner_since'] = time();
        config([
            'hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072',
            'services.snippe.api_key' => 'sk_test', 'services.snippe.base_url' => 'https://api.snippe.test',
        ]);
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
        Setting::put('switch.programmes', '1');
        Setting::put('programmes.webhook_secret', $this->secret);
    }

    private function programme(array $over = []): Programme
    {
        return Programme::create($over + ['type' => 'ipt', 'slug' => 'ipt-2027', 'title_sw' => 'IPT 2027', 'title_en' => 'IPT 2027',
            'mode' => 'morogoro', 'fee_tzs' => 50000, 'seats' => 2, 'pay_days' => 7, 'status' => 'open',
            'form_url' => 'https://pushsms.rehospace.com/f/abc123', 'form_slug' => 'abc123', 'joining_sw' => 'Njoo saa 2 asubuhi.']);
    }

    private function payload(string $ref = 'RF100', string $phone = '0712000001', string $slug = 'abc123'): array
    {
        return ['event' => 'registration.created', 'form' => ['id' => 1, 'slug' => $slug, 'title' => 'IPT'],
            'registration' => ['reference' => $ref, 'name' => 'Asha Juma', 'phone' => $phone, 'email' => 'asha@example.test',
                'answers' => [['id' => 1, 'label' => 'Chuo', 'type' => 'text', 'value' => 'SUA'], ['id' => 2, 'label' => 'Kozi', 'type' => 'text', 'value' => '=cmd']],
                'created_at' => now()->toIso8601String()]];
    }

    private function hook(array $payload, ?string $secret = null, ?int $ts = null)
    {
        $body = json_encode($payload);
        $ts = (string) ($ts ?? time());
        $sig = 'sha256='.hash_hmac('sha256', $ts.'.'.$body, $secret ?? $this->secret);

        return $this->call('POST', '/api/programmes/applications', [], [], [], [
            'CONTENT_TYPE' => 'application/json', 'HTTP_X_REHOFORMS_TIMESTAMP' => $ts, 'HTTP_X_REHOFORMS_SIGNATURE' => $sig,
        ], $body);
    }

    private function applied(?Programme $p = null, string $ref = 'RF100', string $phone = '0712000001'): ProgrammeApplication
    {
        $p ??= $this->programme();
        $this->hook($this->payload($ref, $phone, $p->form_slug))->assertOk();

        return ProgrammeApplication::where('form_reference', $ref)->firstOrFail();
    }

    public function test_pages_are_hidden_while_the_switch_is_off(): void
    {
        Setting::put('switch.programmes', '0');
        $this->get('/programmes')->assertNotFound();
        $this->get('/sw/programmes')->assertNotFound();
    }

    public function test_public_page_lists_open_intakes_without_the_fee(): void
    {
        $this->programme();
        $this->programme(['slug' => 'draft-one', 'title_en' => 'Secret draft', 'title_sw' => 'Siri', 'status' => 'draft', 'form_slug' => 'zzz999']);
        $this->get('/sw/programmes')->assertOk()->assertSee('IPT 2027')->assertSee('/f/abc123')->assertDontSee('50,000')->assertDontSee('Siri');
        $this->get('/mafunzo')->assertRedirect('/sw/programmes');
    }

    public function test_webhook_refuses_bad_signatures_and_old_timestamps(): void
    {
        $this->programme();
        $this->hook($this->payload(), 'wrong-secret-wrong-secret')->assertStatus(401);
        $this->hook($this->payload(), null, time() - 3600)->assertStatus(401);
        Setting::put('programmes.webhook_secret', '');
        $this->hook($this->payload(), '')->assertStatus(401);
        $this->assertSame(0, ProgrammeApplication::count());
    }

    public function test_registration_becomes_one_pending_application_and_a_quiet_subscriber(): void
    {
        Setting::put('switch.programme_sms', '1');
        $p = $this->programme();
        $this->hook($this->payload())->assertOk();
        $this->hook($this->payload())->assertOk();   // RehoForms retry
        $a = ProgrammeApplication::sole();
        $this->assertSame('pending', $a->status);
        $this->assertSame('255712000001', $a->phone);
        $this->assertSame('SUA', $a->answers[0]['value']);
        $s = Subscriber::sole();
        $this->assertFalse((bool) $s->sms_ok, 'Applying is not consent to marketing SMS');
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m['message'], 'new application')));

        // Unknown form: accepted but nothing created.
        $this->hook($this->payload('RF2', '0712000002', 'nope00'))->assertOk();
        $this->assertSame(1, ProgrammeApplication::count());
        $this->assertSame($p->id, $a->programme_id);
    }

    public function test_accept_sends_the_pay_link_and_full_payment_admits_once(): void
    {
        $a = $this->applied();
        $this->withSession($this->owner)->post("/admin/programmes/applications/{$a->id}/accept", ['fee' => 40000])->assertRedirect();
        $a->refresh();
        $this->assertSame('accepted', $a->status);
        $this->assertNotNull($a->pay_token);
        $msg = collect($this->sms)->firstWhere('to', '255712000001')['message'];
        $this->assertStringContainsString('/sw/programmes/pay/'.$a->pay_token, $msg);
        $this->assertStringContainsString('40,000', $msg);

        $this->flushSession();
        $this->get('/sw/programmes/pay/'.$a->pay_token)->assertOk()->assertSee('40,000');
        $this->post('/sw/programmes/pay/'.$a->pay_token, ['phone' => '0712000009'])->assertRedirect('/sw/programmes/pay/'.$a->pay_token);
        $pay = ProgrammePayment::sole();
        $this->assertStringStartsWith('RP', $pay->reference);
        $this->assertSame(40000, $this->pushes[0]['details']['amount']);

        $this->getJson('/programmes/pay/'.$a->pay_token.'/status')->assertJson(['status' => 'pending', 'admitted' => false]);
        $this->remote = ['status' => 'completed', 'amount' => ['value' => 40000, 'currency' => 'TZS']];
        $this->post('/webhooks/snippe', ['data' => ['reference' => 'SNP1', 'metadata' => ['payment_reference' => $pay->reference]]])->assertOk();
        $this->getJson('/programmes/pay/'.$a->pay_token.'/status')->assertJson(['status' => 'completed', 'admitted' => true]);
        $this->assertSame('admitted', $a->fresh()->status);
        $welcome = array_filter($this->sms, fn ($m) => str_contains($m['message'], 'Nafasi yako imethibitishwa'));
        $this->assertCount(1, $welcome, 'One welcome SMS');
        $this->assertStringContainsString('Njoo saa 2 asubuhi.', array_values($welcome)[0]['message']);
        $this->assertSame(1, $a->programme->admittedCount());
    }

    public function test_a_smaller_amount_does_not_admit(): void
    {
        $a = $this->applied();
        app(Programmes::class)->accept($a, 40000, null);
        $pay = app(Programmes::class)->checkout($a->fresh(), '255712000009');
        $this->remote = ['status' => 'completed', 'amount' => 100];
        $this->assertSame('amount_mismatch', app(Programmes::class)->sync($pay));
        $this->assertSame('accepted', $a->fresh()->status);
    }

    public function test_decline_sends_the_reason_and_free_accept_admits_at_once(): void
    {
        $p = $this->programme();
        $a = $this->applied($p, 'RF1', '0712000001');
        $b = $this->applied($p, 'RF2', '0712000002');
        $this->withSession($this->owner)->post("/admin/programmes/applications/{$a->id}/decline", ['reason' => 'Nafasi zimejaa.'])->assertRedirect();
        $this->assertSame('declined', $a->fresh()->status);
        $this->assertStringContainsString('Nafasi zimejaa.', collect($this->sms)->firstWhere('to', '255712000001')['message']);

        $this->post("/admin/programmes/applications/{$b->id}/accept", ['fee' => 0])->assertRedirect();
        $this->assertSame('admitted', $b->fresh()->status);
        $this->assertSame(0, ProgrammePayment::count());
    }

    public function test_reminder_then_release_when_not_paid_in_time(): void
    {
        $a = $this->applied();
        app(Programmes::class)->accept($a, 40000, null);
        $this->travel(6)->days();
        app(Programmes::class)->tick();
        app(Programmes::class)->tick();
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m['message'], 'kumbusho')), 'One reminder');

        $this->travel(2)->days();
        app(Programmes::class)->tick();
        $this->assertSame('released', $a->fresh()->status);
        $this->post('/sw/programmes/pay/'.$a->pay_token, ['phone' => '0712000009'])->assertRedirect();
        $this->assertSame(0, ProgrammePayment::count(), 'A released link cannot start a payment');
    }

    public function test_a_payment_in_progress_holds_the_place(): void
    {
        $a = $this->applied();
        app(Programmes::class)->accept($a, 40000, null);
        $this->travel(7 * 24 - 1)->hours();
        app(Programmes::class)->checkout($a->fresh(), '255712000009');
        $this->travel(90)->minutes();
        app(Programmes::class)->tick();
        $this->assertSame('accepted', $a->fresh()->status);
    }

    public function test_admin_creates_a_programme_admits_by_hand_and_exports(): void
    {
        $this->withSession($this->owner)->get('/admin/programmes')->assertOk()->assertSee('/api/programmes/applications');
        $this->post('/admin/programmes', ['type' => 'internship', 'title_sw' => 'Internship', 'title_en' => 'Internship', 'fee_tzs' => 0, 'mode' => 'online',
            'pay_days' => 5, 'status' => 'open', 'form_url' => 'https://example.test/not-a-form'])->assertSessionHasErrors('form_url');
        $this->post('/admin/programmes', ['type' => 'internship', 'title_sw' => 'Internship', 'title_en' => 'Internship', 'fee_tzs' => 0, 'mode' => 'online',
            'pay_days' => 5, 'status' => 'open', 'form_url' => 'https://pushsms.rehospace.com/f/xyz789'])->assertRedirect();
        $p = Programme::sole();
        $this->assertSame('xyz789', $p->form_slug);

        $a = $this->applied($p, 'RF9');
        app(Programmes::class)->accept($a, 30000, null);
        $this->post("/admin/programmes/applications/{$a->id}/admit", ['note' => 'Paid cash at office'])->assertRedirect();
        $this->assertSame('admitted', $a->fresh()->status);
        $this->assertSame('Paid cash at office', ProgrammePayment::sole()->note);

        $this->get("/admin/programmes/{$p->id}")->assertOk()->assertSee('Asha Juma');
        $csv = $this->get("/admin/programmes/{$p->id}/applications.csv")->assertOk()->streamedContent();
        $this->assertStringContainsString("'=cmd", $csv);
    }

    public function test_staff_need_the_programmes_area_and_only_owner_rotates_the_secret(): void
    {
        $p = $this->programme();
        $role = Role::create(['name' => 'Coordinator', 'permissions' => ['programmes' => 'view']]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'C', 'email' => 'c@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);
        $this->get('/admin/programmes')->assertOk()->assertDontSee($this->secret);
        $this->get("/admin/programmes/{$p->id}")->assertOk();
        $a = $this->applied($p);
        $this->post("/admin/programmes/applications/{$a->id}/accept", ['fee' => 1000])->assertForbidden();
        $this->post('/admin/programmes/secret')->assertForbidden();
        $this->assertSame($this->secret, Setting::get('programmes.webhook_secret'));
    }
}

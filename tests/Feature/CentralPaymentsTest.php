<?php

namespace Tests\Feature;

use App\Models\HubPayment;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class CentralPaymentsTest extends TestCase
{
    use RefreshDatabase;

    /** What Snippe answers for the status of the payment, per test. */
    private array $snippeStatus = ['status' => 'pending'];

    /** Notices the apps received. */
    private array $told = [];

    private int $appAnswer = 200;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.webhook_secret' => 's3cret', 'services.snippe.api_key' => 'sk_test', 'services.snippe.base_url' => 'https://api.snippe.test',
            'hub.pushsms.key' => 'k', 'hub.payments.apps.rehopos' => 'https://pos.test/api/hub/payments/notify']);
        Http::fake([
            'api.snippe.test/v1/payments' => Http::response(['status' => 'success', 'data' => ['reference' => 'SNP9', 'status' => 'pending']]),
            'api.snippe.test/v1/payments/*' => fn () => Http::response(['status' => 'success', 'data' => $this->snippeStatus + ['reference' => 'SNP9']]),
            'pos.test/*' => function ($r) {
                $this->told[] = ['body' => json_decode($r->body(), true), 'signed' => $r->header('X-Hub-Signature')[0] === hash_hmac('sha256', $r->body(), 's3cret')];

                return Http::response(['ok' => true], $this->appAnswer);
            },
            'pushsms.rehospace.com/*' => Http::response(['success' => true]),
        ]);
    }

    private function signed(string $url, array $body)
    {
        $json = json_encode($body);

        return $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE' => hash_hmac('sha256', $json, 's3cret')], $json);
    }

    private function push(array $over = [])
    {
        return $this->signed('/api/payments/push', $over + ['app' => 'rehopos', 'kind' => 'subscription', 'amount' => 15000, 'phone' => '0712000001',
            'description' => 'Monthly plan', 'payer_name' => 'Duka la Ali', 'app_reference' => 'SUB_1']);
    }

    public function test_switched_off_the_app_is_told_to_use_its_own_snippe(): void
    {
        $this->push()->assertStatus(503)->assertJson(['error' => 'off']);
        $this->assertSame(0, HubPayment::count());
    }

    public function test_an_unsigned_or_wrongly_signed_call_is_refused(): void
    {
        Setting::put('switch.central_payments', '1');
        $this->postJson('/api/payments/push', ['app' => 'rehopos'])->assertStatus(401);
        $this->call('POST', '/api/payments/push', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE' => 'bad'], '{}')->assertStatus(401);
        $this->assertSame(0, HubPayment::count());
    }

    public function test_a_paid_push_is_recorded_and_the_app_is_told_once(): void
    {
        Setting::put('switch.central_payments', '1');
        $ref = $this->push()->assertOk()->assertJson(['ok' => true, 'status' => 'pending'])->json('reference');
        $pay = HubPayment::where('reference', $ref)->firstOrFail();
        $this->assertSame('255712000001', $pay->phone);
        $this->assertSame('SNP9', $pay->gateway_reference);

        // Still waiting: the app sees Snippe's pending answer and nobody is told yet.
        $this->signed('/api/payments/status', ['app' => 'rehopos', 'reference' => $ref])->assertOk()->assertJsonPath('data.status', 'pending');
        $this->assertSame([], $this->told);

        // Snippe's webhook arrives; the hub asks Snippe itself before trusting it.
        $this->snippeStatus = ['status' => 'completed', 'amount' => ['value' => 15000, 'currency' => 'TZS']];
        $this->post('/webhooks/snippe', ['data' => ['reference' => 'SNP9', 'metadata' => ['payment_reference' => $ref]]])->assertOk();
        $pay->refresh();
        $this->assertSame('completed', $pay->status);
        $this->assertNotNull($pay->notified_at);
        $this->assertCount(1, $this->told);
        $this->assertTrue($this->told[0]['signed']);
        $this->assertSame(['reference' => $ref, 'status' => 'completed'], $this->told[0]['body']);

        // The app's own check gets Snippe's data, amount included, so its own activation runs unchanged.
        $this->signed('/api/payments/status', ['app' => 'rehopos', 'reference' => $ref])->assertOk()
            ->assertJsonPath('data.status', 'completed')->assertJsonPath('data.amount.value', 15000);
        // Another app cannot read it.
        $this->signed('/api/payments/status', ['app' => 'daycare', 'reference' => $ref])->assertStatus(404);
        // A second webhook does not tell the app twice.
        $this->post('/webhooks/snippe', ['data' => ['reference' => 'SNP9', 'metadata' => ['payment_reference' => $ref]]])->assertOk();
        $this->assertCount(1, $this->told);
    }

    public function test_a_short_payment_is_not_marked_paid_and_the_app_sees_the_real_amount(): void
    {
        Setting::put('switch.central_payments', '1');
        $ref = $this->push()->json('reference');
        $this->snippeStatus = ['status' => 'completed', 'amount' => ['value' => 1000, 'currency' => 'TZS']];
        $this->signed('/api/payments/status', ['app' => 'rehopos', 'reference' => $ref])->assertOk()->assertJsonPath('data.amount.value', 1000)->assertJsonPath('data.hub_status', 'amount_mismatch');
        $this->assertSame('amount_mismatch', HubPayment::first()->status);
    }

    public function test_an_app_that_does_not_answer_is_told_again_later(): void
    {
        Setting::put('switch.central_payments', '1');
        $ref = $this->push()->json('reference');
        $this->snippeStatus = ['status' => 'completed', 'amount' => ['value' => 15000, 'currency' => 'TZS']];
        $this->appAnswer = 500;
        $this->artisan('hub:payments-tick')->assertSuccessful(); // too new to follow: under a minute old
        $this->travel(2)->minutes();
        $this->artisan('hub:payments-tick')->assertSuccessful();
        $pay = HubPayment::where('reference', $ref)->first();
        $this->assertSame('completed', $pay->status);
        $this->assertNull($pay->notified_at);
        $this->assertSame(1, $pay->notify_attempts);

        $this->appAnswer = 200;
        $this->artisan('hub:payments-tick')->assertSuccessful(); // backoff: not yet
        $this->assertSame(1, $pay->fresh()->notify_attempts);
        $this->travel(2)->minutes();
        $this->artisan('hub:payments-tick')->assertSuccessful();
        $this->assertNotNull($pay->fresh()->notified_at);
    }

    public function test_an_unpaid_push_expires_after_two_hours_and_the_app_hears(): void
    {
        Setting::put('switch.central_payments', '1');
        $ref = $this->push()->json('reference');
        $this->travel(3)->hours();
        $this->artisan('hub:payments-tick')->assertSuccessful();
        $this->assertSame('expired', HubPayment::where('reference', $ref)->value('status'));
        $this->assertSame('expired', $this->told[0]['body']['status'] ?? null);
        $this->signed('/api/payments/status', ['app' => 'rehopos', 'reference' => $ref])->assertJsonPath('data.status', 'expired');
    }

    public function test_the_owner_sees_app_payments_and_month_totals(): void
    {
        HubPayment::create(['reference' => 'RSPA', 'app' => 'pillpointone', 'kind' => 'licence', 'amount_tzs' => 250000, 'phone' => '255712000002',
            'status' => 'completed', 'completed_at' => now(), 'notified_at' => now()]);
        HubPayment::create(['reference' => 'RSPB', 'app' => 'rehopos', 'kind' => 'sms', 'amount_tzs' => 10000, 'phone' => '255712000003', 'status' => 'failed']);
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/payments')->assertOk()
            ->assertSee('Payments from our apps')->assertSee('PillPointOne: TZS 250,000', false)->assertSee('RSPB')
            ->assertSee('Central payments are switched off')->assertSee('app has not confirmed yet');
        $this->get('/admin/payments?app=rehopos')->assertOk()->assertDontSee('RSPA')->assertSee('RSPB');
    }
}

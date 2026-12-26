<?php

namespace Tests\Feature;

use App\Models\HubPayment;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** Snippe refusing the push: the hub answers 502 and the app falls back to its own Snippe. */
class CentralPaymentsDownTest extends TestCase
{
    use RefreshDatabase;

    private function push(array $over = [])
    {
        $json = json_encode($over + ['app' => 'rehopos', 'kind' => 'sms', 'amount' => 10000, 'phone' => '0712000001']);

        return $this->call('POST', '/api/payments/push', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_HUB_SIGNATURE' => hash_hmac('sha256', $json, 's3cret')], $json);
    }

    public function test_snippe_refusing_the_push_answers_502(): void
    {
        config(['hub.webhook_secret' => 's3cret', 'services.snippe.api_key' => 'sk_test', 'services.snippe.base_url' => 'https://api.snippe.test']);
        Http::fake(['api.snippe.test/*' => Http::response(['status' => 'error', 'message' => 'down'], 500)]);
        Setting::put('switch.central_payments', '1');
        $this->push()->assertStatus(502)->assertJson(['error' => 'not_started']);
        $this->assertSame('failed', HubPayment::first()->status);
        $this->push(['phone' => 'abc'])->assertStatus(422);
    }
}

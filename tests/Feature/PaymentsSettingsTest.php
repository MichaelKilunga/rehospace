<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\User;
use App\Services\Snippe;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class PaymentsSettingsTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private array $tokens = [];

    private array $owner = ['owner' => true, 'owner_since' => 0, 'owner_epoch' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner['owner_since'] = time();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072',
            'services.snippe.api_key' => '', 'services.snippe.base_url' => 'https://api.snippe.test']);
        Http::fake([
            'pushsms.rehospace.com/*' => function ($r) {
                $this->sms[] = $r['message'];

                return Http::response(['status' => 'success']);
            },
            'api.snippe.test/*' => function ($r) {
                $token = substr($r->header('Authorization')[0] ?? '', 7);
                $this->tokens[] = $token;

                return $token === 'sk_live_good_key_123456'
                    ? Http::response(['status' => 'error', 'message' => 'Payment not found'], 404)
                    : Http::response(['status' => 'error', 'message' => 'Unauthorized'], 401);
            },
        ]);
    }

    public function test_owner_saves_a_working_key_encrypted_and_payments_use_it(): void
    {
        $this->withSession($this->owner)->get('/admin/payments')->assertOk()->assertSee('Not set up');
        $this->post('/admin/payments/snippe', ['api_key' => 'sk_live_bad_key_9999999'])->assertSessionHasErrors('api_key');
        $this->assertFalse(app(Snippe::class)->configured());

        $this->post('/admin/payments/snippe', ['api_key' => 'sk_live_good_key_123456'])->assertSessionHas('status');
        $stored = (string) Setting::get(Snippe::KEY_SETTING);
        $this->assertStringNotContainsString('good_key', $stored, 'Stored encrypted');
        $this->assertSame('sk_live_good_key_123456', app(Snippe::class)->key());
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m, 'ending 3456')));

        $this->get('/admin/payments')->assertOk()->assertSee('…3456')->assertDontSee('sk_live_good_key_123456');
        $this->post('/admin/payments/snippe/test')->assertSessionHas('status');

        $this->post('/admin/payments/snippe/remove')->assertSessionHas('status');
        $this->assertFalse(app(Snippe::class)->configured());
    }

    public function test_admin_key_wins_over_env_and_staff_cannot_open_it(): void
    {
        config(['services.snippe.api_key' => 'sk_env_key_000000000']);
        $this->assertSame('env', app(Snippe::class)->source());
        $this->withSession($this->owner)->post('/admin/payments/snippe', ['api_key' => 'sk_live_good_key_123456']);
        $this->assertSame('admin', app(Snippe::class)->source());
        $this->assertSame('sk_live_good_key_123456', app(Snippe::class)->key());

        $role = Role::create(['name' => 'Store keeper', 'permissions' => ['store' => 'edit']]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'M', 'email' => 'm@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->flushSession();
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);
        $this->get('/admin/payments')->assertForbidden();
        $this->post('/admin/payments/snippe', ['api_key' => 'sk_live_other_key_77777'])->assertForbidden();
        $this->assertSame('sk_live_good_key_123456', app(Snippe::class)->key());
    }
}

<?php

namespace Tests\Feature;

use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminPasswordTest extends TestCase
{
    use RefreshDatabase;

    private ?string $smsCode = null;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072', 'hub.owner_email' => 'owner@example.test']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            preg_match('/code: (\d{6})/', $r['message'], $m);
            $this->smsCode = $m[1] ?? null;

            return Http::response(['status' => 'success']);
        }]);
    }

    private function smsSignIn(): void
    {
        $this->post('/admin/login/send');
        $this->post('/admin/login/verify', ['code' => $this->smsCode])->assertRedirect('/admin');
    }

    public function test_email_tab_is_the_default_and_says_to_set_a_password_first(): void
    {
        $this->get('/admin/login')->assertOk()->assertSee('Barua pepe')->assertSee('Nenosiri bado halijawekwa');
        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => 'anything-long'])
            ->assertRedirect('/admin/login');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_owner_sets_a_password_then_signs_in_without_sms(): void
    {
        $this->smsSignIn();
        $this->post('/admin/password', ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/admin/password', ['password' => 'Mlima-Rehoboth-2027', 'password_confirmation' => 'Mlima-Rehoboth-2027'])->assertRedirect('/admin');
        $this->assertStringStartsWith('$2y$', (string) Setting::get('owner.password_hash'));
        $this->assertStringNotContainsString('Mlima', (string) Setting::get('owner.password_hash'));

        $this->post('/admin/logout');
        Http::fake();  // reset the recorded requests
        $this->post('/admin/login/password', ['email' => ' OWNER@example.test ', 'password' => 'Mlima-Rehoboth-2027'])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
        Http::assertNothingSent();
    }

    public function test_wrong_email_or_password_fails_and_locks_after_five_tries(): void
    {
        Setting::put('owner.password_hash', bcrypt('Mlima-Rehoboth-2027'));
        $this->post('/admin/login/password', ['email' => 'other@example.test', 'password' => 'Mlima-Rehoboth-2027'])->assertRedirect('/admin/login');
        $this->get('/admin')->assertRedirect('/admin/login');
        foreach (range(1, 4) as $i) {
            $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => 'wrong-password-'.$i]);
        }
        // Locked now, even with the right password.
        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => 'Mlima-Rehoboth-2027'])
            ->assertRedirect('/admin/login')->assertSessionHas('error', fn ($m) => str_contains($m, 'Subiri'));
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_changing_the_password_needs_the_current_one(): void
    {
        Setting::put('owner.password_hash', bcrypt('Mlima-Rehoboth-2027'));
        $this->smsSignIn();
        $this->post('/admin/password', ['current' => 'nope', 'password' => 'Mpya-kabisa-2027', 'password_confirmation' => 'Mpya-kabisa-2027'])
            ->assertSessionHasErrors('current');
        $this->post('/admin/password', ['current' => 'Mlima-Rehoboth-2027', 'password' => 'Mpya-kabisa-2027', 'password_confirmation' => 'Mpya-kabisa-2027'])
            ->assertRedirect('/admin');
    }

    public function test_password_pages_need_the_owner(): void
    {
        $this->get('/admin/password')->assertRedirect('/admin/login');
        $this->post('/admin/password', ['password' => 'x'])->assertRedirect('/admin/login');
    }
}

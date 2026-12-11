<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AdminSecurityTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Mlima-Rehoboth-2027';

    private ?string $smsCode = null;

    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072', 'hub.owner_email' => 'owner@example.test']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            $this->sms[] = $r['message'];
            if (preg_match('/code: (\d{6})/', $r['message'], $m)) {
                $this->smsCode = $m[1];
            }

            return Http::response(['status' => 'success']);
        }]);
        Setting::put('owner.password_hash', bcrypt(self::PASS));
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    /** Turns the app on directly and returns the secret. */
    private function totpOn(): string
    {
        $secret = Totp::newSecret();
        Totp::enable($secret, intdiv(time(), 30) - 5);

        return $secret;
    }

    private function codeNow(string $secret): string
    {
        return Totp::at(Totp::decode($secret), intdiv(time(), 30));
    }

    public function test_rfc_6238_vector(): void
    {
        // RFC 6238 appendix B, SHA-1, T = 59 s; the RFC gives 8 digits (94287082), the last 6 are 287082.
        $this->assertSame('287082', Totp::at('12345678901234567890', 1));
        $this->assertSame('94287082', Totp::at('12345678901234567890', 1, 8));
    }

    public function test_owner_turns_on_the_app_from_the_security_page(): void
    {
        $this->withSession($this->owner())->get('/admin/security')->assertOk()->assertSee('OFF');
        $this->post('/admin/security/totp/start')->assertRedirect();
        $secret = session('totp_setup');
        $this->assertNotEmpty($secret);
        $this->get('/admin/security')->assertSee('otpauth://totp/', false)->assertSee('/js/qrcode.min.js', false);

        $this->post('/admin/security/totp/on', ['code' => '000000', 'password' => self::PASS])->assertSessionHas('error');
        $this->assertFalse(Totp::enabled());
        $this->post('/admin/security/totp/on', ['code' => $this->codeNow($secret), 'password' => self::PASS])
            ->assertRedirect('/admin/security')->assertSessionHas('recovery_codes', fn ($c) => count($c) === 8);
        $this->assertTrue(Totp::enabled());
        // Stored encrypted, not plain.
        $this->assertStringNotContainsString($secret, (string) Setting::get(Totp::SECRET));
        $this->assertSame($secret, Crypt::decryptString(Setting::get(Totp::SECRET)));
        $this->assertSame(8, Totp::recoveryLeft());
    }

    public function test_password_alone_is_not_enough_once_the_app_is_on(): void
    {
        $secret = $this->totpOn();
        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS])->assertRedirect('/admin/login/confirm');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin/login/confirm')->assertOk()->assertSee('authenticator app');

        $this->post('/admin/login/confirm', ['code' => '123456'])->assertSessionHas('error', 'Wrong code.');
        $this->get('/admin')->assertRedirect('/admin/login');

        $code = $this->codeNow($secret);
        $this->post('/admin/login/confirm', ['code' => $code])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();

        // The same code cannot be used again.
        $this->post('/admin/logout');
        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        $this->post('/admin/login/confirm', ['code' => $code])->assertSessionHas('error');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_a_recovery_code_works_once(): void
    {
        $secret = Totp::newSecret();
        Totp::enable($secret, 0);
        $codes = Totp::newRecoveryCodes();

        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        $this->post('/admin/login/confirm', ['code' => strtoupper($codes[0])])->assertRedirect('/admin');
        $this->assertSame(7, Totp::recoveryLeft());
        $this->assertTrue(AuditLog::where('action', 'admin.recovery_code_used')->exists());

        $this->post('/admin/logout');
        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        $this->post('/admin/login/confirm', ['code' => $codes[0]])->assertSessionHas('error');
    }

    public function test_sms_code_also_needs_the_password_once_the_app_is_on(): void
    {
        $this->totpOn();
        $this->post('/admin/login/send');
        $this->post('/admin/login/verify', ['code' => $this->smsCode])->assertRedirect('/admin/login/confirm');
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->post('/admin/login/confirm', ['password' => 'wrong-one'])->assertSessionHas('error', 'Wrong password.');
        $this->post('/admin/login/confirm', ['password' => self::PASS])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();
    }

    public function test_second_step_ends_after_five_wrong_tries_and_after_five_minutes(): void
    {
        $secret = $this->totpOn();
        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        foreach (range(1, 5) as $i) {
            $r = $this->post('/admin/login/confirm', ['code' => '00000'.$i]);
        }
        $r->assertRedirect('/admin/login');
        $this->post('/admin/login/confirm', ['code' => $this->codeNow($secret)])->assertRedirect('/admin/login');
        $this->get('/admin')->assertRedirect('/admin/login');

        $this->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        $this->travel(6)->minutes();
        $this->post('/admin/login/confirm', ['code' => $this->codeNow($secret)])->assertRedirect('/admin/login');
    }

    public function test_sign_in_ends_after_12_hours(): void
    {
        $this->withSession(['owner' => true, 'owner_since' => time() - 13 * 3600, 'owner_epoch' => 0])
            ->get('/admin')->assertRedirect('/admin/login');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_sign_out_everywhere_ends_other_sessions_but_keeps_this_one(): void
    {
        $this->withSession($this->owner())->post('/admin/security/sign-out-everywhere')->assertRedirect('/admin/security');
        $this->get('/admin')->assertOk();
        $this->assertSame(1, (int) Setting::get('owner.session_epoch'));

        // Another device still carries the old epoch.
        $this->flushSession();
        $this->withSession($this->owner())->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_many_wrong_passwords_from_many_networks_lock_password_sign_in_and_send_one_sms(): void
    {
        config(['hub.admin.global_password_failures' => 6]);
        foreach (range(1, 8) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.$i])
                ->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => 'guess-'.$i]);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.50'])
            ->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS])
            ->assertSessionHas('error', fn ($m) => str_contains($m, 'locked'));
        $this->get('/admin')->assertRedirect('/admin/login');
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m, 'locked for 1 hour')));
    }

    public function test_sms_codes_are_capped_per_hour_for_everyone(): void
    {
        config(['hub.admin.sms_codes_per_hour' => 2]);
        foreach (range(1, 4) as $i) {
            $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.'.$i])->post('/admin/login/send');
        }
        $this->assertCount(2, $this->sms);
    }

    public function test_new_network_sms_only_when_switched_on(): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.1'])
            ->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS])->assertRedirect('/admin');
        $this->post('/admin/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.2'])
            ->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        $this->assertCount(0, $this->sms);

        Setting::put('switch.admin_signin_sms', true);
        $this->post('/admin/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.3'])
            ->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m, 'new network')));
        // Same network again: no SMS.
        $this->post('/admin/logout');
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.3'])
            ->post('/admin/login/password', ['email' => 'owner@example.test', 'password' => self::PASS]);
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m, 'new network')));
    }

    public function test_turning_the_app_off_needs_password_and_code(): void
    {
        $secret = $this->totpOn();
        $this->withSession($this->owner())->post('/admin/security/totp/off', ['password' => self::PASS, 'code' => '000000'])->assertSessionHas('error');
        $this->assertTrue(Totp::enabled());
        $this->post('/admin/security/totp/off', ['password' => self::PASS, 'code' => $this->codeNow($secret)])->assertRedirect('/admin/security');
        $this->assertFalse(Totp::enabled());
    }

    public function test_admin_pages_carry_a_strict_policy_and_cannot_be_framed(): void
    {
        $r = $this->get('/admin/login')->assertOk();
        $this->assertStringContainsString("frame-ancestors 'none'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString("form-action 'self'", $r->headers->get('Content-Security-Policy'));
        $this->assertSame('DENY', $r->headers->get('X-Frame-Options'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        // Public pages keep their own headers.
        $this->assertNull($this->get('/')->headers->get('Content-Security-Policy'));
    }

    public function test_a_faked_forwarded_ip_from_a_non_cloudflare_address_is_ignored(): void
    {
        $seen = null;
        \Illuminate\Support\Facades\Route::get('/_ip', function (\Illuminate\Http\Request $r) use (&$seen) {
            $seen = $r->ip();

            return 'ok';
        });
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->withHeader('X-Forwarded-For', '203.0.113.7')->get('/_ip');
        $this->assertSame('198.51.100.9', $seen);

        // Through Cloudflare the real visitor is used.
        $this->withServerVariables(['REMOTE_ADDR' => '173.245.48.10'])->withHeader('X-Forwarded-For', '203.0.113.7')->get('/_ip');
        $this->assertSame('203.0.113.7', $seen);
    }
}

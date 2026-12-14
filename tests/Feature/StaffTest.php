<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Post;
use App\Models\PostTarget;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StaffInvite;
use App\Models\User;
use App\Support\Totp;
use App\Support\TotpStore;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StaffTest extends TestCase
{
    use RefreshDatabase;

    private const PASS = 'Kazi-Njema-2027';

    /** @var array<int, array{to: string, message: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072', 'hub.owner_email' => 'owner@example.test']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            $this->sms[] = ['to' => $r['to'], 'message' => $r['message']];

            return Http::response(['status' => 'success']);
        }, '*' => Http::response('ok')]);
        Setting::put('switch.staff_access', '1');
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    private function staff(string $role = 'Posting assistant', array $over = []): User
    {
        return User::create($over + [
            'name' => 'Neema', 'email' => 'neema@example.test', 'phone' => '255712000111',
            'password' => Hash::make(self::PASS), 'role_id' => Role::where('name', $role)->value('id'), 'active' => true,
        ]);
    }

    private function signInByEmail(string $email = 'neema@example.test', string $pass = self::PASS)
    {
        return $this->post('/admin/login/password', ['email' => $email, 'password' => $pass]);
    }

    private function lastCode(): ?string
    {
        $last = end($this->sms);

        return $last && preg_match('/code: (\d{6})/', $last['message'], $m) ? $m[1] : null;
    }

    public function test_owner_adds_staff_who_sets_a_password_from_the_sms_link_and_signs_in(): void
    {
        $role = Role::where('name', 'Manager')->first();
        $this->withSession($this->owner())->post('/admin/staff', ['name' => 'Juma', 'email' => 'Juma@Example.test', 'phone' => '0712 000 222', 'role_id' => $role->id])
            ->assertRedirect('/admin/staff');

        $user = User::where('email', 'juma@example.test')->firstOrFail();
        $this->assertSame('255712000222', $user->phone);
        $this->assertCount(1, $this->sms);
        $this->assertSame('255712000222', $this->sms[0]['to']);
        $this->assertMatchesRegularExpression('#/admin/invite/([A-Za-z0-9]{40})#', $this->sms[0]['message']);
        preg_match('#/admin/invite/([A-Za-z0-9]{40})#', $this->sms[0]['message'], $m);
        $this->assertNull(StaffInvite::where('token_hash', $m[1])->first(), 'Only a hash of the token is stored');

        $this->flushSession();
        $this->get('/admin/invite/'.$m[1])->assertOk()->assertSee('Welcome, Juma');
        $this->post('/admin/invite/'.$m[1], ['password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
        $this->post('/admin/invite/'.$m[1], ['password' => self::PASS, 'password_confirmation' => self::PASS])->assertRedirect('/admin/login');
        $this->get('/admin/invite/'.$m[1])->assertStatus(410);

        $this->signInByEmail('juma@example.test')->assertRedirect('/admin');
        $this->get('/admin')->assertRedirect('/admin/today');
        $this->get('/admin/posts')->assertOk();
        $this->assertNotNull($user->fresh()->last_login_at);
        $this->assertSame($user->id, AuditLog::where('action', 'admin.signed_in')->latest('id')->value('user_id'));
    }

    public function test_staff_signs_in_by_sms_code_to_their_own_phone(): void
    {
        $user = $this->staff();
        $this->post('/admin/login/send', ['phone' => '0712 000 111'])->assertSessionHas('status', fn ($m) => str_contains($m, 'If this number is registered'));
        $this->assertSame('255712000111', $this->sms[0]['to']);
        $this->post('/admin/login/verify', ['code' => $this->lastCode()])->assertRedirect('/admin');
        $this->get('/admin/today')->assertOk();
        $this->assertSame($user->id, AuditLog::where('action', 'admin.signed_in')->latest('id')->value('user_id'));
    }

    public function test_unknown_phone_gets_the_same_answer_and_no_sms(): void
    {
        $this->staff();
        $this->post('/admin/login/send', ['phone' => '0754 999 888'])->assertSessionHas('status', fn ($m) => str_contains($m, 'If this number is registered'));
        $this->assertSame([], $this->sms);
        $this->post('/admin/login/verify', ['code' => '123456'])->assertSessionHas('error', 'Wrong code.');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_wrong_staff_password_gives_the_owner_message(): void
    {
        $this->staff();
        $this->signInByEmail('neema@example.test', 'wrong-password')->assertSessionHas('error', 'Wrong email or password.');
        $this->signInByEmail('nobody@example.test')->assertSessionHas('error', 'Wrong email or password.');
        $this->get('/admin')->assertRedirect('/admin/login');
    }

    public function test_posting_assistant_can_hand_post_but_not_open_other_areas(): void
    {
        $this->staff();
        $post = Post::create(['type' => 'social', 'code' => 'RP01', 'slug' => 'rp01', 'product' => 'rehopos', 'title' => 'T', 'caption' => 'C', 'cta' => 'whatsapp',
            'status' => 'published', 'publish_at' => now()->subMinute()]);
        $t = $post->targets()->create(['platform' => 'whatsapp', 'status' => 'manual']);

        $this->signInByEmail()->assertRedirect('/admin');
        $this->get('/admin/today')->assertOk()->assertSee('I posted it');
        $this->post("/admin/targets/{$t->id}/done")->assertRedirect();
        $this->assertSame('posted', $t->fresh()->status);
        $this->assertNotNull(AuditLog::where('action', 'poster.done_by_hand')->value('user_id'));

        $this->get('/admin/posts')->assertOk()->assertDontSee('Change a whole time slot');
        foreach (['/admin/leads', '/admin/staff', '/admin/roles', '/admin/security', '/admin/website', '/admin/stats', '/admin/password', '/admin/connect/meta'] as $url) {
            $this->assertContains($this->get($url)->status(), [403, 404], $url);
        }
        $this->post("/admin/posts/{$post->id}/pause")->assertForbidden();
        $this->post('/admin/switch/blog')->assertForbidden();
        $this->post('/admin/staff', ['name' => 'X', 'email' => 'x@example.test', 'role_id' => 1])->assertForbidden();
    }

    public function test_viewer_sees_today_without_buttons_when_given_view_only(): void
    {
        $role = Role::where('name', 'Viewer')->first();
        $role->update(['permissions' => ['today' => 'view'] + $role->permissions]);
        $this->staff('Viewer');
        $post = Post::create(['type' => 'social', 'code' => 'RP02', 'slug' => 'rp02', 'product' => 'rehopos', 'title' => 'T', 'caption' => 'C', 'cta' => 'whatsapp',
            'status' => 'published', 'publish_at' => now()->subMinute()]);
        $t = $post->targets()->create(['platform' => 'whatsapp', 'status' => 'manual']);

        $this->signInByEmail();
        $this->get('/admin/today')->assertOk()->assertDontSee('I posted it');
        $this->post("/admin/targets/{$t->id}/done")->assertForbidden();
        $this->get('/admin/leads')->assertOk()->assertDontSee('Download CSV');
        $this->get('/admin/leads.csv')->assertForbidden();
    }

    public function test_deactivating_or_signing_out_ends_the_session_on_the_next_click(): void
    {
        $user = $this->staff();
        $this->signInByEmail();
        $this->get('/admin/today')->assertOk();

        $user->forceFill(['session_epoch' => $user->session_epoch + 1])->save();
        $this->get('/admin/today')->assertRedirect('/admin/login');

        $this->signInByEmail();
        $this->get('/admin/today')->assertOk();
        $user->forceFill(['active' => false])->save();
        $this->get('/admin/today')->assertRedirect('/admin/login');
        $this->signInByEmail()->assertSessionHas('error', 'Wrong email or password.');
    }

    public function test_owner_deactivate_and_sign_out_buttons(): void
    {
        $user = $this->staff();
        $this->withSession($this->owner())->post("/admin/staff/{$user->id}/sign-out")->assertRedirect();
        $this->assertSame(1, $user->fresh()->session_epoch);
        $this->post("/admin/staff/{$user->id}/toggle");
        $this->assertFalse($user->fresh()->active);
        $this->assertSame(2, AuditLog::where('action', 'like', 'staff.%')->count());
    }

    public function test_switch_off_blocks_staff_sign_in_and_ends_open_sessions(): void
    {
        $this->staff();
        $this->signInByEmail();
        $this->get('/admin/today')->assertOk();

        Setting::put('switch.staff_access', '0');
        $this->get('/admin/today')->assertRedirect('/admin/login');
        $this->signInByEmail()->assertSessionHas('error', 'Wrong email or password.');
        $this->post('/admin/login/send', ['phone' => '0712000111']);
        $this->assertSame([], $this->sms);
    }

    public function test_owner_sign_out_everywhere_also_ends_staff_sessions(): void
    {
        $this->staff();
        $this->signInByEmail();
        $this->get('/admin/today')->assertOk();
        Setting::put('owner.session_epoch', 1);
        $this->get('/admin/today')->assertRedirect('/admin/login');
    }

    public function test_staff_with_the_app_on_needs_the_code(): void
    {
        $user = $this->staff();
        $secret = Totp::newSecret();
        Totp::enable($secret, intdiv(time(), 30) - 5, TotpStore::for($user));

        $this->signInByEmail()->assertRedirect('/admin/login/confirm');
        $this->get('/admin/today')->assertRedirect('/admin/login');
        $this->post('/admin/login/confirm', ['code' => '000000'])->assertSessionHas('error', 'Wrong code.');
        $this->post('/admin/login/confirm', ['code' => Totp::at(Totp::decode($secret), intdiv(time(), 30))])->assertRedirect();
        $this->get('/admin/today')->assertOk();
        $this->assertFalse(Totp::enabled(), 'The owner\'s app setting is untouched');
    }

    public function test_role_that_requires_the_app_sends_staff_to_my_account_first(): void
    {
        Role::where('name', 'Posting assistant')->update(['require_totp' => true]);
        $this->staff();
        $this->signInByEmail();
        $this->get('/admin/today')->assertRedirect('/admin/me');
        $this->get('/admin/me')->assertOk()->assertSee('Set up the authenticator app');
    }

    public function test_staff_changes_own_password_and_hand_posting_sms(): void
    {
        $user = $this->staff();
        $this->signInByEmail();
        $this->post('/admin/me/password', ['current' => 'wrong', 'password' => 'Mpya-Kabisa-2027', 'password_confirmation' => 'Mpya-Kabisa-2027'])->assertSessionHasErrors('current');
        $this->post('/admin/me/password', ['current' => self::PASS, 'password' => 'Mpya-Kabisa-2027', 'password_confirmation' => 'Mpya-Kabisa-2027'])->assertRedirect('/admin/me');
        $this->assertTrue(Hash::check('Mpya-Kabisa-2027', $user->fresh()->password));
        $this->post('/admin/me/hand-posting', ['on' => 1]);
        $this->assertTrue($user->fresh()->sms_hand_posting);
    }

    public function test_hand_posting_sms_goes_to_opted_in_staff_only(): void
    {
        Setting::put('switch.poster', '1');
        $this->staff('Posting assistant', ['sms_hand_posting' => true]);
        $this->staff('Posting assistant', ['name' => 'Asha', 'email' => 'asha@example.test', 'phone' => '255712000333']);
        $this->staff('Viewer', ['name' => 'Baraka', 'email' => 'baraka@example.test', 'phone' => '255712000444', 'sms_hand_posting' => true]);
        $post = Post::create(['type' => 'social', 'code' => 'RP03', 'slug' => 'rp03', 'product' => 'rehopos', 'title' => 'T', 'caption' => 'C', 'cta' => 'whatsapp',
            'status' => 'scheduled', 'publish_at' => now()->subMinute()]);
        $post->targets()->create(['platform' => 'whatsapp']);

        $this->artisan('hub:post-due')->assertSuccessful();

        $to = collect($this->sms)->filter(fn ($s) => str_contains($s['message'], 'RP03 is ready'))->pluck('to')->sort()->values()->all();
        $this->assertSame(['255712000111', '255745814072'], $to, 'Owner + Neema; not Asha (off) nor Baraka (Viewer has no Today)');
        $this->assertSame('manual', PostTarget::sole()->status);
    }

    public function test_owner_edits_a_role_grid(): void
    {
        $role = Role::where('name', 'Viewer')->first();
        $this->withSession($this->owner())->post("/admin/roles/{$role->id}", ['name' => 'Viewer', 'levels' => ['leads' => 'edit', 'stats' => 'edit', 'server' => 'bogus']])
            ->assertSessionHasErrors('levels.server');
        $this->post("/admin/roles/{$role->id}", ['name' => 'Viewer', 'levels' => ['leads' => 'edit', 'stats' => 'edit'], 'require_totp' => 1])->assertRedirect();
        $role->refresh();
        $this->assertSame('edit', $role->level('leads'));
        $this->assertSame('view', $role->level('stats'), 'Stats has nothing to change');
        $this->assertSame('none', $role->level('posts'));
        $this->assertTrue($role->require_totp);
        $this->get('/admin/roles')->assertOk()->assertSee('Posting assistant');
        $this->get('/admin/staff')->assertOk()->assertSee('Add a staff member');
    }

    public function test_staff_cannot_use_the_owners_email_or_phone(): void
    {
        $this->withSession($this->owner())->post('/admin/staff', ['name' => 'X', 'email' => 'OWNER@example.test', 'phone' => '0745 814 072', 'role_id' => 1])
            ->assertSessionHasErrors(['email', 'phone']);
        $this->assertSame(0, User::count());
    }

    public function test_owner_sms_sign_in_still_works_with_and_without_a_typed_number(): void
    {
        $this->post('/admin/login/send')->assertSessionHas('status', 'Code sent by SMS.');
        $this->post('/admin/login/verify', ['code' => $this->lastCode()])->assertRedirect('/admin');
        $this->get('/admin')->assertOk();

        $this->post('/admin/logout');
        $this->post('/admin/login/send', ['phone' => '0745 814 072']);
        $this->assertSame('255745814072', end($this->sms)['to']);
        $this->post('/admin/login/verify', ['code' => $this->lastCode()])->assertRedirect('/admin');
        $this->get('/admin/staff')->assertOk();
    }
}

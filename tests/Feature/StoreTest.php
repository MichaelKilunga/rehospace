<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StoreCoupon;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class StoreTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private array $pushes = [];

    /** What Snippe answers when we ask about a payment. */
    private array $remote = ['status' => 'pending'];

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072',
            'services.snippe.api_key' => 'sk_test', 'services.snippe.base_url' => 'https://api.snippe.test',
            'hub.r2.account_id' => 'acc', 'hub.r2.key' => 'key', 'hub.r2.secret' => 'secret', 'hub.r2.bucket' => 'b',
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
        Setting::put('switch.store', '1');
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    private function member(string $phone = '255712000001', array $over = []): Subscriber
    {
        return Subscriber::create($over + ['phone' => $phone, 'name' => 'Amina', 'lang' => 'sw', 'topics' => [], 'sms_ok' => false, 'confirmed_at' => now(), 'source' => 'store']);
    }

    private function as(Subscriber $m): array
    {
        return ['member_id' => $m->id, 'member_since' => time()];
    }

    private function product(array $over = []): StoreProduct
    {
        return StoreProduct::create($over + [
            'slug' => 'laravel-kwa-vitendo', 'type' => 'ebook', 'title_sw' => 'Laravel kwa Vitendo', 'title_en' => 'Laravel in Practice',
            'price_tzs' => 5000, 'file_key' => 'store/laravel/abc.pdf', 'file_name' => 'Laravel.pdf', 'active' => true,
        ]);
    }

    public function test_store_pages_are_hidden_while_the_switch_is_off(): void
    {
        Setting::put('switch.store', '0');
        $this->product();
        $this->get('/store')->assertNotFound();
        $this->get('/sw/store/laravel-kwa-vitendo')->assertNotFound();
        $this->get('/familia')->assertNotFound();
    }

    public function test_catalogue_and_product_pages_show_the_price_and_ask_to_sign_in(): void
    {
        $this->product();
        $this->product(['slug' => 'hidden', 'active' => false]);
        $this->get('/sw/store')->assertOk()->assertSee('Laravel kwa Vitendo')->assertSee('TZS 5,000')->assertDontSee('/store/hidden');
        $this->get('/store/laravel-kwa-vitendo')->assertOk()->assertSee('Laravel in Practice')->assertSee('Sign in to continue');
        $this->get('/store/hidden')->assertNotFound();
        $this->get('/duka')->assertRedirect('/sw/store');

        // Buying without a sign-in goes to /familia and comes back after.
        $this->post('/sw/store/laravel-kwa-vitendo/buy')->assertRedirect('/sw/familia');
        $this->assertSame('/sw/store/laravel-kwa-vitendo', session('member_intended'));
    }

    public function test_member_signs_in_with_an_sms_code_and_lands_where_they_were_going(): void
    {
        $this->get('/sw/familia')->assertOk()->assertSee('Nitumie code')->assertSee('nav-login', false);
        $this->withSession(['member_intended' => '/sw/store'])->post('/sw/familia/signin', ['phone' => '0712 000 009'])->assertRedirect('/sw/familia/signin/confirm');
        $this->assertSame('255712000009', $this->sms[0]['to']);
        $this->assertSame(0, Subscriber::count());

        preg_match('/(\d{6})/', $this->sms[0]['message'], $m);
        $this->post('/sw/familia/signin/confirm', ['code' => $m[1]])->assertRedirect('/sw/store');

        $s = Subscriber::sole();
        $this->assertFalse($s->sms_ok, 'Signing in does not put anyone on the SMS list');
        $this->assertNotNull($s->last_login_at);
        $this->get('/sw/familia')->assertOk()->assertSee('Maktaba yangu');
        $this->post('/sw/familia/signout')->assertRedirect('/sw/familia');
        $this->get('/sw/familia')->assertSee('Nitumie code');
    }

    public function test_paying_completes_only_after_snippe_confirms_the_full_amount_and_only_once(): void
    {
        $p = $this->product();
        $m = $this->member();
        $this->withSession($this->as($m))->post('/sw/store/laravel-kwa-vitendo/buy', ['phone' => '0712 000 002', 'ref' => 'rp7'])->assertRedirect();
        $o = StoreOrder::sole();
        $this->assertSame(5000, $this->pushes[0]['details']['amount']);
        $this->assertSame('255712000002', $this->pushes[0]['phone_number']);
        $this->assertSame($o->reference, $this->pushes[0]['metadata']['payment_reference']);
        $this->assertSame('RP7', $o->ref);
        $this->get('/sw/store/order/'.$o->reference)->assertOk()->assertSee('Angalia simu yako');

        // Still waiting.
        $this->getJson('/store/order/'.$o->reference.'/status')->assertJson(['status' => 'pending']);
        $this->get('/sw/store/laravel-kwa-vitendo/download')->assertForbidden();

        $this->remote = ['status' => 'completed', 'amount' => ['value' => 5000, 'currency' => 'TZS']];
        $this->getJson('/store/order/'.$o->reference.'/status')->assertJson(['status' => 'completed']);
        $this->getJson('/store/order/'.$o->reference.'/status')->assertJson(['status' => 'completed']);
        $this->post('/webhooks/snippe', ['data' => ['reference' => 'SNP1', 'metadata' => ['payment_reference' => $o->reference]]])->assertOk();

        $receipts = array_filter($this->sms, fn ($s) => str_contains($s['message'], $o->reference));
        $this->assertCount(1, $receipts, 'One receipt, however often the status is checked');
        $this->assertSame(1, AuditLog::where('action', 'store.sold')->count());
        $this->get('/sw/familia')->assertSee('Pakua PDF');

        $res = $this->get('/sw/store/laravel-kwa-vitendo/download');
        $res->assertRedirect();
        $this->assertStringContainsString('store/laravel/abc.pdf', $res->headers->get('Location'));
        $this->assertSame(1, \App\Models\StoreDownload::count());

        // Someone else cannot download it, nor see the order.
        $other = $this->member('255712000003');
        $this->withSession($this->as($other))->get('/sw/store/laravel-kwa-vitendo/download')->assertForbidden();
        $this->getJson('/store/order/'.$o->reference.'/status')->assertNotFound();
    }

    public function test_a_smaller_amount_does_not_complete_the_order(): void
    {
        $this->product();
        $m = $this->member();
        $this->withSession($this->as($m))->post('/store/laravel-kwa-vitendo/buy', ['phone' => '0712000001']);
        $o = StoreOrder::sole();
        $this->remote = ['status' => 'completed', 'amount' => ['value' => 100, 'currency' => 'TZS']];
        $this->getJson('/store/order/'.$o->reference.'/status')->assertJson(['status' => 'amount_mismatch']);
        $this->get('/store/laravel-kwa-vitendo/download')->assertForbidden();
    }

    public function test_the_webhook_only_makes_us_ask_snippe(): void
    {
        $this->product();
        $m = $this->member();
        $this->withSession($this->as($m))->post('/store/laravel-kwa-vitendo/buy', ['phone' => '0712000001']);
        $o = StoreOrder::sole();

        // A fake "paid" webhook while Snippe still says pending changes nothing.
        $this->post('/webhooks/snippe', ['data' => ['status' => 'completed', 'reference' => 'SNP1', 'metadata' => ['payment_reference' => $o->reference]]])->assertOk();
        $this->assertSame('pending', $o->fresh()->status);

        $this->remote = ['status' => 'completed', 'amount' => 5000];
        $this->post('/webhooks/snippe', ['data' => ['reference' => 'SNP1']])->assertOk();
        $this->assertSame('completed', $o->fresh()->status);
    }

    public function test_a_full_coupon_needs_no_payment_and_is_counted(): void
    {
        $p = $this->product();
        StoreCoupon::create(['code' => 'UDOM100', 'percent' => 100, 'max_uses' => 1]);
        $m = $this->member();
        $this->withSession($this->as($m))->post('/store/laravel-kwa-vitendo/buy', ['phone' => '0712000001', 'coupon' => 'udom100'])->assertRedirect();
        $this->assertSame([], $this->pushes);
        $this->assertSame('completed', StoreOrder::sole()->status);
        $this->assertSame(1, StoreCoupon::sole()->used);

        // Used up.
        $other = $this->member('255712000004');
        $this->withSession($this->as($other))->post('/store/laravel-kwa-vitendo/buy', ['phone' => '0712000004', 'coupon' => 'UDOM100'])->assertSessionHasErrors('coupon');
    }

    public function test_familia_pro_extends_membership_and_opens_included_items(): void
    {
        $this->product(['pro_access' => 'download']);
        StoreProduct::create(['slug' => 'familia-pro', 'type' => 'membership', 'title_sw' => 'Familia Pro', 'title_en' => 'Familia Pro', 'price_tzs' => 10000, 'membership_days' => 30, 'active' => true]);
        $m = $this->member();
        $this->withSession($this->as($m))->post('/store/familia-pro/buy', ['phone' => '0712000001']);
        $this->remote = ['status' => 'completed', 'amount' => 10000];
        $this->getJson('/store/order/'.StoreOrder::sole()->reference.'/status')->assertJson(['status' => 'completed']);

        $m->refresh();
        $this->assertTrue($m->isPro());
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $m->pro_until->timestamp, 5);
        $this->get('/familia')->assertSee('Familia Pro')->assertSee('Laravel in Practice');
        $this->get('/store/laravel-kwa-vitendo/download')->assertRedirect();
    }

    public function test_owner_views_as_a_member_but_cannot_pay_for_them(): void
    {
        $this->product();
        $m = $this->member();
        $this->withSession($this->owner())->post("/admin/subscribers/{$m->id}/view-as")->assertRedirect('/sw/familia');
        $this->get('/sw/familia')->assertOk()->assertSee('Viewing as this member');
        $this->post('/sw/store/laravel-kwa-vitendo/buy', ['phone' => '0712000001'])->assertSessionHas('error');
        $this->assertSame(0, StoreOrder::count());
        $this->post('/sw/familia/signout')->assertRedirect('/admin/subscribers?status=all');
        $this->assertSame(1, AuditLog::where('action', 'member.view_as_started')->count());
        $this->assertSame(1, AuditLog::where('action', 'member.view_as_stopped')->count());
    }

    public function test_owner_views_the_admin_as_a_staff_member_for_up_to_an_hour(): void
    {
        $role = Role::where('name', 'Posting assistant')->firstOrFail();
        $u = User::create(['name' => 'Neema', 'email' => 'neema@example.test', 'phone' => '255712000111', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        // Works even while staff sign-in is off: the owner is the one signed in.
        $this->assertFalse(Setting::enabled('staff_access'));

        $this->withSession($this->owner())->post("/admin/staff/{$u->id}/view-as")->assertRedirect('/admin');
        $this->get('/admin/today')->assertOk()->assertSee('You are seeing the admin as')->assertSee('Neema');
        $this->get('/admin/leads')->assertForbidden();
        $this->get('/admin/staff')->assertForbidden();
        $this->post('/admin/me/password', ['current' => 'x', 'password' => 'another-long-one', 'password_confirmation' => 'another-long-one'])->assertForbidden();

        AuditLog::record('test.action');
        $this->assertSame('owner', AuditLog::where('action', 'test.action')->sole()->data['viewed_as_by']);

        $this->post('/admin/view-as/stop')->assertRedirect('/admin/staff');
        $this->get('/admin/staff')->assertOk();
        $this->assertSame(['admin.view_as_started', 'admin.view_as_stopped'], AuditLog::where('action', 'like', 'admin.view_as%')->orderBy('id')->pluck('action')->all());

        // After the hour it ends by itself and the owner is back.
        $this->post("/admin/staff/{$u->id}/view-as");
        $this->travel(61)->minutes();
        $this->get('/admin/today')->assertRedirect('/admin/staff');
        $this->get('/admin/staff')->assertOk();
    }

    public function test_store_admin_needs_the_store_area_and_an_ebook_needs_its_pdf(): void
    {
        $this->withSession($this->owner())->get('/admin/store')->assertOk()->assertSee('Learning store');
        $this->post('/admin/store/products', ['type' => 'ebook', 'title_sw' => 'Mwongozo', 'title_en' => 'Guide', 'price_tzs' => 3000, 'active' => '1'])->assertRedirect();
        $p = StoreProduct::sole();
        $this->assertSame('guide', $p->slug);
        $this->assertFalse($p->active, 'No PDF yet, so not on sale');

        $role = Role::create(['name' => 'Store viewer', 'permissions' => ['store' => 'view']]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'Juma', 'email' => 'juma@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->flushSession();
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);
        $this->get('/admin/store')->assertOk();
        $this->get('/admin/store/products/new')->assertForbidden();
        $this->post("/admin/store/products/{$p->id}", ['type' => 'ebook', 'title_sw' => 'x', 'title_en' => 'x', 'price_tzs' => 1])->assertForbidden();
    }

    public function test_reading_online_is_its_own_tier_and_download_costs_only_the_difference(): void
    {
        $this->product(['read_price_tzs' => 2000]);
        $m = $this->member();
        $this->withSession($this->as($m))->get('/store/laravel-kwa-vitendo')->assertSee('Read online')->assertSee('TZS 2,000')->assertSee('TZS 5,000');

        $this->post('/store/laravel-kwa-vitendo/buy', ['access' => 'read', 'phone' => '0712000001']);
        $this->assertSame(2000, $this->pushes[0]['details']['amount']);
        $o = StoreOrder::sole();
        $this->assertSame('read', $o->access);
        $this->remote = ['status' => 'completed', 'amount' => 2000];
        $this->getJson('/store/order/'.$o->reference.'/status')->assertJson(['status' => 'completed']);

        // Reading works; downloading does not.
        $this->get('/store/laravel-kwa-vitendo/read')->assertOk()->assertSee('pdf.min.js');
        $this->get('/store/laravel-kwa-vitendo/read/file')->assertForbidden();   // only the reader asks for it
        $this->get('/store/laravel-kwa-vitendo/read/file', ['X-Reader' => '1'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get('/store/laravel-kwa-vitendo/download')->assertForbidden();
        $this->assertSame(1, \App\Models\StoreDownload::where('kind', 'read')->count());

        // Upgrade: pays 5000 - 2000.
        $this->get('/store/laravel-kwa-vitendo')->assertSee('Want to download it too?')->assertSee('TZS 3,000');
        $this->post('/store/laravel-kwa-vitendo/buy', ['access' => 'download', 'phone' => '0712000001']);
        $this->assertSame(3000, $this->pushes[1]['details']['amount']);
        $this->remote = ['status' => 'completed', 'amount' => 3000];
        $this->getJson('/store/order/'.StoreOrder::latest('id')->first()->reference.'/status')->assertJson(['status' => 'completed']);
        $this->get('/store/laravel-kwa-vitendo/download')->assertRedirect();

        // Nothing left to buy; a buy try goes to the library.
        $this->post('/store/laravel-kwa-vitendo/buy', ['access' => 'download', 'phone' => '0712000001'])->assertRedirect('/familia');
        $this->assertCount(2, $this->pushes);
    }

    public function test_free_items_need_a_sign_in_but_no_payment(): void
    {
        Setting::put('switch.store_sale_sms', '1');
        $this->product(['read_price_tzs' => 0, 'download_on' => false]);
        $this->get('/sw/store')->assertSee('Bure');
        $m = $this->member();
        $this->withSession($this->as($m))->get('/sw/store/laravel-kwa-vitendo')->assertSee('Pata bure')->assertDontSee('Namba itakayolipa');
        $this->post('/sw/store/laravel-kwa-vitendo/buy', ['access' => 'read'])->assertRedirect('/sw/familia');

        $this->assertSame([], $this->pushes);
        $this->assertSame('completed', StoreOrder::sole()->status);
        $this->assertSame(1, AuditLog::where('action', 'store.free_claimed')->count());
        $this->assertCount(1, $this->sms, 'The member gets a note; the owner gets no sale SMS for a free item');
        $this->assertStringContainsString('bure', $this->sms[0]['message']);
        $this->get('/sw/familia')->assertSee('/sw/store/laravel-kwa-vitendo/read', false);

        // Download is not offered at all.
        $this->post('/sw/store/laravel-kwa-vitendo/buy', ['access' => 'download'])->assertSessionHas('error');
        $this->get('/sw/store/laravel-kwa-vitendo/download')->assertForbidden();
    }

    public function test_free_items_work_before_payments_are_set_up(): void
    {
        config(['services.snippe.api_key' => '']);
        $this->product(['read_price_tzs' => 0]);
        $m = $this->member();
        $this->withSession($this->as($m))->get('/store/laravel-kwa-vitendo')->assertSee('Get it free')->assertSee('WhatsApp');
        $this->post('/store/laravel-kwa-vitendo/buy', ['access' => 'read'])->assertRedirect('/familia');
        $this->post('/store/laravel-kwa-vitendo/buy', ['access' => 'download', 'phone' => '0712000001'])->assertSessionHas('error');
        $this->assertSame(1, StoreOrder::count());
    }

    public function test_familia_pro_can_give_reading_only(): void
    {
        $this->product(['read_price_tzs' => 2000, 'pro_access' => 'read']);
        $m = $this->member('255712000001', ['pro_until' => now()->addDays(10)]);
        $this->withSession($this->as($m))->get('/store/laravel-kwa-vitendo/read')->assertOk();
        $this->get('/store/laravel-kwa-vitendo/download')->assertForbidden();
        $this->get('/store/laravel-kwa-vitendo')->assertSee('TZS 3,000');   // Pro readers upgrade for the difference
    }
}

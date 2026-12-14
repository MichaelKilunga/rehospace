<?php

namespace Tests\Feature;

use App\Models\AcademyCourse;
use App\Models\AcademyLearner;
use App\Models\AcademyLesson;
use App\Models\AcademyOrder;
use App\Models\AcademyProgress;
use App\Models\AcademyTerm;
use App\Models\AcademyTrack;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AcademyTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private array $pushes = [];

    private array $remote = ['status' => 'pending'];

    protected function setUp(): void
    {
        parent::setUp();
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
        Setting::put('switch.academy', '1');
        AcademyTrack::query()->update(['active' => true, 'price_month_tzs' => 10000, 'price_term_tzs' => 25000]);
    }

    private function kids(): AcademyTrack
    {
        return AcademyTrack::where('key', 'kids')->firstOrFail();
    }

    private function parent(string $phone = '255712000001'): Subscriber
    {
        return Subscriber::create(['phone' => $phone, 'name' => 'Mama Neema', 'lang' => 'sw', 'topics' => [], 'sms_ok' => false, 'confirmed_at' => now(), 'source' => 'store']);
    }

    private function as(Subscriber $m): array
    {
        return ['member_id' => $m->id, 'member_since' => time()];
    }

    private function child(Subscriber $p, string $name = 'Neema', array $over = []): AcademyLearner
    {
        return AcademyLearner::create($over + ['subscriber_id' => $p->id, 'academy_track_id' => $this->kids()->id, 'is_child' => true,
            'first_name' => $name, 'age_group' => '7-12', 'username' => strtolower($name), 'pin_hash' => Hash::make('1234')]);
    }

    private function course(AcademyTrack $t, int $lessons = 2): AcademyCourse
    {
        $c = AcademyCourse::create(['academy_track_id' => $t->id, 'title_sw' => 'Kompyuta kwa Watoto', 'title_en' => 'Computers for Kids', 'published' => true]);
        for ($i = 1; $i <= $lessons; $i++) {
            AcademyLesson::create(['academy_course_id' => $c->id, 'title_sw' => "Somo $i", 'title_en' => "Lesson $i", 'body_sw' => "Maelezo $i", 'published' => true, 'sort' => $i]);
        }

        return $c;
    }

    public function test_academy_is_hidden_while_the_switch_is_off(): void
    {
        Setting::put('switch.academy', '0');
        $this->get('/academy')->assertNotFound();
        $this->get('/sw/academy/kids')->assertNotFound();
    }

    public function test_public_page_shows_open_tracks_with_prices(): void
    {
        AcademyTrack::where('key', 'career')->update(['active' => false]);
        AcademyTerm::create(['name' => 'Muhula 1', 'starts_on' => now()->subDay(), 'ends_on' => now()->addMonths(3)]);
        $this->get('/sw/academy')->assertOk()->assertSee('Reho Kids')->assertSee('Reho College')->assertDontSee('fa-briefcase')
            ->assertSee('TZS 10,000')->assertSee('TZS 25,000')->assertSee('Muhula 1');
        $this->get('/shule')->assertRedirect('/sw/academy');
        $this->get('/sw/academy/account')->assertRedirect('/sw/familia');
        $this->assertSame('/sw/academy/account', session('member_intended'));
    }

    public function test_parent_adds_a_child_who_signs_in_with_username_and_pin(): void
    {
        $p = $this->parent();
        $this->withSession($this->as($p))->post('/sw/academy/children', ['first_name' => 'Neema', 'age_group' => '7-12', 'username' => 'Neema_K', 'pin' => '4321', 'pin_confirmation' => '4321'])
            ->assertRedirect('/sw/academy/account#pay');
        $l = AcademyLearner::sole();
        $this->assertSame('neema_k', $l->username);
        $this->assertTrue($l->is_child);
        $this->post('/sw/academy/children', ['first_name' => 'Juma', 'age_group' => '7-12', 'username' => 'neema_k', 'pin' => '1111', 'pin_confirmation' => '1111'])->assertSessionHasErrors('username');
        $this->get('/sw/academy/account')->assertOk()->assertSee('neema_k')->assertSee('Haijalipiwa');

        $this->flushSession();
        $this->post('/sw/academy/kids', ['username' => 'neema_k', 'pin' => '0000'])->assertSessionHas('error');
        $this->post('/sw/academy/kids', ['username' => 'NEEMA_K', 'pin' => '4321'])->assertRedirect('/sw/academy/learn');
        $this->get('/sw/academy/learn')->assertOk()->assertSee('Habari')->assertSee('Mwombe mzazi wako alipie');

        // The parent changes the PIN: the child is signed out.
        $this->withSession($this->as($p))->post("/sw/academy/learners/{$l->id}/pin", ['pin' => '9999', 'pin_confirmation' => '9999'])->assertRedirect();
        $this->get('/sw/academy/learn')->assertRedirect('/sw/academy');
    }

    public function test_five_wrong_pins_lock_the_child_for_15_minutes(): void
    {
        $this->child($this->parent());
        for ($i = 0; $i < 5; $i++) {
            $this->post('/academy/kids', ['username' => 'neema', 'pin' => '0000']);
        }
        $this->post('/academy/kids', ['username' => 'neema', 'pin' => '1234'])->assertSessionHas('error');
        $this->travel(16)->minutes();
        $this->post('/academy/kids', ['username' => 'neema', 'pin' => '1234'])->assertRedirect('/academy/learn');
    }

    public function test_paying_for_two_children_gives_the_sibling_discount_and_opens_lessons(): void
    {
        $p = $this->parent();
        $a = $this->child($p, 'Neema');
        $b = $this->child($p, 'Juma');
        $this->course($this->kids());
        $this->withSession($this->as($p))->post('/sw/academy/pay', ['learners' => [$a->id, $b->id], 'period' => 'month', 'phone' => '0712000002'])->assertRedirect();
        $o = AcademyOrder::sole();
        $this->assertSame(19000, $this->pushes[0]['details']['amount']);   // 10000 + 10000 - 10%
        $this->assertSame($o->reference, $this->pushes[0]['metadata']['payment_reference']);

        $this->getJson('/academy/order/'.$o->reference.'/status')->assertJson(['status' => 'pending']);
        $this->assertFalse($a->fresh()->isPaid());

        $this->remote = ['status' => 'completed', 'amount' => ['value' => 19000, 'currency' => 'TZS']];
        $this->getJson('/academy/order/'.$o->reference.'/status')->assertJson(['status' => 'completed']);
        $this->post('/webhooks/snippe', ['data' => ['reference' => 'SNP1', 'metadata' => ['payment_reference' => $o->reference]]])->assertOk();
        $this->assertEqualsWithDelta(now()->addDays(30)->timestamp, $a->fresh()->paid_until->timestamp, 5);
        $this->assertTrue($b->fresh()->isPaid());
        $this->assertCount(1, array_filter($this->sms, fn ($s) => str_contains($s['message'], $o->reference)), 'One receipt');

        // Paying again adds 30 days on top.
        $this->post('/sw/academy/pay', ['learners' => [$a->id], 'period' => 'month', 'phone' => '0712000002']);
        $this->remote = ['status' => 'completed', 'amount' => 10000];
        $this->getJson('/academy/order/'.AcademyOrder::latest('id')->first()->reference.'/status');
        $this->assertEqualsWithDelta(now()->addDays(60)->timestamp, $a->fresh()->paid_until->timestamp, 5);
    }

    public function test_a_smaller_amount_does_not_open_lessons(): void
    {
        $p = $this->parent();
        $a = $this->child($p);
        $this->withSession($this->as($p))->post('/academy/pay', ['learners' => [$a->id], 'period' => 'month', 'phone' => '0712000002']);
        $this->remote = ['status' => 'completed', 'amount' => 100];
        $this->getJson('/academy/order/'.AcademyOrder::sole()->reference.'/status')->assertJson(['status' => 'amount_mismatch']);
        $this->assertFalse($a->fresh()->isPaid());
    }

    public function test_term_payment_opens_until_the_end_of_the_term(): void
    {
        $term = AcademyTerm::create(['name' => 'Term 1', 'starts_on' => now()->subWeek()->toDateString(), 'ends_on' => now()->addDays(70)->toDateString()]);
        $p = $this->parent();
        $a = $this->child($p);
        $this->withSession($this->as($p))->post('/academy/pay', ['learners' => [$a->id], 'period' => 'term', 'phone' => '0712000002']);
        $this->assertSame(25000, $this->pushes[0]['details']['amount']);
        $this->remote = ['status' => 'completed', 'amount' => 25000];
        $this->getJson('/academy/order/'.AcademyOrder::sole()->reference.'/status');
        $this->assertSame($term->ends_on->toDateString(), $a->fresh()->paid_until->timezone('Africa/Dar_es_Salaam')->toDateString());
    }

    public function test_others_cannot_pay_for_or_see_someone_elses_children(): void
    {
        $p = $this->parent();
        $a = $this->child($p);
        $other = $this->parent('255712000009');
        $this->withSession($this->as($other))->post('/academy/pay', ['learners' => [$a->id], 'period' => 'month', 'phone' => '0712000009'])->assertNotFound();
        $this->post("/academy/learners/{$a->id}/pin", ['pin' => '1111', 'pin_confirmation' => '1111'])->assertNotFound();
        $this->assertSame([], $this->pushes);
    }

    public function test_lessons_open_only_when_paid_in_their_own_track_and_progress_is_kept(): void
    {
        $p = $this->parent();
        $a = $this->child($p, 'Neema', ['paid_until' => now()->addDays(5)]);
        $c = $this->course($this->kids());
        [$one, $two] = $c->lessons()->get()->all();
        $college = $this->course(AcademyTrack::where('key', 'college')->first(), 1);
        $draft = AcademyLesson::create(['academy_course_id' => $c->id, 'title_sw' => 'Rasimu', 'title_en' => 'Draft', 'sort' => 9]);

        $this->post('/academy/kids', ['username' => 'neema', 'pin' => '1234']);
        $this->get('/academy/learn')->assertOk()->assertSee('Lesson 1')->assertDontSee('Draft');
        $this->get("/academy/lesson/{$one->id}")->assertOk()->assertSee('Done, next lesson');
        $this->get('/academy/lesson/'.$college->lessons()->first()->id)->assertNotFound();
        $this->get("/academy/lesson/{$draft->id}")->assertNotFound();

        $this->post("/academy/lesson/{$one->id}/done")->assertRedirect("/academy/lesson/{$two->id}");
        $this->post("/academy/lesson/{$one->id}/done");
        $this->assertSame(1, AcademyProgress::count());
        $this->assertSame([1, 2], $a->fresh()->counts());

        // Access ends: lessons lock again.
        $this->travel(6)->days();
        $this->post('/academy/kids', ['username' => 'neema', 'pin' => '1234']);
        $this->get("/academy/lesson/{$two->id}")->assertRedirect('/academy/learn');
        $this->post("/academy/lesson/{$two->id}/done")->assertNotFound();
    }

    public function test_an_adult_joins_college_pays_and_learns(): void
    {
        $m = $this->parent();
        $this->course(AcademyTrack::where('key', 'college')->first(), 1);
        $this->withSession($this->as($m))->post('/academy/enrol', ['track' => 'college'])->assertRedirect('/academy/account#pay');
        $l = AcademyLearner::sole();
        $this->assertFalse($l->is_child);
        $this->post('/academy/pay', ['learners' => [$l->id], 'period' => 'month', 'phone' => '0712000001']);
        $this->remote = ['status' => 'completed', 'amount' => 10000];
        $this->getJson('/academy/order/'.AcademyOrder::sole()->reference.'/status');
        $this->get('/academy/learn?track=college')->assertOk()->assertSee('Reho College')->assertSee('/academy/lesson/', false);
    }

    public function test_live_class_reminder_goes_to_the_parent_once_with_the_meet_link(): void
    {
        $this->kids()->update(['live_day' => 6, 'live_time' => '10:00', 'meet_url' => 'https://meet.google.com/abc-defg-hij']);
        $p = $this->parent();
        $this->child($p, 'Neema', ['paid_until' => now()->addMonth()]);
        $this->child($p, 'Juma', ['paid_until' => now()->addMonth()]);
        $this->child($this->parent('255712000005'), 'Asha');   // not paid: no SMS

        $sat = CarbonImmutable::now('Africa/Dar_es_Salaam')->next(6)->setTime(9, 0);   // an hour before
        $this->travelTo($sat);
        $this->artisan('hub:academy-remind')->assertSuccessful();
        $this->artisan('hub:academy-remind')->assertSuccessful();
        $this->assertCount(1, $this->sms);
        $this->assertSame('255712000001', $this->sms[0]['to']);
        $this->assertStringContainsString('Neema, Juma', $this->sms[0]['message']);
        $this->assertStringContainsString('meet.google.com/abc-defg-hij', $this->sms[0]['message']);
    }

    public function test_renewal_reminder_three_days_before(): void
    {
        $p = $this->parent();
        $this->child($p, 'Neema', ['paid_until' => CarbonImmutable::now('Africa/Dar_es_Salaam')->addDays(3)->setTime(15, 0)]);
        $this->child($this->parent('255712000005'), 'Asha', ['paid_until' => now()->addDays(10)]);
        $this->artisan('hub:academy-remind --renewals')->assertSuccessful();
        $this->artisan('hub:academy-remind --renewals')->assertSuccessful();
        $this->assertCount(1, $this->sms);
        $this->assertStringContainsString('Neema', $this->sms[0]['message']);
        $this->assertStringContainsString('academy/account', $this->sms[0]['message']);
    }

    public function test_owner_views_as_a_child_without_changing_progress(): void
    {
        $a = $this->child($this->parent(), 'Neema', ['paid_until' => now()->addDays(5)]);
        $les = $this->course($this->kids())->lessons()->first();
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->post("/admin/academy/learners/{$a->id}/view-as")->assertRedirect('/sw/academy/learn');
        $this->get('/sw/academy/learn')->assertOk()->assertSee('Viewing as Neema');
        $this->post("/sw/academy/lesson/{$les->id}/done")->assertRedirect();
        $this->assertSame(0, AcademyProgress::count());
        $this->post('/sw/academy/kids/signout')->assertRedirect('/admin/academy');
        $this->assertSame(1, AuditLog::where('action', 'academy.view_as_started')->count());
    }

    public function test_admin_sets_prices_and_access_and_staff_need_the_academy_area(): void
    {
        $owner = ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
        $t = AcademyTrack::where('key', 'career')->first();
        $this->withSession($owner)->get('/admin/academy')->assertOk()->assertSee('Reho Pro Career');
        $this->post("/admin/academy/tracks/{$t->id}", ['name_sw' => 'Reho Pro Career', 'name_en' => 'Reho Pro Career', 'active' => '1'])->assertRedirect();
        $this->assertFalse($t->fresh()->active, 'No price, so it stays closed');
        $this->post("/admin/academy/tracks/{$t->id}", ['name_sw' => 'X', 'name_en' => 'X', 'price_month_tzs' => 15000, 'meet_url' => 'https://zoom.us/j/1'])->assertSessionHasErrors('meet_url');

        $a = $this->child($this->parent());
        $this->post("/admin/academy/learners/{$a->id}/access", ['until' => now()->addDays(20)->toDateString(), 'note' => 'Scholarship'])->assertRedirect();
        $this->assertTrue($a->fresh()->isPaid());

        $this->post("/admin/academy/tracks/{$t->id}/courses", ['title_sw' => 'Portfolio', 'title_en' => 'Portfolio'])->assertRedirect();
        $c = AcademyCourse::sole();
        $this->post("/admin/academy/courses/{$c->id}/lessons", ['title_sw' => 'Somo', 'title_en' => 'Lesson', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ', 'published' => '1'])->assertRedirect();
        $this->assertSame('https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ', AcademyLesson::sole()->embedUrl());

        $role = Role::create(['name' => 'Tutor', 'permissions' => ['academy' => 'view']]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'Tutor', 'email' => 't@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->flushSession();
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);
        $this->get('/admin/academy')->assertOk();
        $this->get("/admin/academy/learners/{$a->id}")->assertOk()->assertDontSee('View as');
        $this->post("/admin/academy/learners/{$a->id}/access", ['note' => 'x'])->assertForbidden();
        $this->post("/admin/academy/learners/{$a->id}/view-as")->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\CampaignMessage;
use App\Models\LearnCourse;
use App\Models\LearnEnrolment;
use App\Models\LearnLesson;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use App\Services\Learning;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LearningTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private bool $smsWorks = true;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo(now()->setTime(7, 0));   // 10:00 in Tanzania
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            if (! $this->smsWorks) {
                return Http::response([], 500);
            }
            $this->sms[] = $r['message'];

            return Http::response(['status' => 'success']);
        }, '*' => Http::response('ok')]);
        Setting::put('switch.learning', '1');
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    private function course(int $lessons = 2, array $over = []): LearnCourse
    {
        $c = LearnCourse::create($over + ['slug' => 'anza-php', 'lang' => 'sw', 'title' => 'Anza PHP', 'summary' => 'Hatua za kwanza', 'drip_days' => 3, 'status' => 'published']);
        for ($i = 1; $i <= $lessons; $i++) {
            $c->lessons()->create(['slug' => 'somo-'.$i, 'title' => 'Mada '.$i, 'body' => "Maelezo **$i** <script>alert(1)</script>", 'sort' => $i, 'published_at' => now()->subDay()]);
        }

        return $c;
    }

    private function member(string $phone = '255712000001', array $over = []): Subscriber
    {
        return Subscriber::create($over + ['phone' => $phone, 'name' => 'Juma', 'lang' => 'sw', 'topics' => [], 'sms_ok' => true, 'confirmed_at' => now(), 'source' => 'learner']);
    }

    private function as(Subscriber $m): array
    {
        return ['member_id' => $m->id, 'member_since' => now()->timestamp];
    }

    public function test_pages_need_the_switch_and_hide_drafts(): void
    {
        $c = $this->course();
        $draft = $c->lessons()->create(['slug' => 'rasimu', 'title' => 'Rasimu', 'sort' => 9]);
        $later = $c->lessons()->create(['slug' => 'kesho', 'title' => 'Ya kesho', 'sort' => 10, 'published_at' => now()->addDay()]);
        $this->get('/jifunze')->assertRedirect('/sw/learn');
        $this->get('/sw/learn')->assertOk()->assertSee('Anza PHP');
        $this->get('/learn')->assertOk()->assertDontSee('Anza PHP');
        $this->get('/learn/anza-php')->assertRedirect('/learn');
        $this->get('/sw/learn/anza-php')->assertOk()->assertSee('Mada 1')->assertDontSee('Rasimu')->assertDontSee('Ya kesho');
        $this->get('/sw/learn/anza-php/somo-1')->assertOk()->assertSee('<strong>1</strong>', false)->assertDontSee('alert(1)</script>', false)
            ->assertSee('rel="canonical" href="https://rehospace.com/sw/learn/anza-php/somo-1"', false);
        $this->get($draft->url())->assertNotFound();
        $this->get($later->url())->assertNotFound();
        $this->get('/sitemap.xml')->assertSee('/sw/learn/anza-php/somo-1')->assertDontSee('rasimu');

        Setting::put('switch.learning', '0');
        foreach (['/sw/learn', '/sw/learn/anza-php', '/sw/learn/anza-php/somo-1'] as $u) {
            $this->get($u)->assertNotFound();
        }
        $this->get('/sitemap.xml')->assertDontSee('/learn');
    }

    public function test_joining_sends_lesson_one_then_the_next_after_the_set_days_and_never_twice(): void
    {
        $this->course();
        $this->post('/sw/learn/anza-php/sms')->assertRedirect('/sw/familia')->assertSessionHas('member_intended', '/sw/learn/anza-php#sms');
        $m = $this->member();
        $this->withSession($this->as($m))->post('/sw/learn/anza-php/sms')->assertRedirect('/sw/learn/anza-php#sms');
        $this->post('/sw/learn/anza-php/sms');   // pressed twice
        $this->assertCount(1, $this->sms);
        $this->assertStringContainsString('/sw/learn/anza-php/somo-1', $this->sms[0]);

        app(Learning::class)->drip();
        $this->travel(2)->days();
        app(Learning::class)->drip();
        $this->assertCount(1, $this->sms, 'Not before 3 days');
        $this->travel(1)->days();
        app(Learning::class)->drip();
        app(Learning::class)->drip();
        $this->assertCount(2, $this->sms);
        $this->assertStringContainsString('somo-2', $this->sms[1]);

        $this->travel(3)->days();
        app(Learning::class)->drip();
        $this->assertCount(2, $this->sms);
        $this->assertNotNull(LearnEnrolment::sole()->finished_at);
    }

    public function test_nothing_goes_out_at_night_or_while_the_course_is_a_draft(): void
    {
        $c = $this->course();
        app(Learning::class)->enrol($this->member(), $c);
        $this->travelTo(now()->addDays(4)->setTime(19, 0));   // 22:00 in Tanzania
        $this->assertSame(0, app(Learning::class)->drip());
        $c->update(['status' => 'draft']);
        $this->travelTo(now()->addDay()->setTime(7, 0));
        $this->assertSame(0, app(Learning::class)->drip());
        $c->update(['status' => 'published']);
        $this->travel(25)->hours();
        $this->assertSame(1, app(Learning::class)->drip());
    }

    public function test_stop_link_stops_one_course_and_stopping_everything_stops_lessons(): void
    {
        $a = $this->course();
        $b = $this->course(2, ['slug' => 'anza-js', 'title' => 'Anza JS']);
        $m = $this->member();
        app(Learning::class)->enrol($m, $a);
        app(Learning::class)->enrol($m, $b);
        $token = LearnEnrolment::where('learn_course_id', $a->id)->value('stop_token');
        $this->get('/sw/learn/stop/'.$token)->assertOk();
        $this->assertNull(LearnEnrolment::where('learn_course_id', $a->id)->value('stopped_at'), 'Opening the link does not stop it');
        $this->post('/sw/learn/stop/'.$token)->assertRedirect();
        $this->travel(3)->days();
        app(Learning::class)->drip();
        $this->assertCount(3, $this->sms);
        $this->assertStringContainsString('anza-js', $this->sms[2]);

        $m->update(['unsubscribed_at' => now()]);
        LearnEnrolment::query()->update(['next_at' => now()]);
        $this->assertSame(0, app(Learning::class)->drip());
        $this->withSession($this->as($m))->post('/sw/learn/anza-php/sms')->assertSessionHas('status', fn ($s) => str_contains($s, 'Uliacha'));
        $this->assertCount(3, $this->sms);
    }

    public function test_a_failed_sms_is_tried_again_and_not_reported_as_sent(): void
    {
        $c = $this->course();
        $this->smsWorks = false;
        $this->assertFalse(app(Learning::class)->enrol($this->member(), $c));
        $this->smsWorks = true;
        $this->travel(3)->hours();
        $this->assertSame(1, app(Learning::class)->drip());
        $this->assertStringContainsString('somo-1', $this->sms[0]);
    }

    public function test_publishing_prepares_a_message_only_for_matching_learners(): void
    {
        $c = $this->course(0, ['level' => 'beginner', 'interest' => 'web']);
        $yes = $this->member('255712000001', ['topics' => ['training'], 'profile' => ['level' => 'beginner', 'interests' => ['web', 'data']]]);
        $this->member('255712000002', ['topics' => ['training'], 'profile' => ['level' => 'working', 'interests' => ['web']]]);
        $this->member('255712000003', ['topics' => ['training'], 'profile' => ['level' => 'beginner', 'interests' => ['mobile']]]);
        $this->member('255712000004', ['topics' => ['training'], 'profile' => ['level' => 'beginner', 'interests' => ['web']], 'unsubscribed_at' => now()]);
        $this->withSession($this->owner())->post("/admin/learning/courses/{$c->id}/lessons", ['title' => 'HTML ni nini', 'body' => 'Maelezo', 'publish' => 'now', 'tell_learners' => '1'])->assertRedirect();
        $msg = CampaignMessage::sole();
        $this->assertSame('draft', $msg->status);
        $this->assertSame([$yes->id], $msg->audience()->pluck('id')->all());
        $this->assertSame([], $this->sms, 'Staff check it before it goes out');
        $this->get('/admin/messages/'.$msg->id)->assertOk()->assertSee('Complete beginner');
    }

    public function test_admin_writes_and_schedules_and_staff_need_the_area(): void
    {
        $this->withSession($this->owner())->get('/admin/learning')->assertOk();
        $this->post('/admin/learning/courses', ['title' => 'Stop', 'lang' => 'sw', 'drip_days' => 2, 'status' => 'published', 'sort' => ''])->assertRedirect();
        $c = LearnCourse::sole();
        $this->assertNotSame('stop', $c->slug);
        $this->get("/admin/learning/courses/{$c->id}")->assertOk();
        $this->get("/admin/learning/courses/{$c->id}/lessons/new")->assertOk();
        $this->post("/admin/learning/courses/{$c->id}/lessons", ['title' => 'Somo', 'publish' => 'later', 'publish_at' => '2027-01-10T09:00'])->assertRedirect();
        $l = LearnLesson::sole();
        $this->assertSame('2027-01-10 06:00', $l->published_at->format('Y-m-d H:i'), 'Entered in Tanzania time');
        $this->get("/admin/learning/lessons/{$l->id}")->assertOk()->assertSee('2027-01-10T09:00');
        $this->get($l->url())->assertOk()->assertSee('only staff can see this lesson');

        $role = Role::create(['name' => 'Teacher', 'permissions' => ['learning' => 'view']]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'T', 'email' => 't@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->flushSession();
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);
        $this->get('/admin/learning')->assertOk();
        $this->get("/admin/learning/courses/{$c->id}")->assertOk();
        $this->post('/admin/learning/courses', ['title' => 'X', 'lang' => 'sw', 'drip_days' => 2, 'status' => 'draft'])->assertForbidden();
        $this->post("/admin/learning/lessons/{$l->id}/announce")->assertForbidden();
    }
}

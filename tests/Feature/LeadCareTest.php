<?php

namespace Tests\Feature;

use App\Models\ClientOrder;
use App\Models\Earning;
use App\Models\HubAgent;
use App\Models\InstallEvent;
use App\Models\LearnCourse;
use App\Models\LearnLesson;
use App\Models\Lead;
use App\Models\Post;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Support\Phone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadCareTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k|1', 'hub.owner_phone' => '255745814072']);
        Http::fake(['*' => Http::response(['status' => 'success'])]);
    }

    private function owner(): self
    {
        return $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function sentTo(string $phone): int
    {
        return Http::recorded(fn ($r) => $r['to'] === $phone)->count();
    }

    private function eat(string $t): Carbon
    {
        return Carbon::parse($t, 'Africa/Dar_es_Salaam')->utc();
    }

    public function test_call_by_is_two_office_hours_away(): void
    {
        $by = fn ($t) => Lead::callBy($this->eat($t))->timezone('Africa/Dar_es_Salaam')->format('D H:i');
        $this->assertSame('Wed 12:00', $by('2026-12-16 10:00'));
        $this->assertSame('Wed 10:00', $by('2026-12-16 05:30'));
        $this->assertSame('Thu 09:00', $by('2026-12-16 17:00'));
        $this->assertSame('Mon 10:00', $by('2026-12-19 18:30'));   // Saturday evening waits for Monday
        $this->assertSame('Mon 10:00', $by('2026-12-20 12:00'));
    }

    public function test_one_reply_a_day_per_number_with_nothing_the_visitor_typed(): void
    {
        $this->post('/lead', ['name' => 'Asha', 'phone' => '0754000111', 'source' => 'tool']);
        $this->assertSame(0, $this->sentTo('255754000111'), 'off at first');

        Setting::put('switch.lead_reply', '1');
        $this->post('/lead', ['name' => 'PESA BURE bit.ly/x', 'phone' => '0754000111', 'source' => 'tool']);
        $this->post('/lead', ['name' => 'Asha', 'phone' => '0754000111', 'source' => 'tool']);
        $this->assertSame(1, $this->sentTo('255754000111'));
        Http::assertNotSent(fn ($r) => str_contains($r['message'], 'bit.ly'));
    }

    public function test_followups_go_out_three_times_and_stop_when_answered_bought_or_asked(): void
    {
        Carbon::setTestNow($this->eat('2026-12-16 12:00'));
        $this->post('/lead', ['phone' => '0754000111', 'source' => 'tool']);
        $this->assertNull(Lead::sole()->followup_at, 'off at first');

        Setting::put('switch.lead_followups', '1');
        $phones = ['0754000112', '0754000113', '0754000114', '0754000115'];
        foreach ($phones as $p) {
            $this->post('/lead', ['phone' => $p, 'source' => 'tool', 'product' => 'rehopos']);
        }
        $lead = fn ($p) => Lead::where('phone', Phone::normalise($p))->first();
        $days = ['2026-12-17', '2026-12-19', '2026-12-23', '2026-12-30'];
        foreach ($days as $i => $d) {
            Carbon::setTestNow($this->eat("$d 07:00"));
            $this->artisan('hub:lead-watch');
            $this->assertSame(min($i, 3), $this->sentTo('255754000112'), 'never before 9 in the morning');
            Carbon::setTestNow($this->eat("$d 10:05"));
            $this->artisan('hub:lead-watch');
            $this->artisan('hub:lead-watch');
            if ($i === 0) {
                $lead('0754000113')->update(['status' => 'contacted']);
                Lead::create(['source' => 'purchase', 'phone' => '255754000114', 'product' => 'rehopos', 'status' => 'won']);
                $code = $lead('0754000115')->stopCode();
                $this->get('/x/'.$code)->assertOk()->assertSee('Ndiyo, acha');
                $this->assertFalse(Lead::stopped('255754000115'), 'opening the page stops nothing');
                $this->post('/x/'.$code)->assertRedirect('/x/'.$code);
                $this->get('/x/'.$code)->assertSee('Tumeacha');
            }
        }
        $this->assertSame([3, 1, 1, 1], array_map(fn ($p) => $this->sentTo(Phone::normalise($p)), $phones));
        $this->get('/x/1-00000000')->assertNotFound();
        Http::assertSent(fn ($r) => str_contains($r['message'], '/x/') && mb_strlen($r['message']) <= 160);
        foreach ([null, 'rehopos', 'pillpointone', 'daycare', 'pushsms'] as $product) {
            foreach (['sw', 'en'] as $lang) {
                foreach (['tool', 'download'] as $source) {
                    for ($s = 0; $s < 3; $s++) {
                        $l = (new Lead(['lang' => $lang, 'product' => $product ?? ($source === 'download' ? 'rehopos' : null), 'source' => $source, 'phone' => '255754000111']))->forceFill(['id' => 12345]);
                        $this->assertLessThanOrEqual(160, mb_strlen($t = app(\App\Services\LeadCare::class)->text($l, $s)), $t);
                    }
                }
            }
        }
    }

    public function test_owner_hears_once_about_people_nobody_called(): void
    {
        Setting::put('switch.leads_sms', '1');
        Carbon::setTestNow($this->eat('2026-12-16 10:00'));
        Lead::create(['source' => 'tool', 'name' => 'Asha', 'phone' => '255754000111']);
        Carbon::setTestNow($this->eat('2026-12-17 09:05'));
        $this->artisan('hub:lead-watch');
        $this->assertSame(0, $this->sentTo('255745814072'));
        Carbon::setTestNow($this->eat('2026-12-17 11:05'));
        $this->artisan('hub:lead-watch');
        $this->artisan('hub:lead-watch');
        $this->assertSame(1, $this->sentTo('255745814072'));
    }

    public function test_home_shows_who_to_call_with_the_message_ready(): void
    {
        $l = Lead::create(['source' => 'tool', 'name' => 'Asha Juma', 'phone' => '255754000111', 'product' => 'rehopos', 'lang' => 'sw']);
        $this->owner()->get('/admin')->assertOk()->assertSee('Who to call now')->assertSee('wa.me/255754000111?text=Habari%20Asha', false);
        $this->owner()->post('/admin/leads/'.$l->id, ['status' => 'contacted']);
        $this->assertNotNull($l->fresh()->contacted_at);
        $this->owner()->get('/admin')->assertDontSee('Who to call now');
    }

    public function test_neighbours_can_leave_a_number_and_get_no_sms(): void
    {
        foreach (['+254 712 345 678' => '254712345678', '00256 772 345 678' => '256772345678', '+250788123456' => '250788123456', '+25779123456' => '25779123456',
            '+243 812 345 678' => '243812345678', '+211912345678' => '211912345678', '+254 0712 345 678' => '254712345678', '0712345678' => '255712345678', '+447911123456' => null, '+25471234567' => null] as $in => $out) {
            $this->assertSame($out, Phone::international((string) $in), (string) $in);
        }
        $this->assertNull(Phone::normalise('+254712345678'));

        Setting::put('switch.lead_reply', '1');
        Setting::put('switch.lead_followups', '1');
        $this->post('/lead', ['phone' => '+254 712 345 678', 'lang' => 'en', 'source' => 'solution'])->assertSessionHas('lead_ok', 'Thank you! We will write to you on WhatsApp soon.');
        $l = Lead::sole();
        $this->assertSame(['KE', null], [$l->country, $l->followup_at]);
        $this->assertSame(0, $this->sentTo('254712345678'));
        $this->post('/lead', ['phone' => '0712345678', 'source' => 'tool']);
        $this->owner()->get('/admin/leads?country=KE')->assertOk()->assertSee('254712345678')->assertDontSee('255712345678');
    }

    public function test_the_post_that_brought_a_visitor_is_credited(): void
    {
        Post::create(['type' => 'social', 'code' => 'KD01', 'slug' => 'kd01', 'product' => 'rehopos', 'title' => 'x', 'status' => 'published', 'cta' => 'products']);
        $this->get('/go/KD01')->assertCookie('reho_post', 'KD01');
        $this->withCookie('reho_post', 'KD01')->post('/lead', ['phone' => '0712345678', 'source' => 'tool']);
        $this->assertSame('KD01', Lead::sole()->ref);
    }

    public function test_visits_are_counted_without_personal_links_or_bots(): void
    {
        $ua = ['User-Agent' => 'Mozilla/5.0 (Linux; Android 12)'];
        $this->get('/sw/', $ua);
        $this->get('/sw/', $ua);
        $this->get('/sw/', ['User-Agent' => 'Googlebot/2.1']);
        $this->owner()->get('/admin', $ua);
        $l = Lead::create(['source' => 'tool', 'phone' => '255754000111']);
        $this->get('/x/'.$l->stopCode(), $ua);
        $this->get('/nothing-here', $ua);
        $this->assertSame(['/sw' => 2], DB::table('daily_visits')->pluck('n', 'page')->map(fn ($n) => (int) $n)->all());
        foreach (DB::getSchemaBuilder()->getColumnListing('daily_visits') as $c) {
            $this->assertContains($c, ['id', 'day', 'page', 'n']);
        }
    }

    public function test_money_page_adds_up_and_is_for_the_owner(): void
    {
        InstallEvent::create(['event' => 'licence_bought', 'machine_hash' => str_repeat('a', 64), 'product' => 'rehopos', 'amount_tzs' => 30000, 'happened_at' => now()]);
        $o = ClientOrder::create(['kind' => 'setup', 'title' => 'Setup', 'client_name' => 'Asha', 'phone' => '255754000111', 'amount_tzs' => 50000, 'status' => 'sent', 'pay_token' => str_repeat('a', 32)]);
        app(\App\Services\ClientOrders::class)->payByHand($o, 'cash');
        $r = ClientOrder::create(['kind' => 'setup', 'title' => 'Setup', 'client_name' => 'Juma', 'phone' => '255754000112', 'amount_tzs' => 70000, 'status' => 'sent', 'pay_token' => str_repeat('b', 32)]);
        app(\App\Services\ClientOrders::class)->payByHand($r, 'cash');
        $r->update(['status' => 'refunded']);
        $this->get('/admin/money')->assertRedirect();
        $this->owner()->get('/admin/money')->assertOk()->assertViewHas('total', 80000)
            ->assertViewHas('bySource', fn ($s) => $s['licences'] === 30000 && $s['orders'] === 50000)
            ->assertViewHas('byWeek', fn ($w) => $w->count() === 8 && $w->last()['total'] === 80000);
    }

    public function test_customers_bring_customers_only_when_a_reward_is_set(): void
    {
        $m = Subscriber::create(['name' => 'Asha', 'phone' => '255754000111', 'lang' => 'sw', 'topics' => [], 'confirmed_at' => now()]);
        Setting::put('switch.agents', '1');
        Setting::put('switch.referrals', '1');
        $this->get('/sw/alika')->assertNotFound();
        Setting::put('agents.customer', '5');
        Setting::put('agents.flat', '20');
        $this->get('/sw/alika')->assertOk()->assertDontSee('5%');
        $in = ['member_id' => $m->id, 'member_since' => time()];
        $this->withSession($in)->post('/sw/alika')->assertRedirect('/sw/agent');
        $a = HubAgent::sole();
        $this->assertSame('customer', $a->kind);
        $this->withSession($in)->get('/sw/agent')->assertOk()->assertSee($a->code)->assertDontSee('Sajili mteja');
        $this->withSession($in)->post('/sw/agent/client', ['name' => 'x', 'phone' => '0754000222', 'need' => 'x'])->assertForbidden();

        foreach (['255754000222' => 2500, '255754000111' => 0] as $phone => $reward) {   // never for their own order
            $o = ClientOrder::create(['kind' => 'setup', 'title' => 'Setup', 'client_name' => 'J', 'phone' => (string) $phone, 'amount_tzs' => 50000, 'status' => 'sent', 'pay_token' => md5((string) $phone), 'hub_agent_id' => $a->id]);
            app(\App\Services\ClientOrders::class)->payByHand($o, 'cash');
            $this->assertSame($reward, (int) Earning::where('client_order_id', $o->id)->sum('amount_tzs'));
        }
    }

    public function test_an_existing_customer_can_be_linked_to_an_agent_once(): void
    {
        $make = fn ($p) => HubAgent::create(['subscriber_id' => Subscriber::create(['name' => 'A', 'phone' => $p, 'lang' => 'sw', 'topics' => []])->id, 'code' => HubAgent::newCode(), 'status' => 'active']);
        [$a, $b] = [$make('255754000001'), $make('255754000002')];
        $l = Lead::create(['source' => 'contact', 'phone' => '255754000111']);
        $o = ClientOrder::create(['kind' => 'setup', 'title' => 'S', 'client_name' => 'J', 'phone' => '255754000111', 'amount_tzs' => 5000, 'status' => 'sent', 'pay_token' => str_repeat('c', 32)]);
        $this->owner()->post("/admin/agents/{$a->id}/clients", ['phone' => '0754000111'])->assertSessionHas('status');
        $this->assertSame([$a->id, $a->id], [(int) $l->fresh()->hub_agent_id, (int) $o->fresh()->hub_agent_id]);
        $this->owner()->post("/admin/agents/{$b->id}/clients", ['phone' => '0754000111'])->assertSessionHasErrors('phone');
        $this->owner()->get("/admin/agents/{$a->id}")->assertOk()->assertSee('Link a customer we already had');
    }

    public function test_bounced_addresses_and_lesson_pictures(): void
    {
        Setting::put('switch.subscriber_email', '1');
        $s = Subscriber::create(['phone' => '255754000111', 'email' => 'asha@example.com', 'email_ok' => true, 'lang' => 'sw', 'topics' => [], 'confirmed_at' => now()]);
        $this->owner()->post('/admin/subscribers/bounced', ['emails' => "Undelivered Mail: <Asha@example.com>: 550 no such user"])->assertSessionHas('status');
        $this->assertFalse((bool) $s->fresh()->email_ok);
        $this->assertNotNull($s->fresh()->email_bounced_at);
        $this->owner()->get('/admin/subscribers')->assertOk()->assertSee('email does not arrive');

        $c = LearnCourse::create(['slug' => 'duka', 'lang' => 'sw', 'title' => 'Duka', 'status' => 'published']);
        $this->owner()->post("/admin/learning/courses/{$c->id}/lessons", ['title' => 'Stoo', 'body' => "Mwanzo\n\n[picture]\n\nMwisho", 'publish' => 'now',
            'picture' => UploadedFile::fake()->image('a.jpg', 40, 40), 'picture_text' => 'Rafu ya duka'])->assertSessionHasNoErrors();
        $body = LearnLesson::sole()->body;
        $this->assertMatchesRegularExpression('#Mwanzo\s+!\[Rafu ya duka\]\(https?://[^)]+/media/learn/somo-[a-z0-9]{12}\.jpg\)\s+Mwisho#', $body);
        @unlink(public_path('media/learn/'.basename(rtrim(preg_replace('/.*\((.*)\).*/s', '$1', $body)))));
        $this->owner()->post("/admin/learning/courses/{$c->id}/lessons", ['title' => 'x', 'publish' => 'draft', 'picture' => UploadedFile::fake()->create('a.php', 5, 'text/x-php')])->assertSessionHasErrors('picture');
    }
}

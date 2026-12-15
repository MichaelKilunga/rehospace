<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\CampaignMessage;
use App\Models\Role;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class SubscribersTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, array{to: string, message: string}> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            $this->sms[] = ['to' => $r['to'], 'message' => $r['message']];

            return Http::response(['status' => 'success']);
        }, '*' => Http::response('ok')]);
        Setting::put('switch.subscribers', '1');
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    private function code(): string
    {
        preg_match('/(\d{6})/', end($this->sms)['message'], $m);

        return $m[1];
    }

    private function join(string $phone, array $topics, string $lang = 'sw', array $extra = []): Subscriber
    {
        $pre = $lang === 'sw' ? '/sw' : '';
        $this->post("$pre/join", ['name' => 'Mwana', 'phone' => $phone, 'topics' => $topics] + $extra)->assertRedirect("$pre/join/confirm");
        $this->post("$pre/join/confirm", ['code' => $this->code()])->assertOk();

        return Subscriber::where('phone', \App\Support\Phone::normalise($phone))->firstOrFail();
    }

    public function test_join_needs_the_sms_code_and_saves_nothing_before(): void
    {
        $this->get('/sw/join')->assertOk()->assertSee('Jiunge na Familia ya RehoSpace')->assertSee('Mafunzo na ajira');
        $this->post('/sw/join', ['name' => 'Amina', 'phone' => '0712 345 678', 'topics' => ['pillpointone', 'offers'], 'ref' => 'rp01'])
            ->assertRedirect('/sw/join/confirm');

        $this->assertSame(0, Subscriber::count(), 'Nothing is saved until the code is right');
        $this->assertSame('255712345678', $this->sms[0]['to']);
        $this->assertStringContainsString('code yako ni', $this->sms[0]['message']);

        $this->get('/sw/join/confirm')->assertOk()->assertSee('+255 712 *** 678', false);
        $this->post('/sw/join/confirm', ['code' => '000000'])->assertSessionHas('error');
        $this->post('/sw/join/confirm', ['code' => $this->code()])->assertOk()->assertSee('Karibu kwenye Familia');

        $s = Subscriber::sole();
        $this->assertSame(['pillpointone', 'offers'], $s->topics);
        $this->assertSame('RP01', $s->ref);
        $this->assertSame('sw', $s->lang);
        $this->assertTrue($s->isActive());
        $this->assertSame(1, AuditLog::where('action', 'subscriber.joined')->count());
    }

    public function test_joining_again_updates_the_same_person(): void
    {
        $this->join('0712000001', ['rehopos']);
        $s = $this->join('0712 000 001', ['daycare', 'offers'], 'en');
        $this->assertSame(1, Subscriber::count());
        $this->assertSame(['daycare', 'offers'], $s->topics);
        $this->assertSame('en', $s->lang);
    }

    public function test_learner_form_on_careers_saves_training_and_profile(): void
    {
        $this->get('/sw/careers')->assertOk()->assertSee('/sw/join?learner=1', false);
        $this->get('/sw/join?learner=1')->assertOk()->assertSee('Kiwango chako');

        $this->post('/sw/join', ['learner' => 1, 'name' => 'Baraka', 'phone' => '0754000111'])->assertSessionHasErrors(['level', 'situation']);
        $s = $this->join('0754000111', ['offers'], 'sw', ['learner' => 1, 'level' => 'beginner', 'interests' => ['web', 'mobile'], 'situation' => 'student', 'mode' => 'online', 'school' => 'SUA']);

        $this->assertSame('learner', $s->source);
        $this->assertEqualsCanonicalizing(['offers', 'training'], $s->topics);
        $this->assertSame(['level' => 'beginner', 'interests' => ['web', 'mobile'], 'situation' => 'student', 'mode' => 'online', 'school' => 'SUA'], $s->profile);
    }

    public function test_bots_and_bad_input_are_stopped(): void
    {
        $this->post('/sw/join', ['name' => 'Bot', 'phone' => '0712345678', 'topics' => ['offers'], 'website' => 'x'])->assertRedirect('/sw/join/confirm');
        $this->post('/sw/join', ['name' => 'A', 'phone' => '12345', 'topics' => ['offers']])->assertSessionHasErrors('phone');
        $this->post('/sw/join', ['name' => 'A', 'phone' => '0712345678'])->assertSessionHasErrors('topics');
        $this->post('/sw/join', ['name' => 'A', 'phone' => '0712345678', 'topics' => ['casino']])->assertSessionHasErrors('topics.0');
        $this->assertSame([], $this->sms);
    }

    public function test_a_number_gets_at_most_three_codes_an_hour(): void
    {
        for ($i = 0; $i < 3; $i++) {
            $this->post('/sw/join', ['name' => 'A', 'phone' => '0712345678', 'topics' => ['offers']])->assertRedirect('/sw/join/confirm');
        }
        $this->post('/sw/join', ['name' => 'A', 'phone' => '0712345678', 'topics' => ['offers']])->assertSessionHasErrors('phone');
        $this->assertCount(3, $this->sms);
    }

    public function test_switch_off_hides_pages_menu_and_bands(): void
    {
        $this->get('/')->assertSee('/familia', false)->assertSee('join-band', false);
        $this->get('/sw/')->assertSee('href="/sw/familia"', false);
        $this->get('/sw/familia')->assertOk()->assertSee('Jiunge kama mwanafunzi')->assertSee('https://pillpointone.com/login', false);
        $this->get('/sw/')->assertSee('nav-login', false)->assertSee('Ingia</a>', false);
        $this->get('/blog')->assertDontSee('{{NAV_LOGIN}}', false);
        $m = Subscriber::create(['phone' => '255712000099', 'topics' => [], 'confirmed_at' => now()]);
        $this->withSession(['member_id' => $m->id, 'member_since' => time()])->get('/')->assertSee('Account</a>', false);
        $this->flushSession();
        $m->delete();

        Setting::put('switch.subscribers', '0');
        $this->get('/')->assertDontSee('/familia', false)->assertDontSee('join-band', false);
        $this->get('/careers')->assertDontSee('learner=1', false);
        $this->get('/')->assertDontSee('nav-login', false);
        $this->get('/familia')->assertNotFound();
        $this->get('/join')->assertNotFound();
        $this->post('/join', ['name' => 'A', 'phone' => '0712345678', 'topics' => ['offers']])->assertNotFound();
        $this->get('/stop')->assertNotFound(); // nobody to stop
    }

    public function test_stop_by_sms_code_and_unknown_numbers_get_no_sms(): void
    {
        $s = $this->join('0712000002', ['offers']);
        $this->sms = [];

        $this->get('/acha')->assertRedirect('/sw/stop');
        $this->post('/sw/stop', ['phone' => '0754 999 999'])->assertRedirect('/sw/stop/confirm');
        $this->assertSame([], $this->sms);
        $this->post('/sw/stop/confirm', ['code' => '123456'])->assertSessionHas('error');

        $this->post('/sw/stop', ['phone' => '0712 000 002'])->assertRedirect('/sw/stop/confirm');
        $this->post('/sw/stop/confirm', ['code' => $this->code()])->assertOk()->assertSee('Umeondolewa');
        $this->assertNotNull($s->fresh()->unsubscribed_at);

        // Stopping still works with the sign-up switch off while members exist.
        Setting::put('switch.subscribers', '0');
        $this->join_off_check();
    }

    private function join_off_check(): void
    {
        Subscriber::create(['phone' => '255712000003', 'topics' => ['offers'], 'confirmed_at' => now()]);
        $this->get('/stop')->assertOk();
    }

    public function test_message_reaches_only_its_topic_skips_stopped_people_and_carries_the_stop_line(): void
    {
        $a = Subscriber::create(['name' => 'A', 'phone' => '255712000010', 'lang' => 'sw', 'topics' => ['pillpointone'], 'confirmed_at' => now()]);
        $b = Subscriber::create(['name' => 'B', 'phone' => '255712000011', 'lang' => 'en', 'topics' => ['pillpointone', 'offers'], 'confirmed_at' => now()]);
        Subscriber::create(['name' => 'C', 'phone' => '255712000012', 'lang' => 'sw', 'topics' => ['rehopos'], 'confirmed_at' => now()]);
        Subscriber::create(['name' => 'D', 'phone' => '255712000013', 'lang' => 'sw', 'topics' => ['pillpointone']]); // never confirmed
        Subscriber::create(['name' => 'E', 'phone' => '255712000014', 'lang' => 'sw', 'topics' => ['pillpointone'], 'confirmed_at' => now(), 'unsubscribed_at' => now()]);

        $this->withSession($this->owner())->post('/admin/messages', ['title' => 'Ofa PPO', 'sms_text' => 'Ofa mpya ya PillPointOne wiki hii.', 'topics' => ['pillpointone'], 'lang' => 'all'])
            ->assertRedirect();
        $m = CampaignMessage::sole();
        $this->get("/admin/messages/{$m->id}")->assertOk()->assertSee('Send to 2');

        $this->post("/admin/messages/{$m->id}/send")->assertRedirect();
        $this->assertSame('sending', $m->fresh()->status);

        $b->update(['unsubscribed_at' => now()]); // stops after the send button, before the batch runs
        $this->artisan('hub:send-messages')->assertSuccessful();

        $sent = collect($this->sms);
        $this->assertSame(['255712000010'], $sent->pluck('to')->all());
        $this->assertStringEndsWith("\nKuacha: rehospace.com/acha", $sent[0]['message']);
        $m->refresh();
        $this->assertSame(['sent', 2, 1, 1], [$m->status, $m->recipients, $m->sent_count, $m->skipped_count]);

        $this->artisan('hub:send-messages');
        $this->assertCount(1, $this->sms, 'Never sent twice');
        $this->post("/admin/messages/{$m->id}/send")->assertStatus(422);
    }

    public function test_english_members_get_the_english_stop_line(): void
    {
        Subscriber::create(['phone' => '255712000020', 'lang' => 'en', 'topics' => ['offers'], 'confirmed_at' => now()]);
        $m = CampaignMessage::create(['title' => 'T', 'sms_text' => 'News.', 'lang' => 'all']);
        $this->withSession($this->owner())->post("/admin/messages/{$m->id}/send");
        $this->artisan('hub:send-messages');
        $this->assertSame("News.\nTo stop: rehospace.com/stop", $this->sms[0]['message']);
    }

    public function test_too_long_messages_and_the_daily_limit_are_refused(): void
    {
        $this->withSession($this->owner())->post('/admin/messages', ['title' => 'Long', 'sms_text' => str_repeat('a', 480), 'lang' => 'all'])
            ->assertSessionHasErrors('sms_text');

        foreach (range(30, 34) as $i) {
            Subscriber::create(['phone' => "2557120000$i", 'topics' => ['offers'], 'confirmed_at' => now()]);
        }
        $this->post('/admin/messages/daily-limit', ['limit' => 4]);
        $m = CampaignMessage::create(['title' => 'T', 'sms_text' => 'Habari.', 'lang' => 'all']);
        $this->post("/admin/messages/{$m->id}/send")->assertSessionHas('error', fn ($e) => str_contains($e, 'limit'));
        $this->assertSame('draft', $m->fresh()->status);
    }

    public function test_staff_need_the_right_level_and_big_sends_alert_the_owner(): void
    {
        Setting::put('switch.staff_access', '1');
        config(['hub.subscribers.staff_alert_over' => 1]);
        $role = Role::create(['name' => 'Comms', 'permissions' => ['subscribers' => 'view', 'messages' => 'edit']]);
        $user = User::create(['name' => 'Neema', 'email' => 'neema@example.test', 'password' => Hash::make('Kazi-Njema-2027'), 'role_id' => $role->id, 'active' => true]);
        Subscriber::create(['phone' => '255712000040', 'topics' => ['offers'], 'confirmed_at' => now()]);
        Subscriber::create(['phone' => '255712000041', 'topics' => ['offers'], 'confirmed_at' => now()]);

        $this->post('/admin/login/password', ['email' => 'neema@example.test', 'password' => 'Kazi-Njema-2027']);
        $this->get('/admin/subscribers')->assertOk()->assertDontSee('Download CSV');
        $this->get('/admin/subscribers.csv')->assertForbidden();
        $this->post('/admin/messages/daily-limit', ['limit' => 99999])->assertForbidden();

        $this->post('/admin/messages', ['title' => 'Habari', 'sms_text' => 'Habari njema.', 'lang' => 'all'])->assertRedirect();
        $m = CampaignMessage::sole();
        $this->post("/admin/messages/{$m->id}/send")->assertRedirect();
        $this->assertSame($user->id, $m->fresh()->sent_by);
        $this->assertTrue(collect($this->sms)->contains(fn ($s) => $s['to'] === '255745814072' && str_contains($s['message'], 'Neema is sending')));

        $role->update(['permissions' => ['subscribers' => 'none', 'messages' => 'view']]);
        $this->get('/admin/subscribers')->assertForbidden();
        $this->get('/admin/messages')->assertOk()->assertDontSee('New message');
        $this->get('/admin/messages/new')->assertForbidden();
    }

    public function test_owner_sees_the_list_filters_and_safe_csv(): void
    {
        Subscriber::create(['name' => '=cmd()', 'phone' => '255712000050', 'topics' => ['training'], 'source' => 'learner',
            'profile' => ['level' => 'beginner', 'interests' => ['web']], 'confirmed_at' => now(), 'ref' => 'RP01']);
        Subscriber::create(['name' => 'Juma', 'phone' => '255712000051', 'topics' => ['rehopos'], 'confirmed_at' => now()]);

        $this->withSession($this->owner())->get('/admin/subscribers')->assertOk()->assertSee('Juma')->assertSee('RP01 1');
        $this->get('/admin/subscribers?interest=web')->assertOk()->assertDontSee('Juma');
        $this->get('/admin/subscribers?topic=rehopos')->assertOk()->assertSee('Juma');
        $csv = $this->get('/admin/subscribers.csv')->assertOk()->streamedContent();
        $this->assertStringContainsString("'=cmd()", $csv);

        $juma = Subscriber::where('name', 'Juma')->first();
        $this->post("/admin/subscribers/{$juma->id}/delete")->assertRedirect();
        $this->assertNull($juma->fresh());
    }

    public function test_sitemap_and_post_page_link_to_join(): void
    {
        $xml = $this->get('/sitemap.xml')->getContent();
        $this->assertStringContainsString('https://rehospace.com/sw/join', $xml);
        $this->assertStringContainsString('https://rehospace.com/familia', $xml);
    }
}

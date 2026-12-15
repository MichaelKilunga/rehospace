<?php

namespace Tests\Feature;

use App\Models\CampaignMessage;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Services\FamiliaMail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SubscriberEmailTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<int, string> */
    private array $sms = [];

    protected function setUp(): void
    {
        parent::setUp();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255700000001', 'hub.owner_email' => 'owner@example.test', 'hub.mail.mailer' => 'array', 'site.url' => 'https://rehospace.com']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            $this->sms[] = $r['message'];

            return Http::response(['status' => 'success']);
        }, '*' => Http::response('ok')]);
        Setting::put('switch.subscribers', '1');
        Setting::put('switch.subscriber_email', '1');
    }

    private function owner(): array
    {
        return ['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0];
    }

    private function mails()
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage());
    }

    private function member(int $n, array $extra = []): Subscriber
    {
        return Subscriber::create($extra + ['name' => "M$n", 'phone' => '2557120001'.str_pad((string) $n, 2, '0', STR_PAD_LEFT), 'email' => "m$n@example.test",
            'email_ok' => true, 'lang' => 'sw', 'topics' => ['offers'], 'confirmed_at' => now()]);
    }

    private function join(array $extra = []): Subscriber
    {
        $this->post('/sw/join', $extra + ['name' => 'Win cash http://evil.test', 'phone' => '0712000001', 'email' => 'Asha@Example.test', 'topics' => ['offers']])->assertRedirect('/sw/join/confirm');
        preg_match('/(\d{6})/', end($this->sms), $m);
        $this->post('/sw/join/confirm', ['code' => $m[1]])->assertOk();

        return Subscriber::where('phone', '255712000001')->sole();
    }

    private function path(string $text): string
    {
        preg_match('#https://rehospace\.com(/\S*familia/email/\S+)#', $text, $m);

        return $m[1];
    }

    public function test_an_email_is_used_only_after_its_owner_presses_the_button(): void
    {
        $s = $this->join();
        $this->assertFalse($s->email_ok);
        $this->artisan('hub:send-messages')->assertSuccessful();
        $this->artisan('hub:send-messages');
        $this->assertCount(1, $this->mails(), 'One link, once');
        $mail = $this->mails()[0];
        $this->assertSame('asha@example.test', $mail->getTo()[0]->getAddress());
        $this->assertSame('noreply@rehospace.com', $mail->getFrom()[0]->getAddress());
        $this->assertStringNotContainsString('evil.test', $mail->getTextBody().$mail->getHtmlBody());

        $path = $this->path($mail->getTextBody());
        $this->get($path)->assertOk()->assertSee('Ndiyo, nitumieni');
        $this->assertFalse($s->fresh()->email_ok, 'Opening the link alone does nothing');
        $this->post(substr($path, 0, -1).(str_ends_with($path, 'a') ? 'b' : 'a'))->assertStatus(410);
        $this->post($path)->assertOk()->assertSee('imethibitishwa');
        $this->assertTrue($s->fresh()->email_ok);

        // Joining again with the same address keeps it; a new address must be confirmed again.
        $this->assertTrue($this->join()->email_ok);
        $this->assertFalse($this->join(['email' => 'new@example.test'])->email_ok);
        $this->post($path)->assertStatus(410);
    }

    public function test_the_confirm_link_expires(): void
    {
        $this->join();
        $this->artisan('hub:send-messages');
        $path = $this->path($this->mails()[0]->getTextBody());
        $this->travel(8)->days();
        $this->get($path)->assertStatus(410);
        $this->post($path)->assertStatus(410);
        $this->assertFalse(Subscriber::sole()->email_ok);
    }

    public function test_a_message_goes_to_confirmed_emails_only_once_with_stop_headers(): void
    {
        $a = $this->member(1);
        $this->member(2, ['email' => 'm1@example.test']);          // same address, other phone: one copy
        $this->member(3, ['email_ok' => false, 'email_confirm_sent_at' => now()]);
        $this->member(4, ['unsubscribed_at' => now()]);
        $this->member(5, ['topics' => ['rehopos']]);
        $late = $this->member(6);

        $this->withSession($this->owner())->post('/admin/messages', ['title' => 'Habari', 'email_subject' => 'Habari mpya', 'email_body' => "## Karibu\n\n<script>x</script>\n\n**Ofa** [hapa](https://rehospace.com/blog)", 'topics' => ['offers'], 'lang' => 'all'])->assertRedirect();
        $m = CampaignMessage::sole();
        $this->assertNull($m->sms_text);
        $this->get("/admin/messages/{$m->id}")->assertOk()->assertSee('0 by SMS, 2 by email')->assertDontSee('<script>x</script>', false);
        $this->post("/admin/messages/{$m->id}/send")->assertRedirect();
        $late->update(['email_ok' => false, 'email_confirm_sent_at' => now()]);                       // stops before the batch runs
        $this->artisan('hub:send-messages');
        $this->artisan('hub:send-messages');

        $this->assertSame([], $this->sms);
        $this->assertCount(1, $this->mails());
        $mail = $this->mails()[0];
        $this->assertStringContainsString('<strong>Ofa</strong>', $mail->getHtmlBody());
        $this->assertStringNotContainsString('<script>', $mail->getHtmlBody());
        $this->assertSame('List-Unsubscribe=One-Click', $mail->getHeaders()->get('List-Unsubscribe-Post')->getBodyAsString());
        $m->refresh();
        $this->assertSame(['sent', 2, 0, 2, 1, 1], [$m->status, $m->recipients, $m->sms_people, $m->email_people, $m->sent_count, $m->skipped_count]);
        $this->get("/admin/messages/{$m->id}")->assertOk()->assertSee('Email: 1 sent');

        // One-click stop: no session, works with the switches off, and for every phone using the address.
        $path = $this->path($mail->getTextBody());
        $this->assertSame(app(FamiliaMail::class)->stopUrl($a), 'https://rehospace.com'.$path);
        Setting::put('switch.subscribers', '0');
        $this->get($path)->assertOk()->assertSee('Ndiyo, acha');
        $this->assertTrue($a->fresh()->email_ok);
        $this->post($path, ['List-Unsubscribe' => 'One-Click'])->assertOk()->assertSee('Hutapokea tena');
        $this->assertSame(0, Subscriber::where('email', 'm1@example.test')->where('email_ok', true)->count());
        $this->assertNull($a->fresh()->unsubscribed_at, 'SMS goes on');
    }

    public function test_sms_and_email_together_limit_and_test_copy(): void
    {
        $this->member(1);
        $this->member(2);
        $this->withSession($this->owner())->post('/admin/messages', ['title' => 'T', 'email_subject' => 'Only a subject', 'lang' => 'all'])->assertSessionHasErrors('email_body');
        $this->post('/admin/messages', ['title' => 'T', 'lang' => 'all'])->assertSessionHasErrors('sms_text');
        $this->post('/admin/messages', ['title' => 'T', 'sms_text' => 'Habari.', 'email_subject' => 'S', 'email_body' => 'B', 'lang' => 'all'])->assertRedirect();
        $m = CampaignMessage::sole();

        $this->post("/admin/messages/{$m->id}/test-email")->assertSessionHas('status');
        $this->assertSame('owner@example.test', $this->mails()[0]->getTo()[0]->getAddress());

        $this->post('/admin/messages/daily-limit', ['limit' => 100, 'email_limit' => 1]);
        $this->post("/admin/messages/{$m->id}/send")->assertSessionHas('error', fn ($e) => str_contains($e, 'emails'));
        $this->post('/admin/messages/daily-limit', ['limit' => 100, 'email_limit' => 10]);
        $this->post("/admin/messages/{$m->id}/send")->assertSessionHas('status');
        $this->artisan('hub:send-messages');
        $this->assertCount(2, $this->sms);
        $this->assertCount(3, $this->mails());
        $this->assertSame(['sent', 2, 4], [$m->fresh()->status, $m->fresh()->recipients, $m->fresh()->sent_count]);
    }

    public function test_switch_off_sends_nothing_and_hides_the_fields(): void
    {
        Setting::put('switch.subscriber_email', '0');
        $this->join();
        $this->artisan('hub:send-messages');
        $this->assertCount(0, $this->mails());
        $this->member(9);
        $this->withSession($this->owner())->get('/admin/messages/new')->assertOk()->assertDontSee('Email subject');
        $m = CampaignMessage::create(['title' => 'T', 'email_subject' => 'S', 'email_body' => 'B', 'lang' => 'all']);
        $this->post("/admin/messages/{$m->id}/send")->assertSessionHas('error');
        $this->post("/admin/messages/{$m->id}/test-email")->assertStatus(422);
    }

    public function test_stopping_everything_stops_email_too(): void
    {
        $s = $this->member(1);
        $this->post('/sw/stop', ['phone' => $s->phone]);
        preg_match('/(\d{6})/', end($this->sms), $c);
        $this->post('/sw/stop/confirm', ['code' => $c[1]])->assertOk();
        $this->assertFalse($s->fresh()->email_ok);
    }
}

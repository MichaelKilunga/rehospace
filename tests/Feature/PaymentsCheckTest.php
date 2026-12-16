<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Setting;
use App\Support\PaymentRules;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaymentsCheckTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_listed_payment_says_yes_and_the_rest_do_not(): void
    {
        $want = [
            ['ada', 'awali', 'yes', 3], ['ada', 'shule', 'yes', 3], ['ada', 'kituo', 'maybe', 3],
            ['chakula', null, 'yes', 5], ['kodi', null, 'yes', 7], ['ukumbi', null, 'yes', 2], ['mafuta', null, 'yes', 2],
            ['usafiri', 'masafa', 'yes', 1], ['usafiri', 'mtandao', 'yes', 1], ['usafiri', 'maegesho', 'yes', 1], ['usafiri', 'daladala', 'no', null],
            ['utalii', null, 'yes', 6], ['magari', null, 'yes', 8], ['amcos', null, 'yes', 9],
            ['duka', 'mall', 'yes', 2], ['duka', 'mtaa', 'no', null], ['dawa', 'mall', 'yes', 2], ['dawa', 'mtaa', 'no', null],
            ['nyingine', null, 'maybe', null],
        ];
        foreach ($want as [$kind, $more, $is, $item]) {
            $a = PaymentRules::answer($kind, $more);
            $this->assertSame([$is, $item], [$a['is'], $a['item']], "$kind $more");
        }
        $this->assertNull(PaymentRules::answer('duka'));
        $this->assertNull(PaymentRules::answer('haipo'));
    }

    public function test_every_choice_opens_in_both_languages(): void
    {
        Setting::put('switch.payments_campaign', '1');
        foreach (['/sw/malipo-kidijitali', '/digital-payments'] as $page) {
            $this->get($page)->assertOk()->assertHeaderMissing('X-Robots-Tag');
            foreach (PaymentRules::KINDS as $kind => $k) {
                foreach (isset($k['ask']) ? array_keys($k['ask']) : [''] as $more) {
                    $this->get("$page?kwa=$kind&ni=$more")->assertOk()->assertSee('pc-answer', false);
                }
            }
        }
        $this->get('/sw/malipo-kidijitali?kwa=duka')->assertOk()->assertDontSee('pc-answer', false);
        $this->get('/sw/malipo-kidijitali?kwa[]=x')->assertOk();
        $this->get('/malipo')->assertRedirect('/sw/malipo-kidijitali');
    }

    public function test_the_two_languages_point_at_each_other(): void
    {
        Setting::put('switch.payments_campaign', '1');
        $sw = $this->get('/sw/malipo-kidijitali')->getContent();
        $this->assertStringContainsString('<link rel="canonical" href="https://rehospace.com/sw/malipo-kidijitali">', $sw);
        $this->assertStringContainsString('hreflang="en" href="https://rehospace.com/digital-payments"', $sw);
        $this->assertStringContainsString('<a href="/digital-payments" hreflang="en"', $sw);
        $en = $this->get('/digital-payments')->getContent();
        $this->assertStringContainsString('<a href="/sw/malipo-kidijitali" hreflang="sw"', $en);
        $this->assertStringContainsString('hreflang="sw" href="https://rehospace.com/sw/malipo-kidijitali"', $en);
        $this->assertStringNotContainsString('/sw/digital-payments', $en);
        $this->assertStringContainsString('<loc>https://rehospace.com/digital-payments</loc>', $this->get('/sitemap.xml')->getContent());
    }

    public function test_off_means_not_found(): void
    {
        $this->get('/digital-payments')->assertNotFound();
        $this->get('/sw/malipo-kidijitali')->assertNotFound();
        $this->assertStringNotContainsString('digital-payments', $this->get('/sitemap.xml')->getContent());
    }

    public function test_a_request_for_a_call_says_what_it_is_about(): void
    {
        $this->post('/lead', ['source' => 'payments', 'phone' => '0712345678', 'name' => 'Asha', 'about' => 'Hotel, restaurant or cafe', 'message' => 'Nina mgahawa'])->assertRedirect();
        $lead = Lead::sole();
        $this->assertSame('payments', $lead->source);
        $this->assertSame("About: Hotel, restaurant or cafe.\nNina mgahawa", $lead->message);
    }

    public function test_after_the_deadline_the_page_says_so(): void
    {
        Setting::put('switch.payments_campaign', '1');
        $this->travelTo('2026-12-31 18:00:00');
        $this->get('/digital-payments')->assertSee('have until 31 December 2026');
        $this->travelTo('2027-01-01 08:00:00');
        $this->get('/digital-payments')->assertSee('ended on 31 December 2026');
    }
}

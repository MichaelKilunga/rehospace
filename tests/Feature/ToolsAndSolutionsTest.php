<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ToolsAndSolutionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_sums_are_right(): void
    {
        $node = (new ExecutableFinder)->find('node');
        if (! $node) {
            $this->markTestSkipped('node is not installed');
        }
        $p = new Process([$node, '--test', base_path('tests/js/tools.test.cjs')]);
        $p->run();
        $this->assertSame(0, $p->getExitCode(), $p->getOutput().$p->getErrorOutput());
    }

    public function test_every_tool_opens_in_both_languages_and_is_off_at_first(): void
    {
        $this->get('/tools')->assertNotFound();
        $this->get('/sw/zana/faida')->assertNotFound();
        $this->assertStringNotContainsString('/tools', $this->get('/')->getContent());

        Setting::put('switch.tools', '1');
        $xml = $this->get('/sitemap.xml')->getContent();
        foreach (config('tools.tools') as $kind => $t) {
            foreach (['/tools/'.$t[0] => ['en', 'TZS'], '/sw/zana/'.$t[1] => ['sw', 'TZS']] as $url => [$lang]) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertStringContainsString('data-tool="'.$kind.'"', $html);
                $this->assertStringContainsString('<link rel="canonical" href="https://rehospace.com'.$url.'">', $html);
                $this->assertStringNotContainsString('{{', $html);
                $this->assertStringContainsString("<loc>https://rehospace.com$url</loc>", $xml);
            }
            $this->assertSame(array_keys($t['en']['text']), array_keys($t['sw']['text']), $kind);
        }
        $this->assertStringContainsString('<a href="/sw/zana/faida" hreflang="sw"', $this->get('/tools/profit')->getContent());
        $this->get('/tools')->assertOk()->assertSee('/tools/receipt-maker');
        $this->get('/tools/nothing')->assertNotFound();
        $this->get('/')->assertSee('href="/tools"', false);
        $this->get('/sw/')->assertSee('href="/sw/zana"', false);
    }

    public function test_a_request_from_a_tool_keeps_the_result(): void
    {
        $this->post('/lead', ['source' => 'tool', 'phone' => '0712345678', 'product' => 'rehopos', 'about' => 'Product profit', 'message' => 'Nahitaji msaada', 'result' => 'Profit on one: TZS 2,000'])->assertRedirect();
        $this->assertSame("About: Product profit.\nNahitaji msaada\n\nTheir result:\nProfit on one: TZS 2,000", Lead::sole()->message);
    }

    public function test_solution_pages_open_in_both_languages_without_prices(): void
    {
        $this->assertCount(9, config('site.paths'));
        $xml = $this->get('/sitemap.xml')->getContent();
        foreach (config('site.paths') as $key => $p) {
            foreach (['en' => '/'.$p['en'], 'sw' => '/sw/'.$p['sw']] as $lang => $url) {
                $html = $this->get($url)->assertOk()->getContent();
                $this->assertStringContainsString('<link rel="canonical" href="https://rehospace.com'.$url.'">', $html);
                $this->assertStringContainsString('hreflang="en" href="https://rehospace.com/'.$p['en'].'"', $html);
                $this->assertStringContainsString('hreflang="sw" href="https://rehospace.com/sw/'.$p['sw'].'"', $html);
                $this->assertStringNotContainsString('{{', $html, $url);
                $this->assertDoesNotMatchRegularExpression('/TZS|Tsh/i', $html, "$url shows a price");
                $this->assertStringContainsString("<loc>https://rehospace.com$url</loc>", $xml);
                if ($key !== 'solutions') {
                    $this->assertStringContainsString('name="source" value="solution"', $html);
                }
            }
        }
        $this->get('/suluhisho')->assertRedirect('/sw/suluhisho');
        $this->get('/sw/')->assertSee('/sw/suluhisho/duka-la-dawa')->assertSee('Una biashara gani?');
        $this->assertStringNotContainsString('id="spinner"', $this->get('/')->getContent());
    }

    public function test_the_website_editor_knows_the_new_pages(): void
    {
        $owner = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
        $owner->get('/admin/website')->assertOk()->assertSee('Solution shop');
        $owner->get('/admin/website/sw/solution-shop')->assertOk()->assertSee('/sw/suluhisho/duka');
        Setting::put('site.hidden.sw.solution-shop', '1');
        $this->get('/sw/suluhisho/duka')->assertNotFound();
    }

    public function test_the_notice_band_follows_its_switch(): void
    {
        $this->assertStringNotContainsString('notice-band', $this->get('/sw/')->getContent());
        Setting::put('switch.payments_campaign', '1');
        $this->get('/sw/')->assertSee('href="/sw/malipo-kidijitali"', false);
        $this->get('/solutions/restaurant')->assertSee('/digital-payments?kwa=chakula', false);
    }
}

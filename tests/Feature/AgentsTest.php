<?php

namespace Tests\Feature;

use App\Models\Lead;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AgentsTest extends TestCase
{
    use RefreshDatabase;

    public function test_agents_page_offers_both_paths(): void
    {
        foreach (['/agents', '/sw/agents'] as $url) {
            $html = $this->get($url)->assertOk()->getContent();
            $this->assertStringContainsString('data-lead-form', $html);
            $this->assertStringContainsString('name="source" value="agent"', $html);
            $this->assertStringContainsString('pillpointone-agents', $html);
            $this->assertStringNotContainsString('20%', $html, 'No commission numbers for company agents');
        }
    }

    public function test_pillpointone_agent_page_moved_unchanged(): void
    {
        $html = $this->get('/pillpointone-agents')->assertOk()->getContent();
        $this->assertStringContainsString('Become a PillPointOne Agent', $html);
        $this->assertStringContainsString('https://pillpointone.com/register?as=agent', $html);
        $this->get('/sw/pillpointone-agents')->assertOk()->assertSee('Kuwa Wakala wa PillPointOne');
    }

    public function test_home_card_links_to_pillpointone_agents(): void
    {
        $this->get('/')->assertOk()->assertSee('href="pillpointone-agents.html"', false);
    }

    public function test_company_agent_application_becomes_an_agent_lead(): void
    {
        $this->postJson('/lead', ['source' => 'agent', 'lang' => 'sw', 'name' => 'Juma', 'phone' => '0754 000 222',
            'area' => 'Dodoma', 'sells' => ['systems', 'hardware'], 'message' => 'Nafahamu maduka mengi.'])
            ->assertOk()->assertJson(['ok' => true]);

        $lead = Lead::sole();
        $this->assertSame('agent', $lead->source);
        $this->assertSame('rehospace', $lead->product);
        $this->assertSame('Dodoma', $lead->business);
        $this->assertStringContainsString('business systems, computers & devices', $lead->message);
        $this->assertStringContainsString('Nafahamu maduka mengi.', $lead->message);
    }

    public function test_plain_form_post_returns_to_the_thank_you_note(): void
    {
        $this->post('/lead', ['source' => 'agent', 'lang' => 'en', 'name' => 'Asha', 'phone' => '0754 000 333', 'area' => 'Arusha'])
            ->assertRedirect('/agents?sent=1#lead');
    }

    public function test_unknown_sell_option_is_refused(): void
    {
        $this->postJson('/lead', ['source' => 'agent', 'phone' => '0754 000 444', 'sells' => ['drugs']])->assertStatus(422);
        $this->assertSame(0, Lead::count());
    }

    public function test_sitemap_lists_both_agent_pages(): void
    {
        $xml = $this->get('/sitemap.xml')->assertOk()->getContent();
        $this->assertStringContainsString('https://rehospace.com/agents', $xml);
        $this->assertStringContainsString('https://rehospace.com/pillpointone-agents', $xml);
    }
}

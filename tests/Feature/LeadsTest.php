<?php

namespace Tests\Feature;

use App\Models\Lead;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LeadsTest extends TestCase
{
    use RefreshDatabase;

    public function test_article_shows_faq_data_and_a_call_me_form(): void
    {
        Setting::put('switch.blog', '1');
        Post::create(['type' => 'article', 'code' => 'B01', 'slug' => 'mfumo-bora-wa-duka-la-dawa', 'product' => 'pillpointone', 'lang' => 'sw',
            'title' => 'Mfumo bora wa duka la dawa', 'body' => 'Maelezo.', 'status' => 'published',
            'faq' => [['q' => 'Unafanya kazi bila internet?', 'a' => 'Ndiyo, toleo la offline.']]]);

        $html = $this->get('/sw/blog/mfumo-bora-wa-duka-la-dawa')->assertOk()->getContent();

        $this->assertStringContainsString('"@type":"FAQPage"', $html);
        $this->assertStringContainsString('Unafanya kazi bila internet?', $html);
        $this->assertStringContainsString('action="/lead"', $html);
        $this->assertStringContainsString('name="ref" value="B01"', $html);
    }

    public function test_call_me_form_stores_the_lead_and_texts_the_owner(): void
    {
        config(['hub.pushsms.key' => 'k|1', 'hub.owner_phone' => '255745814072']);
        Http::fake(['*' => Http::response(['status' => 'success'])]);
        Setting::put('switch.leads_sms', '1');

        $this->post('/lead', ['name' => 'Asha', 'phone' => '0754 000 111', 'ref' => 'b01', 'product' => 'pillpointone', 'source' => 'blog'])
            ->assertRedirect();

        $lead = Lead::sole();
        $this->assertSame('255754000111', $lead->phone);
        $this->assertSame('B01', $lead->ref);
        Http::assertSent(fn ($r) => $r['to'] === '255745814072' && str_contains($r['message'], 'B01'));
    }

    public function test_contact_page_json_enquiry_needs_no_session_token(): void
    {
        $this->postJson('/lead', ['source' => 'contact', 'lang' => 'en', 'name' => 'John', 'phone' => '+255 712 000 222', 'product' => 'RehoPOS'])
            ->assertOk()->assertJson(['ok' => true]);

        $this->assertSame('contact', Lead::sole()->source);
    }

    public function test_bad_phone_is_refused(): void
    {
        $this->post('/lead', ['phone' => '999', 'lang' => 'sw'])->assertSessionHasErrors('phone');
        $this->assertSame(0, Lead::count());
    }
}

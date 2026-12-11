<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Click;
use App\Models\InstallEvent;
use App\Models\Lead;
use App\Models\Post;
use App\Models\PostTarget;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminPanelTest extends TestCase
{
    use RefreshDatabase;

    private function post_(string $code, string $eat, string $product = 'pushsms', string $status = 'scheduled'): Post
    {
        $post = Post::create([
            'type' => 'social', 'code' => $code, 'slug' => strtolower($code), 'product' => $product, 'title' => "Kichwa $code",
            'caption' => "Maelezo $code", 'cta' => 'pushsms', 'status' => $status,
            'publish_at' => CarbonImmutable::parse($eat, 'Africa/Dar_es_Salaam')->utc(),
        ]);
        foreach (PostTarget::PLATFORMS as $p) {
            $post->targets()->create(['platform' => $p]);
        }

        return $post;
    }

    private function eat(Post $post): string
    {
        return $post->fresh()->publish_at->timezone('Africa/Dar_es_Salaam')->format('Y-m-d H:i');
    }

    public function test_every_admin_page_needs_the_owner_and_opens_for_the_owner(): void
    {
        $post = $this->post_('AS01', now()->addDays(2)->format('Y-m-d').' 06:30');
        Lead::create(['source' => 'contact', 'name' => 'Asha', 'phone' => '255700000001', 'message' => 'Nataka demo']);
        $urls = ['/admin', '/admin/posts', '/admin/posts/'.$post->id, '/admin/leads', '/admin/stats', '/admin/audit', '/admin/leads.csv'];
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect('/admin/login');
        }
        foreach ($urls as $url) {
            $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get($url)->assertOk();
        }
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->post('/admin/posts/'.$post->id.'/pause')->assertRedirect();
    }

    public function test_dashboard_warns_when_posts_are_waiting_but_switches_are_off(): void
    {
        $this->post_('AS01', now()->addDay()->format('Y-m-d').' 06:30');
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin')->assertOk()
            ->assertSee('The Auto-poster is off')->assertSee('Blog is off')->assertSee('AS01');
    }

    public function test_list_filters_by_product_slot_and_search(): void
    {
        $day = now()->addDays(3)->format('Y-m-d');
        $this->post_('AS01', "$day 06:30", 'pushsms');
        $this->post_('MD01', "$day 13:00", 'daycare');
        $this->post_('PS01', "$day 19:00", 'pushsms');
        $owner = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);

        $owner->get('/admin/posts?product=pushsms')->assertSee('AS01')->assertSee('PS01')->assertDontSee('MD01');
        $owner->get('/admin/posts?slot=afternoon')->assertSee('MD01')->assertDontSee('AS01')->assertDontSee('PS01');
        $owner->get('/admin/posts?q=PS01')->assertSee('PS01')->assertDontSee('AS01');
    }

    public function test_edit_pause_resume_and_publish_now(): void
    {
        $post = $this->post_('AS02', now()->addDays(4)->format('Y-m-d').' 06:30');
        $owner = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);

        $owner->post('/admin/posts/'.$post->id, [
            'title' => 'Kichwa kipya', 'caption' => 'Maelezo mapya', 'cta' => 'trial_daycare', 'date' => '2027-01-20', 'time' => '07:15',
        ])->assertRedirect('/admin/posts/'.$post->id);
        $this->assertSame('2027-01-20 07:15', $this->eat($post));
        $this->assertSame('trial_daycare', $post->fresh()->cta);

        $owner->post('/admin/posts/'.$post->id.'/pause')->assertRedirect();
        $this->assertSame('draft', $post->fresh()->status);
        $owner->post('/admin/posts/'.$post->id.'/resume')->assertRedirect();
        $this->assertSame('scheduled', $post->fresh()->status);

        $owner->post('/admin/posts/'.$post->id.'/publish-now')->assertRedirect();
        $this->assertTrue($post->fresh()->publish_at->lte(now()));
        $this->assertSame(3, AuditLog::where('action', 'like', 'post.%')->where('subject', 'AS02')->whereIn('action', ['post.paused', 'post.resumed', 'post.publish_now'])->count());
    }

    public function test_published_posts_cannot_be_edited(): void
    {
        $post = $this->post_('AS03', now()->subDay()->format('Y-m-d').' 06:30', 'pushsms', 'published');
        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->post('/admin/posts/'.$post->id, [
            'title' => 'x', 'caption' => 'y', 'cta' => 'pushsms', 'date' => '2027-01-20', 'time' => '07:15',
        ])->assertStatus(422);
    }

    public function test_move_a_whole_slot_only_moves_future_unpublished_posts_at_that_time(): void
    {
        $a = $this->post_('AS04', now()->addDays(2)->format('Y-m-d').' 06:30');
        $b = $this->post_('AS05', now()->addDays(3)->format('Y-m-d').' 06:30', 'pushsms', 'draft');
        $c = $this->post_('MS04', now()->addDays(2)->format('Y-m-d').' 13:00');
        $d = $this->post_('AS06', now()->subDays(2)->format('Y-m-d').' 06:30', 'pushsms', 'published');

        $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->post('/admin/posts/move-slot', ['from' => '06:30', 'to' => '05:45'])->assertRedirect();

        $this->assertStringEndsWith('05:45', $this->eat($a));
        $this->assertStringEndsWith('05:45', $this->eat($b));
        $this->assertStringEndsWith('13:00', $this->eat($c));
        $this->assertStringEndsWith('06:30', $this->eat($d));
        $this->assertSame(now()->addDays(2)->format('Y-m-d'), substr($this->eat($a), 0, 10)); // same day
    }

    public function test_pause_and_resume_a_slot(): void
    {
        $a = $this->post_('AS07', now()->addDays(2)->format('Y-m-d').' 06:30');
        $c = $this->post_('MS07', now()->addDays(2)->format('Y-m-d').' 13:00');
        $owner = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);

        $owner->post('/admin/posts/pause-slot', ['time' => '06:30', 'do' => 'pause'])->assertRedirect();
        $this->assertSame('draft', $a->fresh()->status);
        $this->assertSame('scheduled', $c->fresh()->status);
        $owner->post('/admin/posts/pause-slot', ['time' => '06:30', 'do' => 'resume'])->assertRedirect();
        $this->assertSame('scheduled', $a->fresh()->status);
    }

    public function test_skip_unskip_and_platform_caption(): void
    {
        $post = $this->post_('AS08', now()->addDay()->format('Y-m-d').' 06:30');
        $t = $post->targets()->where('platform', 'linkedin')->first();
        $owner = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);

        $owner->post('/admin/targets/'.$t->id.'/skip')->assertRedirect();
        $this->assertSame('skipped', $t->fresh()->status);
        $owner->post('/admin/targets/'.$t->id.'/unskip')->assertRedirect();
        $this->assertSame('pending', $t->fresh()->status);

        $owner->post('/admin/targets/'.$t->id.'/caption', ['caption' => 'Kwa LinkedIn tu'])->assertRedirect();
        $this->assertSame('Kwa LinkedIn tu', $t->fresh()->captionText());
        $owner->post('/admin/targets/'.$t->id.'/caption', ['caption' => ''])->assertRedirect();
        $this->assertSame('Maelezo AS08', $t->fresh()->captionText());

        $t->update(['status' => 'posted']);
        $owner->post('/admin/targets/'.$t->id.'/skip')->assertStatus(422);
    }

    public function test_leads_status_notes_filter_and_safe_csv(): void
    {
        $lead = Lead::create(['source' => 'contact', 'business' => 'Duka la Asha', 'phone' => '255700000001']);
        Lead::create(['source' => 'download', 'business' => '=HYPERLINK("x")', 'phone' => '255700000002', 'status' => 'won']);
        $owner = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);

        $owner->post('/admin/leads/'.$lead->id, ['status' => 'contacted'])->assertRedirect();
        $owner->post('/admin/leads/'.$lead->id, ['notes' => 'Atapiga Jumatatu'])->assertRedirect();
        $this->assertSame('contacted', $lead->fresh()->status);
        $this->assertSame('Atapiga Jumatatu', $lead->fresh()->notes);

        $owner->get('/admin/leads?status=won')->assertSee('HYPERLINK')->assertDontSee('tel:+255700000001', false);
        $csv = $owner->get('/admin/leads.csv')->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertStringContainsString('Atapiga Jumatatu', $csv);
    }

    public function test_stats_count_clicks_by_platform_product_and_slot(): void
    {
        $this->post_('AS09', now()->subDay()->format('Y-m-d').' 06:30', 'daycare', 'published');
        foreach (['facebook', 'facebook', 'tiktok'] as $p) {
            Click::create(['code' => 'AS09', 'platform' => $p, 'target' => 'trial']);
        }
        InstallEvent::create(['event' => 'licence_bought', 'product' => 'rehopos', 'machine_hash' => str_repeat('a', 64),
            'amount_tzs' => 50000, 'happened_at' => now()->subHour(), 'ref' => 'AS09']);

        $html = $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0])->get('/admin/stats?days=7')->assertOk()->getContent();
        $this->assertStringContainsString('Facebook', $html);
        $this->assertStringContainsString('DaycareMIS', $html);
        $this->assertStringContainsString('Morning', $html);
        $this->assertStringContainsString('50,000', $html);
    }
}

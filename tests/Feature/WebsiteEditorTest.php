<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Setting;
use App\Models\SitePageVersion;
use App\Models\User;
use App\Services\SiteEditor;
use App\Support\SitePage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class WebsiteEditorTest extends TestCase
{
    use RefreshDatabase;

    private array $sms = [];

    private array $owner = ['owner' => true, 'owner_since' => 0, 'owner_epoch' => 0];

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner['owner_since'] = time();
        config(['hub.pushsms.key' => 'k', 'hub.owner_phone' => '255745814072']);
        Http::fake(['pushsms.rehospace.com/*' => function ($r) {
            $this->sms[] = $r['message'];

            return Http::response(['status' => 'success']);
        }, '*' => Http::response('ok')]);
    }

    private function staff(string $level): User
    {
        $role = Role::create(['name' => 'Web '.$level, 'permissions' => ['website' => $level]]);
        Setting::put('switch.staff_access', '1');
        $u = User::create(['name' => 'Neema Web', 'email' => $level.'@example.test', 'password' => Hash::make('a-long-password'), 'role_id' => $role->id, 'active' => true]);
        $this->flushSession();
        $this->actingAs($u)->withSession(['staff_id' => $u->id, 'staff_since' => time(), 'staff_epoch' => 0, 'owner_epoch' => 0]);

        return $u;
    }

    private function terms(string $word = 'Masharti mapya ya leo'): string
    {
        return str_replace('</h1>', '</h1><p>'.$word.'</p>', SitePage::file('sw', 'terms'));
    }

    public function test_every_original_page_passes_the_checks(): void
    {
        $editor = app(SiteEditor::class);
        foreach (['en', 'sw'] as $lang) {
            foreach (array_keys(SiteEditor::items($lang)) as $page) {
                [$errors, $warnings] = $editor->check($lang, $page, SitePage::file($lang, $page), false);
                $this->assertSame([], $errors, "$lang/$page");
                $this->assertSame([], $warnings, "$lang/$page");
            }
        }
    }

    public function test_draft_is_not_live_until_published_and_preview_is_sandboxed(): void
    {
        $this->withSession($this->owner)->get('/admin/website')->assertOk()->assertSee('Header &amp; menu', false);
        $this->get('/admin/website/sw/terms')->assertOk()->assertSee('codemirror.js');
        $this->post('/admin/website/sw/terms', ['html' => $this->terms(), 'action' => 'draft', 'title' => 'Masharti | RehoSpace'])->assertRedirect();
        $draft = SitePageVersion::sole();
        $this->get('/sw/terms')->assertOk()->assertDontSee('Masharti mapya ya leo');

        $res = $this->get('/admin/website/preview/'.$draft->id)->assertOk()->assertSee('Masharti mapya ya leo')->assertSee('<base href="/sw/">', false);
        $this->assertStringStartsWith('sandbox allow-scripts', $res->headers->get('Content-Security-Policy'));
        $this->get('/admin/website/diff/'.$draft->id)->assertOk()->assertSee('Masharti mapya ya leo');

        $this->post('/admin/website/sw/terms', ['html' => $this->terms(), 'action' => 'publish', 'title' => 'Masharti | RehoSpace'])->assertSessionHas('status');
        $this->get('/sw/terms')->assertOk()->assertSee('Masharti mapya ya leo')->assertSee('<title>Masharti | RehoSpace</title>', false);
        $this->get('/terms')->assertOk()->assertDontSee('Masharti mapya ya leo');
        $this->assertSame([], $this->sms, 'No SMS when the owner publishes');
    }

    public function test_broken_html_is_refused_and_warnings_need_a_tick(): void
    {
        $this->withSession($this->owner);
        $broken = str_replace('</h1>', '</h1><div><section>oops</div>', SitePage::file('sw', 'terms'));
        $this->post('/admin/website/sw/terms', ['html' => $broken, 'action' => 'publish'])->assertSessionHas('check_errors');
        $this->assertSame(0, SitePageVersion::where('status', 'published')->count());
        $this->post('/admin/website/sw/terms', ['html' => '   ', 'action' => 'publish'])->assertSessionHasErrors('html');

        $badLink = str_replace('</h1>', '</h1><a href="no-such-page.html">x</a>', SitePage::file('sw', 'terms'));
        $this->post('/admin/website/sw/terms', ['html' => $badLink, 'action' => 'publish'])->assertSessionHas('check_warnings');
        $this->assertSame(0, SitePageVersion::where('status', 'published')->count());
        $this->post('/admin/website/sw/terms', ['html' => $badLink, 'action' => 'publish', 'accept_warnings' => '1'])->assertSessionHas('status');
        $this->assertSame(1, SitePageVersion::where('status', 'published')->count());
    }

    public function test_restore_and_go_back_to_the_original(): void
    {
        $this->withSession($this->owner);
        $this->post('/admin/website/sw/terms', ['html' => $this->terms('Toleo la kwanza'), 'action' => 'publish']);
        $first = SitePageVersion::sole();
        $this->post('/admin/website/sw/terms', ['html' => $this->terms('Toleo la pili'), 'action' => 'publish']);
        $this->get('/sw/terms')->assertSee('Toleo la pili');

        $this->post('/admin/website/sw/terms/restore', ['version' => $first->id])->assertSessionHas('status');
        $this->get('/sw/terms')->assertSee('Toleo la kwanza')->assertDontSee('Toleo la pili');
        $this->post('/admin/website/sw/terms/restore', ['version' => 'original']);
        $this->get('/sw/terms')->assertDontSee('Toleo la kwanza');
        $this->assertSame(4, SitePageVersion::count(), 'Nothing is deleted');
    }

    public function test_header_edit_shows_on_every_page_and_missing_placeholder_warns(): void
    {
        $this->withSession($this->owner);
        $head = SitePage::file('en', '_head');
        $this->post('/admin/website/en/_head', ['html' => str_replace('</body>', '', $head).'<!-- x -->', 'action' => 'draft']);
        $edited = str_replace('{{NAV_RESOURCES}}', '{{NAV_RESOURCES}}<span>New menu word</span>', $head);
        $this->post('/admin/website/en/_head', ['html' => $edited, 'action' => 'publish'])->assertSessionHas('status');
        $this->get('/about')->assertSee('New menu word');
        $this->get('/sw/about')->assertDontSee('New menu word');

        $this->post('/admin/website/en/_head', ['html' => str_replace('{{NAV_RESOURCES}}', '', $head), 'action' => 'publish'])->assertSessionHas('check_warnings');
    }

    public function test_hidden_page_answers_404_and_leaves_the_sitemap(): void
    {
        $this->withSession($this->owner)->post('/admin/website/en/agents/hide', ['hide' => 1])->assertRedirect();
        $this->get('/agents')->assertNotFound();
        $this->get('/sw/agents')->assertOk();
        $this->post('/admin/website/sw/agents/hide', ['hide' => 1]);
        $this->get('/sitemap.xml')->assertOk()->assertDontSee('/agents<');
        $this->post('/admin/website/en/index/hide', ['hide' => 1])->assertNotFound();
    }

    public function test_staff_publish_texts_the_owner_and_cannot_add_scripts(): void
    {
        $this->staff('edit');
        $withScript = str_replace('</h1>', '</h1><script>alert(1)</script>', SitePage::file('sw', 'terms'));
        $this->post('/admin/website/sw/terms', ['html' => $withScript, 'action' => 'publish'])->assertSessionHas('check_errors');
        $withHandler = str_replace('</h1>', '</h1><img src="x" onerror="alert(1)">', SitePage::file('sw', 'terms'));
        $this->post('/admin/website/sw/terms', ['html' => $withHandler, 'action' => 'publish'])->assertSessionHas('check_errors');
        $this->assertSame(0, SitePageVersion::where('status', 'published')->count());

        $this->post('/admin/website/sw/terms', ['html' => $this->terms(), 'action' => 'publish'])->assertSessionHas('status');
        $this->assertCount(1, array_filter($this->sms, fn ($m) => str_contains($m, 'Neema Web published sw/terms')));
    }

    public function test_view_level_staff_cannot_change_anything(): void
    {
        $this->staff('view');
        $this->get('/admin/website')->assertOk();
        $this->get('/admin/website/sw/terms')->assertOk()->assertDontSee('>Publish</button>', false);
        $this->post('/admin/website/sw/terms', ['html' => $this->terms(), 'action' => 'publish'])->assertForbidden();
        $this->post('/admin/website/sw/terms/hide', ['hide' => 1])->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Models\Post;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class ArticlesTest extends TestCase
{
    use RefreshDatabase;

    private function owner(): static
    {
        return $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private array $data = ['title' => 'Faida ya Duka', 'summary' => 'Muhtasari mfupi', 'body' => "## Hesabu\n\n**Andika** kila mauzo. <script>alert(1)</script>",
        'lang' => 'sw', 'product' => 'rehopos', 'cta' => 'whatsapp', 'publish' => 'now', 'faq' => "Faida ni nini? | Mauzo kutoa gharama.\nhakuna jibu"];

    public function test_an_article_is_written_in_the_admin_and_shows_on_the_blog(): void
    {
        Http::fake();
        Setting::put('switch.blog', '1');
        $this->post('/admin/articles', $this->data)->assertRedirect();
        $this->assertSame(0, Post::count(), 'only signed-in people write');
        $this->owner()->get('/admin/articles/new')->assertOk();
        $this->owner()->post('/admin/articles', $this->data)->assertSessionHasNoErrors()->assertRedirect('/admin/articles');
        $a = Post::sole();
        $this->assertSame(['article', 'AR01', 'faida-ya-duka', 1], [$a->type, $a->code, $a->slug, count($a->faq)]);
        $this->get('/sw/blog')->assertOk()->assertSee('Faida ya Duka');
        $this->get('/sw/blog/faida-ya-duka')->assertOk()->assertSee('<h2>Hesabu</h2>', false)->assertSee('Mauzo kutoa gharama.')->assertDontSee('<script>alert(1)', false);

        $this->owner()->get("/admin/articles/{$a->id}")->assertOk()->assertSee('Faida ni nini? | Mauzo kutoa gharama.');
        $this->owner()->post("/admin/articles/{$a->id}", ['publish' => 'later', 'publish_at' => now()->addDays(2)->format('Y-m-d\TH:i')] + $this->data);
        $this->get('/sw/blog/faida-ya-duka')->assertNotFound();
        $this->owner()->post("/admin/articles/{$a->id}", ['publish' => 'draft'] + $this->data);
        $this->get('/sw/blog/faida-ya-duka')->assertNotFound();
        $this->owner()->get('/admin/articles')->assertOk()->assertSee('Draft');

        $social = Post::create(['type' => 'social', 'code' => 'RP01', 'slug' => 'rp01', 'title' => 'x', 'caption' => 'x', 'status' => 'scheduled']);
        $this->owner()->get("/admin/articles/{$social->id}")->assertNotFound();
        $this->owner()->post("/admin/articles/{$social->id}/delete")->assertNotFound();
        $this->owner()->post("/admin/articles/{$a->id}/delete")->assertRedirect();
        $this->assertSame('RP01', Post::sole()->code);
    }

    public function test_articles_load_from_a_folder_once(): void
    {
        $dir = sys_get_temp_dir().'/art-'.bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents("$dir/a.md", 'Habari **zote**');
        file_put_contents("$dir/index.json", json_encode(['articles' => [['slug' => 'habari', 'lang' => 'sw', 'product' => 'rehopos', 'cta' => 'download_rehopos', 'file' => 'a.md', 'title' => 'Habari', 'summary' => 'S', 'faq' => []]]]));
        Setting::put('switch.blog', '1');
        $this->artisan('hub:load-drafts', ['folder' => $dir])->assertSuccessful();
        $this->artisan('hub:load-drafts', ['folder' => $dir])->assertSuccessful();
        $this->assertSame('download_rehopos', Post::sole()->cta);
        $this->get('/sw/blog/habari')->assertOk()->assertSee('<strong>zote</strong>', false);
        File::deleteDirectory($dir);
    }
}

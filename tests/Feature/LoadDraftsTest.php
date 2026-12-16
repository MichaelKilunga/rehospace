<?php

namespace Tests\Feature;

use App\Models\AcademyLesson;
use App\Models\AcademyTrack;
use App\Models\Kit;
use App\Models\LearnLesson;
use App\Models\Programme;
use App\Models\Setting;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\Subscriber;
use App\Models\Video;
use App\Services\PrivateFiles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class LoadDraftsTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir().'/drafts-'.bin2hex(random_bytes(4));
        mkdir($this->dir);
        file_put_contents($this->dir.'/a.md', "Habari\n\n**Kazi**");
        file_put_contents($this->dir.'/b.pdf', '%PDF-1.4 book');
        file_put_contents($this->dir.'/w.xlsx', 'PK sheet');
        file_put_contents($this->dir.'/index.json', json_encode([
            'courses' => [['slug' => 'duka', 'lang' => 'sw', 'title' => 'Duka', 'status' => 'published', 'lessons' => [['slug' => 'moja', 'title' => 'Moja', 'file' => 'a.md'], ['slug' => 'mbili', 'title' => 'Mbili', 'file' => 'a.md']]]],
            'products' => [
                ['slug' => 'kitabu', 'type' => 'ebook', 'title_sw' => 'Kitabu', 'title_en' => 'Book', 'body_sw' => 'a.md', 'file' => 'b.pdf', 'download_on' => true],
                ['slug' => 'excel', 'type' => 'workbook', 'title_sw' => 'Excel', 'title_en' => 'Workbook', 'file' => 'w.xlsx', 'download_on' => true],
            ],
            'kits' => [['title_sw' => 'Seti', 'title_en' => 'Set', 'body_sw' => 'Printa', 'body_en' => 'Printer']],
            'programmes' => [['slug' => 'ipt', 'type' => 'ipt', 'title_sw' => 'IPT', 'title_en' => 'IPT', 'body_sw' => 'a.md']],
            'academy' => [['track' => 'career', 'title_sw' => 'Tovuti', 'title_en' => 'Website', 'lessons' => [['title_sw' => 'A', 'title_en' => 'A', 'body_sw' => 'a.md']]]],
            'videos' => [['code' => 'V01', 'title' => 'Faida', 'script' => 'a.md']],
        ]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        foreach (StoreProduct::pluck('slug') as $slug) {
            File::deleteDirectory(storage_path('app/private/store/'.$slug));
        }
        parent::tearDown();
    }

    public function test_paid_things_arrive_as_drafts_without_a_price_and_twice_changes_nothing(): void
    {
        AcademyTrack::firstOrCreate(['key' => 'career'], ['name_sw' => 'Career', 'name_en' => 'Career']);
        $this->artisan('hub:load-drafts', ['folder' => $this->dir])->assertSuccessful();
        $this->assertSame([2, true], [LearnLesson::count(), LearnLesson::first()->isLive()]);
        foreach (StoreProduct::all() as $p) {
            $this->assertFalse($p->active);
            $this->assertSame(0, (int) $p->price_tzs);
            $this->assertStringStartsWith('local:store/', $p->file_key);
        }
        $this->assertFalse(Kit::sole()->active);
        $this->assertSame('draft', Programme::sole()->status);
        $this->assertFalse((bool) AcademyLesson::sole()->published);
        $this->assertNull(Video::sole()->published_at);

        StoreProduct::where('slug', 'kitabu')->update(['price_tzs' => 5000, 'title_sw' => 'Jina jipya']);
        $this->artisan('hub:load-drafts', ['folder' => $this->dir])->assertSuccessful();
        $this->assertSame([2, 2, 1, 1, 1], [StoreProduct::count(), LearnLesson::count(), Kit::count(), Programme::count(), Video::count()]);
        $this->assertSame('Jina jipya', StoreProduct::where('slug', 'kitabu')->value('title_sw'));
        $this->artisan('hub:load-drafts', ['folder' => sys_get_temp_dir().'/nowhere'])->assertFailed();
    }

    public function test_files_kept_on_this_server_open_only_for_buyers(): void
    {
        AcademyTrack::firstOrCreate(['key' => 'career'], ['name_sw' => 'Career', 'name_en' => 'Career']);
        config(['hub.pushsms.key' => '']);
        Setting::put('switch.store', '1');
        $this->artisan('hub:load-drafts', ['folder' => $this->dir]);
        StoreProduct::query()->update(['active' => true, 'price_tzs' => 0]);
        $m = Subscriber::create(['name' => 'Asha', 'phone' => '255754000111', 'lang' => 'sw', 'topics' => [], 'confirmed_at' => now()]);
        $in = ['member_id' => $m->id, 'member_since' => time()];

        foreach (['kitabu' => 'b.pdf', 'excel' => 'w.xlsx'] as $slug => $name) {
            $this->withSession($in)->get("/sw/store/$slug/download")->assertForbidden();
            $this->withSession($in)->post("/sw/store/$slug/buy", ['access' => 'download']);
            $res = $this->withSession($in)->get("/sw/store/$slug/download")->assertOk();
            $this->assertStringContainsString($name, $res->headers->get('Content-Disposition'));
        }
        $this->withSession($in)->get('/sw/familia')->assertOk()->assertSee('/sw/store/excel/download');
        $this->withSession($in)->post('/sw/store/excel/buy');
        $this->assertSame(2, StoreOrder::count(), 'nobody buys the same file twice');
        $this->withSession($in)->get('/sw/store/excel/read')->assertNotFound();

        $this->expectException(\Symfony\Component\HttpKernel\Exception\NotFoundHttpException::class);
        app(PrivateFiles::class)->fetch('local:../../.env');
    }
}

<?php

namespace Tests\Feature;

use App\Models\Post;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ImportCampaignTest extends TestCase
{
    use RefreshDatabase;

    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/campaign-'.uniqid());
        File::ensureDirectoryExists($this->dir.'/PO02 - x');
        $posts = [];
        foreach (['RP01' => ['rehopos', 'download_rehopos', '2026-12-15'], 'PO02' => ['pillpointone', 'download_pillpointone', '2026-12-16']] as $code => [$product, $cta, $date]) {
            $media = [];
            foreach (['feed' => [40, 50], 'pin' => [40, 60], 'story' => [36, 64]] as $size => [$w, $h]) {
                $file = "PO02 - x/$code-$size.png";
                $img = imagecreatetruecolor($w, $h);
                imagepng($img, $this->dir.'/'.$file);
                $media[] = ['file' => $file, 'kind' => 'image', 'size' => $size, 'w' => $w, 'h' => $h];
            }
            $posts[] = ['code' => $code, 'type' => 'social', 'product' => $product, 'lang' => 'sw', 'title' => "Kichwa $code",
                'summary' => 'Muhtasari', 'caption' => "Maelezo $code\n\nBidhaa ya RehoSpace", 'cta' => $cta,
                'publish_at' => $date.'T19:00:00+03:00', 'media' => $media];
        }
        File::put($this->dir.'/publish.json', json_encode(['campaign' => 'Des 2026 - Jan 2027', 'posts' => $posts]));
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        File::deleteDirectory(public_path('media/kampeni-test'));
        parent::tearDown();
    }

    public function test_import_schedules_posts_with_jpeg_media_and_every_platform(): void
    {
        $this->artisan('hub:import-campaign', ['dir' => $this->dir, '--folder' => 'kampeni-test'])->assertSuccessful();

        $post = Post::where('code', 'PO02')->firstOrFail();
        $this->assertSame('scheduled', $post->status);
        $this->assertSame('download_pillpointone', $post->cta);
        $this->assertSame('2026-12-16 16:00:00', $post->publish_at->utc()->format('Y-m-d H:i:s')); // 19:00 EAT
        $this->assertSame('kampeni-test/po02-feed.jpg', $post->cover);
        $this->assertSame(7, $post->targets()->count());
        $this->assertSame('image/jpeg', mime_content_type(public_path('media/kampeni-test/po02-story.jpg')));
        $this->assertSame('kampeni-test/po02-pin.jpg', $post->mediaFor('pinterest')['path']);
        $this->assertSame(1, $post->campaign()->count());
    }

    public function test_running_again_with_a_time_moves_unpublished_posts_only(): void
    {
        $this->artisan('hub:import-campaign', ['dir' => $this->dir, '--folder' => 'kampeni-test'])->assertSuccessful();
        Post::where('code', 'RP01')->update(['status' => 'published']);

        $this->artisan('hub:import-campaign', ['dir' => $this->dir, '--folder' => 'kampeni-test', '--time' => '06:30'])->assertSuccessful();

        $this->assertSame('2026-12-16 03:30:00', Post::where('code', 'PO02')->first()->publish_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('2026-12-15 16:00:00', Post::where('code', 'RP01')->first()->publish_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame(2, Post::count());
        $this->assertSame(7, Post::where('code', 'PO02')->first()->targets()->count());
    }

    public function test_video_post_keeps_the_mp4_and_uses_the_still_as_cover(): void
    {
        $img = imagecreatetruecolor(36, 64);
        imagepng($img, $this->dir.'/PO02 - x/MS03-cover.png');
        File::put($this->dir.'/PO02 - x/MS03.mp4', 'fake-mp4-bytes');
        $json = json_decode(File::get($this->dir.'/publish.json'), true);
        $json['posts'] = [['code' => 'MS03', 'type' => 'social', 'product' => 'pushsms', 'title' => 'Klipu', 'caption' => 'Maelezo',
            'cta' => 'pushsms', 'publish_at' => '2026-12-17T13:00:00+03:00', 'media' => [
                ['file' => 'PO02 - x/MS03.mp4', 'kind' => 'video', 'size' => 'story', 'w' => 1080, 'h' => 1920],
                ['file' => 'PO02 - x/MS03-cover.png', 'kind' => 'image', 'size' => 'story', 'w' => 36, 'h' => 64],
            ]]];
        File::put($this->dir.'/publish.json', json_encode($json));

        $this->artisan('hub:import-campaign', ['dir' => $this->dir, '--folder' => 'kampeni-test'])->assertSuccessful();

        $post = Post::where('code', 'MS03')->firstOrFail();
        $this->assertSame('kampeni-test/ms03-story.jpg', $post->cover);
        $this->assertSame('fake-mp4-bytes', File::get(public_path('media/kampeni-test/ms03-story.mp4')));
        $this->assertSame('video', $post->mediaFor('instagram')['kind']);
        $this->assertSame('video', $post->mediaFor('tiktok')['kind']);
        $this->assertSame('kampeni-test/ms03-story.jpg', $post->mediaFor('pinterest')['path']);
        $this->assertSame('2026-12-17 10:00:00', $post->publish_at->utc()->format('Y-m-d H:i:s'));

        \App\Models\Setting::put('switch.blog', true);
        $post->update(['status' => 'published', 'publish_at' => now()->subMinute()]);
        $this->followingRedirects()->get('/p/MS03')->assertOk()
            ->assertSee('src="/media/kampeni-test/ms03-story.mp4"', false)
            ->assertSee('poster="/media/kampeni-test/ms03-story.jpg"', false);
    }

    public function test_dry_run_and_bad_input_change_nothing(): void
    {
        $this->artisan('hub:import-campaign', ['dir' => $this->dir, '--dry' => true])->assertSuccessful();
        $this->assertSame(0, Post::count());

        $this->artisan('hub:import-campaign', ['dir' => $this->dir, '--time' => '5am'])->assertFailed();
        File::delete($this->dir.'/PO02 - x/PO02-pin.png');
        $this->artisan('hub:import-campaign', ['dir' => $this->dir])->assertFailed();
        $this->assertSame(0, Post::count());
    }
}

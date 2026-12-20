<?php

namespace Tests\Feature;

use App\Models\MusicTrack;
use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\Setting;
use App\Services\Music;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class MusicTest extends TestCase
{
    use RefreshDatabase;

    private array $made = [];

    protected function tearDown(): void
    {
        foreach (MusicTrack::all() as $t) {
            @unlink($t->path());
        }
        foreach (Post::whereNotNull('music_media')->get() as $p) {
            @unlink(public_path('media/'.$p->music_media['path']));
        }
        array_map(fn ($f) => @unlink($f), $this->made);
        parent::tearDown();
    }

    private function owner(): static
    {
        return $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    private function file(string $path, string $body = 'x'): string
    {
        $full = public_path('media/'.$path);
        is_dir(dirname($full)) || mkdir(dirname($full), 0750, true);
        file_put_contents($full, $body);
        $this->made[] = $full;

        return $path;
    }

    private function makePost(string $code, string $kind = 'video', array $over = []): Post
    {
        $media = [['path' => "mt/$code.jpg", 'kind' => 'image', 'size' => 'feed']];
        if ($kind === 'video') {
            $media[] = ['path' => "mt/$code.mp4", 'kind' => 'video', 'size' => 'story'];
        }

        return Post::create($over + ['type' => 'social', 'code' => $code, 'slug' => strtolower($code), 'product' => 'rehopos', 'lang' => 'sw', 'title' => $code,
            'caption' => 'Maelezo', 'cta' => 'whatsapp', 'status' => 'scheduled', 'publish_at' => now()->addHour(), 'cover' => "mt/$code.jpg", 'media' => $media]);
    }

    private function track(array $over = []): MusicTrack
    {
        is_dir(storage_path('app/private/music')) || mkdir(storage_path('app/private/music'), 0770, true);
        $t = MusicTrack::create($over + ['title' => 'Song', 'file' => 'mt-'.bin2hex(random_bytes(4)).'.wav', 'licence' => 'ours, made here']);
        file_put_contents($t->path(), 'x');

        return $t;
    }

    public function test_each_platform_gets_music_only_where_it_may(): void
    {
        $p = $this->makePost('MV1');
        $p->update(['music_media' => ['path' => $this->file('music/mv1-test.mp4'), 'key' => 'k', 'from' => 'video', 'meta_only' => false, 'track' => 1]]);
        $this->assertSame('mt/MV1.mp4', $p->mediaFor('instagram')['path'], 'switch off: the original');
        Setting::put('switch.post_music', '1');
        foreach (['facebook', 'instagram', 'linkedin', 'tiktok', 'whatsapp'] as $pf) {
            $this->assertSame('music/mv1-test.mp4', $p->mediaFor($pf)['path'], $pf);
        }
        $this->assertSame('mt/MV1.jpg', $p->mediaFor('pinterest')['path']);
        $p->update(['music_media' => ['meta_only' => true] + $p->music_media]);
        $this->assertSame('music/mv1-test.mp4', $p->mediaFor('facebook')['path']);
        $this->assertSame('mt/MV1.mp4', $p->mediaFor('tiktok')['path'], 'a Facebook-only licence stays on Facebook and Instagram');
        $p->update(['music' => 'none']);
        $this->assertSame('mt/MV1.mp4', $p->mediaFor('facebook')['path']);

        $i = $this->makePost('MI1', 'image');
        $i->update(['music_media' => ['path' => $this->file('music/mi1-test.mp4'), 'key' => 'k', 'from' => 'image', 'meta_only' => false, 'track' => 1]]);
        $this->assertSame('image', $i->mediaFor('instagram')['kind'], 'pictures have their own switch');
        Setting::put('switch.post_music_pictures', '1');
        $this->assertSame(['video', 'image', 'image'], [$i->mediaFor('instagram')['kind'], $i->mediaFor('linkedin')['kind'], $i->mediaFor('pinterest')['kind']]);
        unlink(public_path('media/music/mi1-test.mp4'));
        $this->assertSame('image', $i->mediaFor('instagram')['kind'], 'a lost file never stops a post');
    }

    public function test_a_post_goes_out_as_it_is_when_mixing_is_not_possible(): void
    {
        Setting::put('switch.post_music', '1');
        Setting::put('switch.poster', '1');
        config(['hub.ffmpeg' => 'no-such-program', 'hub.pushsms.key' => '']);
        PlatformAccount::create(['platform' => 'facebook', 'remote_id' => '111', 'token' => 't', 'name' => 'R', 'enabled' => true]);
        Http::fake(['graph.facebook.com/*/videos' => Http::response(['id' => 'v1']), '*' => Http::response(['ok' => 1])]);
        $this->track();
        $this->file('mt/MV2.mp4');
        $p = $this->makePost('MV2', 'video', ['publish_at' => now()->subMinute()]);
        $p->targets()->create(['platform' => 'facebook', 'status' => 'pending']);
        $this->artisan('hub:mix-music')->assertSuccessful();
        $this->artisan('hub:post-due')->assertSuccessful();
        Http::assertSent(fn ($r) => str_ends_with($r['file_url'] ?? '', '/media/mt/MV2.mp4'));
        $this->assertSame('posted', $p->targets()->first()->status);
    }

    public function test_songs_are_added_with_a_licence_and_heard_only_by_signed_in_people(): void
    {
        $this->get('/admin/music')->assertRedirect();
        $wav = 'RIFF'.pack('V', 36 + 8000).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, 8000, 8000, 1, 8).'data'.pack('V', 8000).str_repeat("\x80", 8000);
        $real = function (string $body) {   // a real file, so its true type is read
            $this->made[] = $f = tempnam(sys_get_temp_dir(), 'mt');
            file_put_contents($f, $body);

            return new UploadedFile($f, 'song.wav', null, null, true);
        };
        $up = fn () => $real($wav);
        $base = ['title' => 'Wimbo', 'licence' => 'Bought, receipt 12', 'start_at' => 5];
        $this->owner()->post('/admin/music', $base + ['song' => $up()])->assertSessionHasErrors('rights');
        $this->owner()->post('/admin/music', ['licence' => ''] + $base + ['song' => $up(), 'rights' => 1])->assertSessionHasErrors('licence');
        $this->owner()->post('/admin/music', $base + ['song' => $real('<?php echo 1;'), 'rights' => 1])->assertSessionHasErrors('song');
        $this->assertSame(0, MusicTrack::count());
        $this->owner()->post('/admin/music', $base + ['song' => $up(), 'rights' => 1])->assertSessionHasNoErrors()->assertRedirect('/admin/music');
        $t = MusicTrack::sole();
        $this->assertFileExists($t->path());
        $this->owner()->get('/admin/music')->assertOk()->assertSee('Wimbo');
        $this->owner()->get("/admin/music/{$t->id}/listen")->assertOk();
        $this->flushSession()->get("/admin/music/{$t->id}/listen")->assertRedirect();

        $p = $this->makePost('MV3');
        $this->owner()->get("/admin/posts/{$p->id}")->assertOk()->assertSee('Choose for me');
        $this->owner()->post("/admin/posts/{$p->id}/music", ['music' => '999'])->assertSessionHasErrors('music');
        $this->owner()->post("/admin/posts/{$p->id}/music", ['music' => 'none'])->assertSessionHasNoErrors();
        $this->assertNull(app(Music::class)->trackFor($p->fresh()));
        $this->owner()->post("/admin/music/{$t->id}/delete")->assertRedirect();
        $this->assertFileDoesNotExist($t->path());
    }

    /** With the real program (FFMPEG_PATH=... php artisan test): a silent video, one with sound, and a picture. */
    public function test_real_mixing(): void
    {
        if (! app(Music::class)->ready()) {
            $this->markTestSkipped('ffmpeg is not on this computer.');
        }
        $ff = fn (array $a) => tap(new Process([config('hub.ffmpeg'), '-hide_banner', '-nostdin', '-y', ...$a]))->run();
        $volume = fn ($f) => preg_match('/mean_volume: (-?[\d.]+)/', $ff(['-i', $f, '-af', 'volumedetect', '-vn', '-f', 'null', '-'])->getErrorOutput(), $m) ? (float) $m[1] : -99;
        $length = fn ($f) => preg_match('/Duration: 00:00:([\d.]+)/', $ff(['-i', $f])->getErrorOutput(), $m) ? (float) $m[1] : 0;
        $t = $this->track();
        $ff(['-f', 'lavfi', '-i', 'sine=frequency=440:duration=3', $t->path()]);
        foreach (['MQ1' => 'anullsrc=r=44100:cl=stereo', 'MQ2' => 'sine=frequency=200:duration=6'] as $code => $sound) {
            $this->file("mt/$code.mp4");
            $ff(['-f', 'lavfi', '-i', 'color=c=purple:s=270x480:d=6', '-f', 'lavfi', '-i', $sound, '-t', '6', '-pix_fmt', 'yuv420p', public_path("media/mt/$code.mp4")]);
        }
        $this->file('mt/MQ3.jpg');
        $ff(['-f', 'lavfi', '-i', 'color=c=purple:s=400x500', '-frames:v', '1', public_path('media/mt/MQ3.jpg')]);
        [$a, $b, $c] = [$this->makePost('MQ1'), $this->makePost('MQ2'), $this->makePost('MQ3', 'image')];
        Setting::put('switch.post_music', '1');
        $before = md5_file(public_path('media/mt/MQ1.mp4'));

        $this->artisan('hub:mix-music')->assertSuccessful();
        $this->assertNull($c->fresh()->music_media);
        $out = fn ($p) => public_path('media/'.$p->fresh()->music_media['path']);
        $this->assertGreaterThan(-35, $volume($out($a)), 'a song shorter than the video is repeated');
        $this->assertEqualsWithDelta(6, $length($out($a)), 0.3);
        $this->assertEqualsWithDelta($volume(public_path('media/mt/MQ2.mp4')), $volume($out($b)), 3, 'the voice stays as loud as it was');
        $this->assertSame($before, md5_file(public_path('media/mt/MQ1.mp4')));
        $this->assertFalse(app(Music::class)->prepare($a->fresh()), 'not made twice');

        Setting::put('switch.post_music_pictures', '1');
        $this->assertTrue(app(Music::class)->prepare($c->fresh()));
        $this->assertEqualsWithDelta(30, $length($out($c)), 0.3);
        $old = $out($a);
        $this->owner()->post("/admin/music/{$t->id}", ['title' => 'Song', 'licence' => 'ours, made here', 'start_at' => 1, 'active' => 1])->assertSessionHasNoErrors();
        $this->assertNull($a->fresh()->music_media);
        $this->assertFileDoesNotExist($old);
    }
}

<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Models\Post;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class NewPostTest extends TestCase
{
    use RefreshDatabase;

    private array $files = [];

    protected function tearDown(): void
    {
        foreach (Post::all() as $p) {
            foreach ($p->media ?? [] as $m) {
                @unlink(public_path('media/'.$m['path']));
            }
        }
        parent::tearDown();
    }

    private function owner(): static
    {
        return $this->withSession(['owner' => true, 'owner_since' => time(), 'owner_epoch' => 0]);
    }

    public function test_a_picture_post_made_by_hand_goes_out_on_the_chosen_platforms(): void
    {
        config(['hub.pushsms.key' => '', 'hub.meta.app_id' => '1']);
        Setting::put('switch.poster', '1');
        Setting::put('switch.blog', '1');
        PlatformAccount::create(['platform' => 'facebook', 'name' => 'R', 'remote_id' => '111', 'token' => 't', 'enabled' => true]);
        Http::fake(['graph.facebook.com/*/111/photos' => Http::response(['id' => 'ph', 'post_id' => '111_5']), '*' => Http::response(['permalink_url' => 'https://www.facebook.com/x'])]);

        $this->owner()->get('/admin/posts')->assertSee('/admin/posts/new');
        $this->owner()->get('/admin/posts/new')->assertOk();
        $this->post('/admin/posts/new', ['caption' => 'x'])->assertRedirect();
        $this->owner()->post('/admin/posts/new', ['caption' => 'Habari', 'platforms' => ['facebook'], 'when' => 'now', 'product' => 'rehopos', 'lang' => 'sw', 'cta' => 'whatsapp'])
            ->assertSessionHasErrors('picture');

        $tall = UploadedFile::fake()->image('tall.png', 400, 1000);
        $this->owner()->post('/admin/posts/new', ['picture' => $tall, 'caption' => "Ofa ya leo\nKaribu dukani", 'platforms' => ['facebook', 'whatsapp'],
            'when' => 'now', 'product' => 'rehopos', 'lang' => 'sw', 'cta' => 'whatsapp'])->assertSessionHasNoErrors()->assertRedirect();
        $p = Post::sole();
        $this->assertSame(['AD01', 'Ofa ya leo', 'social'], [$p->code, $p->title, $p->type]);
        [$w, $h, $type] = getimagesize(public_path('media/'.$p->cover));
        $this->assertSame([IMAGETYPE_JPEG, 0.8], [$type, round($w / $h, 2)], 'padded to a shape Instagram takes');
        $this->assertEquals(['facebook' => 'pending', 'whatsapp' => 'pending', 'instagram' => 'skipped'], $p->targets->pluck('status', 'platform')->only(['facebook', 'whatsapp', 'instagram'])->all());

        $this->artisan('hub:post-due')->assertSuccessful();
        $this->assertSame(['posted', 'manual'], [$p->targets()->where('platform', 'facebook')->value('status'), $p->targets()->where('platform', 'whatsapp')->value('status')]);
        $this->get('/p/AD01')->assertOk()->assertSee('Karibu dukani');

        $this->owner()->post('/admin/posts/new', ['picture' => UploadedFile::fake()->image('a.jpg', 800, 800), 'caption' => 'Kesho', 'platforms' => ['instagram'],
            'when' => 'later', 'publish_at' => now()->addDay()->setTimezone('Africa/Dar_es_Salaam')->format('Y-m-d\TH:i'), 'product' => 'daycare', 'lang' => 'sw', 'cta' => 'trial_daycare'])->assertSessionHasNoErrors();
        $this->assertSame(['AD02', 'scheduled'], [Post::latest('id')->first()->code, Post::latest('id')->first()->status]);
        $this->owner()->post('/admin/posts/new', ['picture' => UploadedFile::fake()->createWithContent('x.png', 'not a picture'), 'caption' => 'x', 'platforms' => ['instagram'],
            'when' => 'now', 'product' => 'daycare', 'lang' => 'sw', 'cta' => 'whatsapp'])->assertSessionHasErrors('picture');
    }
}

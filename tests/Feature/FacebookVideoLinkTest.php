<?php

namespace Tests\Feature;

use App\Models\PlatformAccount;
use App\Services\Meta;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class FacebookVideoLinkTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_video_link_opens_facebook_and_not_our_own_site(): void
    {
        Http::fake(['graph.facebook.com/*/111/videos' => Http::response(['id' => 'vid1']), 'graph.facebook.com/*/vid1*' => Http::response(['permalink_url' => '/reel/vid1/'])]);
        $fb = PlatformAccount::create(['platform' => 'facebook', 'name' => 'RehoSpace', 'remote_id' => '111', 'token' => 'page-token', 'enabled' => true]);
        $this->assertSame(['vid1', 'https://www.facebook.com/reel/vid1/'], app(Meta::class)->postFacebook($fb, 'Habari', ['kind' => 'video', 'url' => 'https://x.test/v.mp4'], null));
    }
}

<?php

namespace App\Services;

use App\Models\PlatformAccount;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Facebook Page + Instagram (Graph API). The owner signs in once; we keep a long-lived
 * user token (platform "meta_user") and the chosen Page's token, which does not expire
 * when it comes from a long-lived user token. Instagram uses the same Page token.
 */
class Meta
{
    public function configured(): bool
    {
        return (string) config('hub.meta.app_id') !== '' && (string) config('hub.meta.app_secret') !== '';
    }

    public function redirectUri(): string
    {
        return rtrim(config('site.url'), '/').'/admin/connect/meta/callback';
    }

    public function authorizeUrl(string $state): string
    {
        $q = ['client_id' => config('hub.meta.app_id'), 'redirect_uri' => $this->redirectUri(), 'state' => $state, 'response_type' => 'code'];
        if ($config = config('hub.meta.config_id')) {
            $q += ['config_id' => $config, 'override_default_response_type' => 'true'];
        } else {
            $q['scope'] = config('hub.meta.scopes');
        }

        return 'https://www.facebook.com/'.config('hub.meta.graph').'/dialog/oauth?'.http_build_query($q);
    }

    /** Code from the callback -> long-lived user token, saved as "meta_user". */
    public function connect(string $code): PlatformAccount
    {
        $short = $this->get('oauth/access_token', [
            'client_id' => config('hub.meta.app_id'), 'client_secret' => config('hub.meta.app_secret'),
            'redirect_uri' => $this->redirectUri(), 'code' => $code,
        ])['access_token'];
        $long = $this->get('oauth/access_token', [
            'grant_type' => 'fb_exchange_token', 'client_id' => config('hub.meta.app_id'),
            'client_secret' => config('hub.meta.app_secret'), 'fb_exchange_token' => $short,
        ]);
        $me = $this->get('me', ['fields' => 'id,name', 'access_token' => $long['access_token']]);

        $user = PlatformAccount::firstOrNew(['platform' => 'meta_user']);
        $user->fill(['name' => $me['name'] ?? null, 'remote_id' => $me['id'] ?? null, 'enabled' => true]);
        $user->token = $long['access_token'];
        $user->token_expires_at = isset($long['expires_in']) ? now()->addSeconds((int) $long['expires_in']) : null;
        $user->save();

        return $user;
    }

    /** Pages the signed-in person manages, with their linked Instagram account. */
    public function pages(PlatformAccount $user): array
    {
        $res = $this->get('me/accounts', [
            'fields' => 'id,name,access_token,instagram_business_account{id,username}', 'limit' => 50, 'access_token' => $user->token,
        ]);

        return $res['data'] ?? [];
    }

    /** Save the chosen Page as "facebook" and its Instagram account as "instagram". */
    public function choosePage(PlatformAccount $user, string $pageId): array
    {
        $page = collect($this->pages($user))->firstWhere('id', $pageId);
        if (! $page) {
            throw new RuntimeException('That Page was not found. Connect again.');
        }

        $fb = PlatformAccount::firstOrNew(['platform' => 'facebook']);
        $fb->fill(['name' => $page['name'], 'remote_id' => $page['id'], 'enabled' => true, 'token_expires_at' => null]);
        $fb->token = $page['access_token'];
        $fb->save();

        $ig = null;
        if ($igAcc = $page['instagram_business_account'] ?? null) {
            $ig = PlatformAccount::firstOrNew(['platform' => 'instagram']);
            $ig->fill(['name' => '@'.($igAcc['username'] ?? $igAcc['id']), 'remote_id' => $igAcc['id'], 'enabled' => true, 'token_expires_at' => null]);
            $ig->token = $page['access_token'];
            $ig->save();
        }

        return [$fb, $ig];
    }

    /** Throws when the Page (or its Instagram account) cannot be used with our saved access. */
    public function verifyPage(PlatformAccount $acc): void
    {
        $this->get((string) $acc->remote_id, ['fields' => 'id', 'access_token' => $acc->token]);
        $user = PlatformAccount::for('meta_user');
        if ($user && ! collect($this->pages($user))->contains('id', PlatformAccount::for('facebook')?->remote_id)) {
            throw new RuntimeException('Facebook no longer lists our Page for this sign-in. Tick the Page when you reconnect.');
        }
    }

    // ------------------------------------------------------------------ Facebook

    /** @return array{0: string, 1: ?string} remote id and permalink */
    public function postFacebook(PlatformAccount $fb, string $message, ?array $media, ?string $link): array
    {
        $page = $fb->remote_id;
        if ($media && $media['kind'] === 'video') {
            $id = $this->post("$page/videos", ['file_url' => $media['url'], 'description' => $message, 'access_token' => $fb->token])['id'];
        } elseif ($media) {
            $r = $this->post("$page/photos", ['url' => $media['url'], 'caption' => $message, 'published' => 'true', 'access_token' => $fb->token]);
            $id = $r['post_id'] ?? $r['id'];
        } else {
            $id = $this->post("$page/feed", array_filter(['message' => $message, 'link' => $link, 'access_token' => $fb->token]))['id'];
        }
        $permalink = rescue(fn () => $this->get($id, ['fields' => 'permalink_url', 'access_token' => $fb->token])['permalink_url'] ?? null, null, false);

        // Facebook gives videos and reels as a path only (/reel/123/).
        if (is_string($permalink) && str_starts_with($permalink, '/')) {
            $permalink = 'https://www.facebook.com'.$permalink;
        }

        return [(string) $id, $permalink];
    }

    // ------------------------------------------------------------------ Instagram (two steps: container, then publish)

    /** Create the media container; videos are posted as Reels. */
    public function instagramContainer(PlatformAccount $ig, string $caption, array $media): string
    {
        $params = $media['kind'] === 'video'
            ? ['media_type' => 'REELS', 'video_url' => $media['url'], 'caption' => $caption, 'share_to_feed' => 'true']
            : ['image_url' => $media['url'], 'caption' => $caption];

        return (string) $this->post($ig->remote_id.'/media', $params + ['access_token' => $ig->token])['id'];
    }

    /** FINISHED, IN_PROGRESS, ERROR, EXPIRED or PUBLISHED. */
    public function containerStatus(PlatformAccount $ig, string $container): string
    {
        return (string) ($this->get($container, ['fields' => 'status_code', 'access_token' => $ig->token])['status_code'] ?? 'IN_PROGRESS');
    }

    /** @return array{0: string, 1: ?string} */
    public function instagramPublish(PlatformAccount $ig, string $container): array
    {
        $id = (string) $this->post($ig->remote_id.'/media_publish', ['creation_id' => $container, 'access_token' => $ig->token])['id'];
        $permalink = rescue(fn () => $this->get($id, ['fields' => 'permalink', 'access_token' => $ig->token])['permalink'] ?? null, null, false);

        return [$id, $permalink];
    }

    // ------------------------------------------------------------------ HTTP

    private function url(string $path): string
    {
        return 'https://graph.facebook.com/'.config('hub.meta.graph').'/'.ltrim($path, '/');
    }

    private function get(string $path, array $query): array
    {
        return $this->check(Http::timeout(30)->acceptJson()->get($this->url($path), $query));
    }

    private function post(string $path, array $form): array
    {
        return $this->check(Http::timeout(60)->acceptJson()->asForm()->post($this->url($path), $form));
    }

    private function check($res): array
    {
        if ($res->successful() && ! $res->json('error')) {
            return $res->json() ?? [];
        }
        $e = $res->json('error') ?? [];
        $msg = $e['error_user_msg'] ?? $e['message'] ?? ('HTTP '.$res->status());
        if (($e['code'] ?? null) == 190) {
            // Facebook also answers this for a short while when nothing is wrong, so it is not called "ended" here: see AccountHealth.
            $msg = 'Facebook refused this ('.trim((string) preg_replace('/\s+/', ' ', $msg)).')';
        }

        throw new RuntimeException('Meta: '.$msg);
    }
}

<?php

namespace App\Services;

use App\Models\PlatformAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Pinterest API v5. The owner connects once and picks a board; pins carry the post's
 * tracked link. Access tokens last 30 days and are refreshed here by themselves
 * (refresh token: 1 year). With Trial access (PINTEREST_MODE=sandbox) pins go to
 * Pinterest's sandbox and only the owner sees them; set production after Standard access.
 */
class Pinterest
{
    public function configured(): bool
    {
        return (string) config('hub.pinterest.app_id') !== '' && (string) config('hub.pinterest.app_secret') !== '';
    }

    public function sandbox(): bool
    {
        return config('hub.pinterest.mode') !== 'production';
    }

    public function redirectUri(): string
    {
        return rtrim(config('site.url'), '/').'/admin/connect/pinterest/callback';
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://www.pinterest.com/oauth/?'.http_build_query([
            'client_id' => config('hub.pinterest.app_id'), 'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code', 'scope' => config('hub.pinterest.scopes'), 'state' => $state,
        ]);
    }

    public function connect(string $code): PlatformAccount
    {
        $t = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->redirectUri(), 'continuous_refresh' => 'true']);
        $acc = PlatformAccount::firstOrNew(['platform' => 'pinterest']);
        $acc->enabled = true;
        $this->store($acc, $t);
        $me = $this->check($this->api($acc->token, false)->get('/user_account'));
        $acc->name = $me['username'] ?? null;
        $acc->save();

        return $acc;
    }

    /** A valid access token, refreshed when it has under a day left. */
    public function token(PlatformAccount $acc): string
    {
        if ($acc->token_expires_at && $acc->token_expires_at->gt(now()->addDay())) {
            return $acc->token;
        }
        if (! $acc->refresh_token) {
            throw new RuntimeException('Pinterest access ended. Connect Pinterest again.');
        }
        $this->store($acc, $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $acc->refresh_token]));

        return $acc->token;
    }

    /** @return array<int, array{id: string, name: string}> */
    public function boards(PlatformAccount $acc): array
    {
        $items = $this->check($this->api($this->token($acc))->get('/boards', ['page_size' => 100]))['items'] ?? [];

        return array_map(fn ($b) => ['id' => (string) $b['id'], 'name' => (string) ($b['name'] ?? $b['id'])], $items);
    }

    public function createBoard(PlatformAccount $acc, string $name): array
    {
        $b = $this->check($this->api($this->token($acc))->post('/boards', ['name' => $name, 'privacy' => 'PUBLIC']));

        return ['id' => (string) $b['id'], 'name' => (string) ($b['name'] ?? $name)];
    }

    /** @return array{0: string, 1: string} pin id and link */
    public function pin(PlatformAccount $acc, string $title, string $description, string $imageUrl, string $link): array
    {
        $board = $acc->extra['board_id'] ?? null;
        if (! $board) {
            throw new RuntimeException('No Pinterest board chosen. Open Home > Pinterest and pick one.');
        }
        $pin = $this->check($this->api($this->token($acc))->post('/pins', [
            'board_id' => $board,
            'title' => mb_substr($title, 0, 100),
            'description' => mb_substr($description, 0, 500),
            'link' => $link,
            'alt_text' => mb_substr($title, 0, 500),
            'media_source' => ['source_type' => 'image_url', 'url' => $imageUrl],
        ]));

        return [(string) $pin['id'], 'https://www.pinterest.com/pin/'.$pin['id'].'/'];
    }

    private function tokenRequest(array $form): array
    {
        $res = Http::timeout(30)->asForm()->acceptJson()
            ->withBasicAuth((string) config('hub.pinterest.app_id'), (string) config('hub.pinterest.app_secret'))
            ->post('https://api.pinterest.com/v5/oauth/token', $form);
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('Pinterest: '.($res->json('message') ?? 'sign-in failed (HTTP '.$res->status().')').'. Connect Pinterest again.');
        }

        return $res->json();
    }

    private function store(PlatformAccount $acc, array $t): void
    {
        $acc->token = $t['access_token'];
        $acc->refresh_token = $t['refresh_token'] ?? $acc->refresh_token;
        $acc->token_expires_at = now()->addSeconds((int) ($t['expires_in'] ?? 2592000));
        $acc->extra = array_merge($acc->extra ?? [], array_filter([
            'scope' => $t['scope'] ?? null,
            'refresh_expires_at' => isset($t['refresh_token_expires_in']) ? now()->addSeconds((int) $t['refresh_token_expires_in'])->toIso8601String() : null,
            'mode' => $this->sandbox() ? 'sandbox' : 'production',
        ]));
        if ($acc->exists) {
            $acc->save();
        }
    }

    private function api(string $token, ?bool $sandbox = null): PendingRequest
    {
        $host = ($sandbox ?? $this->sandbox()) ? 'https://api-sandbox.pinterest.com/v5' : 'https://api.pinterest.com/v5';

        return Http::timeout(60)->withToken($token)->acceptJson()->baseUrl($host);
    }

    private function check(Response $res): array
    {
        if ($res->successful()) {
            return $res->json() ?? [];
        }
        $msg = $res->json('message') ?? ('HTTP '.$res->status());
        if ($res->status() === 401) {
            $msg = 'Pinterest access ended ('.$msg.'). Connect Pinterest again.';
        }

        throw new RuntimeException('Pinterest: '.$msg);
    }
}

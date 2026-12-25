<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\PlatformAccount;
use App\Models\WorkspaceAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * TikTok Login Kit (web) + Content Posting API, Direct Post with FILE_UPLOAD.
 * Our own account lives encrypted in platform_accounts (platform "tiktok"); customers' accounts in
 * workspace_accounts (RehoSpace Workspace), with their own callback. Access tokens last
 * 2 hours; every refresh returns a NEW refresh token, which replaces the stored one.
 */
class TikTok
{
    public const AUTH_URL = 'https://www.tiktok.com/v2/auth/authorize/';
    public const API = 'https://open.tiktokapis.com/v2/';

    public function mode(): string
    {
        return config('hub.tiktok.mode') === 'production' ? 'production' : 'sandbox';
    }

    public function configured(): bool
    {
        return $this->key() !== '' && $this->secret() !== '';
    }

    public function redirectUri(): string
    {
        return rtrim(config('site.url'), '/').'/admin/connect/tiktok/callback';
    }

    /** Where TikTok sends a customer back after connecting their own account (one address for both languages). */
    public function workspaceRedirectUri(): string
    {
        return rtrim(config('site.url'), '/').'/account/workspace/tiktok/callback';
    }

    public function authorizeUrl(string $state, ?string $redirectUri = null): string
    {
        return self::AUTH_URL.'?'.http_build_query([
            'client_key' => $this->key(),
            'scope' => config('hub.tiktok.scopes'),
            'response_type' => 'code',
            'redirect_uri' => $redirectUri ?? $this->redirectUri(),
            'state' => $state,
        ]);
    }

    /**
     * A customer connects their own TikTok to the workspace. One TikTok account belongs to one customer.
     */
    public function connectWorkspace(Customer $customer, string $code): WorkspaceAccount
    {
        $t = $this->tokenRequest(['code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $this->workspaceRedirectUri()]);
        $user = $this->api($t['access_token'])->get(self::API.'user/info/', ['fields' => 'open_id,avatar_url,display_name'])->json('data.user', []);
        $openId = (string) ($t['open_id'] ?? ($user['open_id'] ?? ''));
        if ($openId === '') {
            throw new RuntimeException('TikTok did not say which account this is. Try again.');
        }
        $account = WorkspaceAccount::firstOrNew(['platform' => 'tiktok', 'remote_id' => $openId]);
        if ($account->exists && (int) $account->customer_id !== (int) $customer->id) {
            throw new RuntimeException('This TikTok account is already connected to another RehoSpace account.');
        }
        $account->customer_id = $customer->id;
        $this->store($account, $t);
        $account->fill(['name' => $user['display_name'] ?? null, 'enabled' => true]);
        $account->extra = array_merge($account->extra ?? [], ['avatar' => $user['avatar_url'] ?? null, 'scope' => $t['scope'] ?? null, 'mode' => $this->mode()]);
        $account->save();

        return $account;
    }

    /** Swap the code from the callback for tokens and save the account. */
    public function connect(string $code): PlatformAccount
    {
        $t = $this->tokenRequest(['code' => $code, 'grant_type' => 'authorization_code', 'redirect_uri' => $this->redirectUri()]);
        $account = PlatformAccount::firstOrNew(['platform' => 'tiktok']);
        $this->store($account, $t);

        $user = $this->api($t['access_token'])->get(self::API.'user/info/', ['fields' => 'open_id,avatar_url,display_name'])->json('data.user', []);
        $account->fill([
            'remote_id' => $t['open_id'] ?? ($user['open_id'] ?? null),
            'name' => $user['display_name'] ?? null,
            'enabled' => true,
        ]);
        $account->extra = array_merge($account->extra ?? [], ['avatar' => $user['avatar_url'] ?? null, 'scope' => $t['scope'] ?? null, 'mode' => $this->mode()]);
        $account->save();

        return $account;
    }

    /** A valid access token, refreshed when it has under 5 minutes left. */
    public function token(PlatformAccount|WorkspaceAccount $account): string
    {
        if ($account->token && $account->token_expires_at && $account->token_expires_at->gt(now()->addMinutes(5))) {
            return $account->token;
        }
        if (! $account->refresh_token) {
            throw new RuntimeException('TikTok is not connected. Connect it again.');
        }
        $t = $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $account->refresh_token]);
        $this->store($account, $t);
        $account->save();

        return $account->token;
    }

    /** Latest creator info: nickname, privacy options, interaction limits, max duration. */
    public function creatorInfo(PlatformAccount|WorkspaceAccount $account): array
    {
        $res = $this->api($this->token($account))->post(self::API.'post/publish/creator_info/query/', (object) []);

        return ['data' => $res->json('data', []), 'error' => $res->json('error.code', 'unknown'), 'message' => $res->json('error.message')];
    }

    /**
     * Start a Direct Post and send the file in one piece (files up to 64 MB).
     *
     * @return string publish_id
     */
    public function postVideo(PlatformAccount|WorkspaceAccount $account, array $postInfo, string $path, string $mime, ?int $size = null): string
    {
        $size = $size ?: (int) filesize($path);
        if ($size < 1) {
            throw new RuntimeException('The video file is empty.');
        }
        $token = $this->token($account);
        $res = $this->api($token)->post(self::API.'post/publish/video/init/', [
            'post_info' => $postInfo,
            'source_info' => ['source' => 'FILE_UPLOAD', 'video_size' => $size, 'chunk_size' => $size, 'total_chunk_count' => 1],
        ]);
        if ($res->json('error.code') !== 'ok') {
            throw new RuntimeException($this->explain($res->json('error.code'), $res->json('error.message')));
        }

        $fh = fopen($path, 'rb');
        try {
            $up = Http::timeout(300)->withHeaders([
                'Content-Type' => $mime,
                'Content-Range' => 'bytes 0-'.($size - 1).'/'.$size,
            ])->withBody($fh, $mime)->put($res->json('data.upload_url'));
        } finally {
            if (is_resource($fh)) {
                fclose($fh);   // the scheduler runs many posts in one process: never leave files open
            }
        }
        if (! $up->successful()) {
            throw new RuntimeException('The video upload to TikTok failed (HTTP '.$up->status().'). Try again.');
        }

        return (string) $res->json('data.publish_id');
    }

    public function status(PlatformAccount|WorkspaceAccount $account, string $publishId): array
    {
        $res = $this->api($this->token($account))->post(self::API.'post/publish/status/fetch/', ['publish_id' => $publishId]);

        return ['status' => $res->json('data.status'), 'fail_reason' => $res->json('data.fail_reason'), 'error' => $res->json('error.code'),
            'post_ids' => array_map('strval', (array) $res->json('data.publicaly_available_post_id', []))];   // sic: TikTok's spelling
    }

    public function disconnect(PlatformAccount|WorkspaceAccount $account): void
    {
        if ($account->token) {
            rescue(fn () => Http::asForm()->timeout(20)->post(self::API.'oauth/revoke/', [
                'client_key' => $this->key(), 'client_secret' => $this->secret(), 'token' => $account->token,
            ]), report: false);
        }
        $account->delete();
    }

    public function explain(?string $code, ?string $message = null): string
    {
        return match ($code) {
            'spam_risk_too_many_posts' => 'TikTok daily post limit reached for this account. Try again tomorrow.',
            'spam_risk_user_banned_from_posting' => 'TikTok is not letting this account post right now.',
            'reached_active_user_cap' => 'The app reached its daily TikTok user limit. Try again later.',
            'unaudited_client_can_only_post_to_private_accounts' => 'Until TikTok approves the app, the TikTok account must be set to private and posts are "Only me".',
            'privacy_level_option_mismatch' => 'That privacy choice is not available for this account. Choose again.',
            'access_token_invalid', 'scope_not_authorized' => 'TikTok access has ended. Connect TikTok again.',
            'rate_limit_exceeded' => 'Too many tries. Wait a minute and try again.',
            default => 'TikTok said: '.($message ?: $code ?: 'unknown error'),
        };
    }

    private function tokenRequest(array $params): array
    {
        $res = Http::asForm()->timeout(20)->post(self::API.'oauth/token/', $params + [
            'client_key' => $this->key(), 'client_secret' => $this->secret(),
        ]);
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('TikTok sign-in failed: '.($res->json('error_description') ?: $res->json('error') ?: 'HTTP '.$res->status()));
        }

        return $res->json();
    }

    private function store(PlatformAccount|WorkspaceAccount $account, array $t): void
    {
        $account->token = $t['access_token'];
        $account->refresh_token = $t['refresh_token'] ?? $account->refresh_token;
        $account->token_expires_at = now()->addSeconds((int) ($t['expires_in'] ?? 7200));
        $account->extra = array_merge($account->extra ?? [], [
            'refresh_expires_at' => now()->addSeconds((int) ($t['refresh_expires_in'] ?? 0))->toIso8601String(),
        ]);
    }

    private function api(string $token): PendingRequest
    {
        return Http::withToken($token)->timeout(30)->acceptJson()->asJson()
            ->withHeaders(['Content-Type' => 'application/json; charset=UTF-8']);
    }

    private function key(): string
    {
        return (string) config('hub.tiktok.'.$this->mode().'.key');
    }

    private function secret(): string
    {
        return (string) config('hub.tiktok.'.$this->mode().'.secret');
    }
}

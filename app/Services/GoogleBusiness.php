<?php

namespace App\Services;

use App\Models\PlatformAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * Google Business Profile: posts ("What's new" updates) on RehoSpace's own business profile.
 * The owner connects once with Google and picks the business; access tokens last an hour and are
 * renewed here with the refresh token. Google answers only after it has approved Business Profile
 * API access for our Google Cloud project; until then every call is refused (quota 0).
 *
 * Google refuses posts that contain a phone number, so numbers are taken out of the text and
 * the post carries a "Learn more" button to the post's tracked link instead.
 */
class GoogleBusiness
{
    public const SUMMARY_MAX = 1500;

    public function configured(): bool
    {
        return (string) config('hub.google.client_id') !== '' && (string) config('hub.google.client_secret') !== '';
    }

    public function redirectUri(): string
    {
        return rtrim(config('site.url'), '/').'/admin/connect/google/callback';
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://accounts.google.com/o/oauth2/v2/auth?'.http_build_query([
            'client_id' => config('hub.google.client_id'), 'redirect_uri' => $this->redirectUri(),
            'response_type' => 'code', 'scope' => config('hub.google.scopes'), 'state' => $state,
            // offline + consent: Google gives a refresh token, so posting keeps working without the owner.
            'access_type' => 'offline', 'prompt' => 'consent', 'include_granted_scopes' => 'true',
        ]);
    }

    public function connect(string $code): PlatformAccount
    {
        $t = $this->tokenRequest(['grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->redirectUri()]);
        $acc = PlatformAccount::firstOrNew(['platform' => 'google']);
        $acc->enabled = true;
        $this->store($acc, $t);
        $acc->save();

        return $acc;
    }

    /** A valid access token, renewed when it has under five minutes left. */
    public function token(PlatformAccount $acc): string
    {
        if ($acc->token_expires_at && $acc->token_expires_at->gt(now()->addMinutes(5))) {
            return $acc->token;
        }
        if (! $acc->refresh_token) {
            throw new RuntimeException('Google access ended. Connect Google again.');
        }
        $this->store($acc, $this->tokenRequest(['grant_type' => 'refresh_token', 'refresh_token' => $acc->refresh_token]));

        return $acc->token;
    }

    /**
     * Every business the connected Google user manages.
     *
     * @return array<int, array{account: string, location: string, title: string, address: string}>
     */
    public function locations(PlatformAccount $acc): array
    {
        $token = $this->token($acc);
        $accounts = $this->check(Http::timeout(30)->withToken($token)->acceptJson()
            ->get('https://mybusinessaccountmanagement.googleapis.com/v1/accounts'))['accounts'] ?? [];

        $out = [];
        foreach ($accounts as $a) {
            $res = $this->check(Http::timeout(30)->withToken($token)->acceptJson()
                ->get('https://mybusinessbusinessinformation.googleapis.com/v1/'.$a['name'].'/locations', [
                    'readMask' => 'name,title,storefrontAddress', 'pageSize' => 100,
                ]));
            foreach ($res['locations'] ?? [] as $l) {
                $addr = $l['storefrontAddress'] ?? [];
                $out[] = [
                    'account' => (string) $a['name'],                       // accounts/123
                    'location' => (string) $l['name'],                      // locations/456
                    'title' => (string) ($l['title'] ?? $l['name']),
                    'address' => trim(implode(', ', array_filter([implode(' ', $addr['addressLines'] ?? []), $addr['locality'] ?? null]))),
                ];
            }
        }

        return $out;
    }

    /**
     * Publish one "What's new" post on the chosen business.
     *
     * @return array{0: string, 1: ?string} post name and its public link
     */
    public function post(PlatformAccount $acc, string $text, ?string $imageUrl, ?string $link, string $lang = 'sw'): array
    {
        $account = $acc->extra['account'] ?? null;
        $location = $acc->extra['location'] ?? null;
        if (! $account || ! $location) {
            throw new RuntimeException('No Google business chosen. Open Home > Google Business Profile and pick one.');
        }

        $body = array_filter([
            'languageCode' => $lang === 'en' ? 'en' : 'sw',
            'topicType' => 'STANDARD',
            'summary' => self::summary($text),
            'callToAction' => $link ? ['actionType' => 'LEARN_MORE', 'url' => $link] : null,
            'media' => $imageUrl ? [['mediaFormat' => 'PHOTO', 'sourceUrl' => $imageUrl]] : null,
        ]);

        $res = $this->check(Http::timeout(60)->withToken($this->token($acc))->acceptJson()
            ->post('https://mybusiness.googleapis.com/v4/'.$account.'/'.$location.'/localPosts', $body));

        return [(string) ($res['name'] ?? ''), $res['searchUrl'] ?? null];
    }

    /** Google's rules: no phone numbers in the text, at most 1500 characters. */
    public static function summary(string $text): string
    {
        $text = preg_replace('/(?<!\w)(\+?255|0)[\s-]?[67]\d{2}[\s-]?\d{3}[\s-]?\d{3}(?!\d)/', '', $text);
        $text = preg_replace('/(?<![\w\/])\+?\d[\d\s-]{8,}\d(?![\w\/])/', '', (string) $text);
        $text = trim(preg_replace("/[ \t]+\n/", "\n", preg_replace('/[ \t]{2,}/', ' ', (string) $text)));

        return mb_substr($text, 0, self::SUMMARY_MAX);
    }

    private function tokenRequest(array $form): array
    {
        $res = Http::timeout(30)->asForm()->acceptJson()->post('https://oauth2.googleapis.com/token', $form + [
            'client_id' => config('hub.google.client_id'), 'client_secret' => config('hub.google.client_secret'),
        ]);
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('Google: '.($res->json('error_description') ?? $res->json('error') ?? 'sign-in failed (HTTP '.$res->status().')').'. Connect Google again.');
        }

        return $res->json();
    }

    private function store(PlatformAccount $acc, array $t): void
    {
        $acc->token = $t['access_token'];
        // Google sends a refresh token only on the first consent; keep the one we have otherwise.
        $acc->refresh_token = $t['refresh_token'] ?? $acc->refresh_token;
        $acc->token_expires_at = now()->addSeconds((int) ($t['expires_in'] ?? 3600));
        $acc->extra = array_merge($acc->extra ?? [], array_filter(['scope' => $t['scope'] ?? null]));
        if ($acc->exists) {
            $acc->save();
        }
    }

    private function check(Response $res): array
    {
        if ($res->successful()) {
            return $res->json() ?? [];
        }
        $msg = $res->json('error.message') ?? ('HTTP '.$res->status());
        $low = strtolower((string) $msg);
        if ($res->status() === 401) {
            throw new RuntimeException('Google: access ended ('.$msg.'). Connect Google again.');
        }
        // Not our fault and not the post's: Google has not opened the API for the project yet (quota 0, or the
        // posting API only appears after approval). The poster waits quietly instead of failing (see Poster).
        if ($res->status() === 429 || str_contains($low, 'quota')
            || ($res->status() === 403 && (str_contains($low, 'has not been used') || str_contains($low, 'is disabled') || str_contains($low, 'not been enabled')))) {
            throw new GoogleAccessPending('Google: Business Profile API access is not open for our project yet: '.$msg);
        }

        throw new RuntimeException('Google: '.$msg);
    }
}

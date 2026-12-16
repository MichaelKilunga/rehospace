<?php

namespace App\Services;

use App\Models\PlatformAccount;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * LinkedIn: posts to the owner's personal profile ("Share on LinkedIn" + "Sign In with LinkedIn
 * using OpenID Connect" products; scopes openid profile w_member_social). A company page needs the
 * Community Management API later. Tokens last 60 days and cannot be refreshed: the dashboard warns
 * 7 days before, and the owner presses Connect again.
 */
class LinkedIn
{
    public function configured(): bool
    {
        return (string) config('hub.linkedin.client_id') !== '' && (string) config('hub.linkedin.client_secret') !== '';
    }

    public function redirectUri(): string
    {
        return rtrim(config('site.url'), '/').'/admin/connect/linkedin/callback';
    }

    public function authorizeUrl(string $state): string
    {
        return 'https://www.linkedin.com/oauth/v2/authorization?'.http_build_query([
            'response_type' => 'code', 'client_id' => config('hub.linkedin.client_id'),
            'redirect_uri' => $this->redirectUri(), 'state' => $state, 'scope' => config('hub.linkedin.scopes'),
        ]);
    }

    public function connect(string $code): PlatformAccount
    {
        $res = Http::timeout(30)->asForm()->acceptJson()->post('https://www.linkedin.com/oauth/v2/accessToken', [
            'grant_type' => 'authorization_code', 'code' => $code, 'redirect_uri' => $this->redirectUri(),
            'client_id' => config('hub.linkedin.client_id'), 'client_secret' => config('hub.linkedin.client_secret'),
        ]);
        if (! $res->successful() || ! $res->json('access_token')) {
            throw new RuntimeException('LinkedIn: '.($res->json('error_description') ?? 'sign-in failed (HTTP '.$res->status().')'));
        }
        $token = $res->json('access_token');
        $me = $this->check(Http::timeout(30)->withToken($token)->acceptJson()->get('https://api.linkedin.com/v2/userinfo'));
        if (empty($me['sub'])) {
            throw new RuntimeException('LinkedIn did not say who signed in. Check that the app has "Sign In with LinkedIn using OpenID Connect".');
        }

        $acc = PlatformAccount::firstOrNew(['platform' => 'linkedin']);
        $acc->fill(['name' => $me['name'] ?? null, 'remote_id' => $me['sub'], 'enabled' => true]);
        $acc->token = $token;
        $acc->refresh_token = $res->json('refresh_token');
        $acc->token_expires_at = now()->addSeconds((int) ($res->json('expires_in') ?: 5184000));
        $acc->extra = ['scope' => $res->json('scope')];
        $acc->save();

        return $acc;
    }

    /** A harmless call (an unused upload slot) that proves the token, the posting permission and the API version work. */
    public function verify(PlatformAccount $acc): void
    {
        $this->uploadSlot($acc);
    }

    public function author(PlatformAccount $acc): string
    {
        return 'urn:li:person:'.$acc->remote_id;
    }

    /** Upload a picture; returns its urn (urn:li:image:...), ready to post at once. */
    public function uploadImage(PlatformAccount $acc, string $file): string
    {
        $init = $this->uploadSlot($acc);
        $put = Http::timeout(120)->withToken($acc->token)->withBody(file_get_contents($file), 'application/octet-stream')->put($init['value']['uploadUrl']);
        if (! $put->successful()) {
            throw new RuntimeException('LinkedIn: picture upload failed (HTTP '.$put->status().').');
        }

        return $init['value']['image'];
    }

    /** Upload a video in parts; returns its urn. LinkedIn then processes it for a while. */
    public function uploadVideo(PlatformAccount $acc, string $file): string
    {
        $size = filesize($file);
        $init = $this->check($this->api($acc)->post('https://api.linkedin.com/rest/videos?action=initializeUpload', [
            'initializeUploadRequest' => ['owner' => $this->author($acc), 'fileSizeBytes' => $size, 'uploadCaptions' => false, 'uploadThumbnail' => false],
        ]))['value'];

        $etags = [];
        $fh = fopen($file, 'rb');
        try {
            foreach ($init['uploadInstructions'] as $part) {
                fseek($fh, (int) $part['firstByte']);
                $bytes = fread($fh, (int) $part['lastByte'] - (int) $part['firstByte'] + 1);
                $put = Http::timeout(300)->withToken($acc->token)->withBody($bytes, 'application/octet-stream')->put($part['uploadUrl']);
                if (! $put->successful()) {
                    throw new RuntimeException('LinkedIn: video upload failed (HTTP '.$put->status().').');
                }
                $etags[] = trim((string) $put->header('ETag'), '"');
            }
        } finally {
            fclose($fh);
        }

        $this->check($this->api($acc)->post('https://api.linkedin.com/rest/videos?action=finalizeUpload', [
            'finalizeUploadRequest' => ['video' => $init['video'], 'uploadToken' => $init['uploadToken'] ?? '', 'uploadedPartIds' => $etags],
        ]));

        return $init['video'];
    }

    /** PROCESSING, AVAILABLE, PROCESSING_FAILED, WAITING_UPLOAD ... */
    public function videoStatus(PlatformAccount $acc, string $urn): string
    {
        return (string) ($this->check($this->api($acc)->get('https://api.linkedin.com/rest/videos/'.rawurlencode($urn)))['status'] ?? 'PROCESSING');
    }

    /** @return array{0: string, 1: string} post urn and permalink */
    public function post(PlatformAccount $acc, string $text, ?string $mediaUrn, string $title, ?string $video = null): array
    {
        $body = [
            'author' => $this->author($acc),
            'commentary' => self::littleText($text),
            'visibility' => 'PUBLIC',
            'distribution' => ['feedDistribution' => 'MAIN_FEED', 'targetEntities' => [], 'thirdPartyDistributionChannels' => []],
            'lifecycleState' => 'PUBLISHED',
            'isReshareDisabledByAuthor' => false,
        ];
        if ($video) {
            // A YouTube link: LinkedIn shows it as a card, with our picture on it.
            $body['content'] = ['article' => array_filter(['source' => $video, 'title' => mb_substr($title, 0, 200), 'thumbnail' => $mediaUrn])];
        } elseif ($mediaUrn) {
            $body['content'] = ['media' => ['title' => mb_substr($title, 0, 200), 'id' => $mediaUrn]];
        }
        $res = $this->api($acc)->post('https://api.linkedin.com/rest/posts', $body);
        $this->check($res);
        $urn = (string) ($res->header('x-restli-id') ?: $res->json('id'));
        if ($urn === '') {
            throw new RuntimeException('LinkedIn accepted the post but returned no id.');
        }

        return [$urn, 'https://www.linkedin.com/feed/update/'.$urn.'/'];
    }

    /**
     * LinkedIn's "little text" format: these characters must be escaped or the text is cut.
     * Hashtags become real hashtags.
     */
    public static function littleText(string $text): string
    {
        $out = preg_replace_callback('/[\\\\|{}@\[\]()<>#*_~]/u', fn ($m) => '\\'.$m[0], $text);

        return preg_replace('/\\\\#([\p{L}\p{N}]+)/u', '{hashtag|\\\\#|$1}', $out);
    }

    private function uploadSlot(PlatformAccount $acc): array
    {
        return $this->check($this->api($acc)->post('https://api.linkedin.com/rest/images?action=initializeUpload', [
            'initializeUploadRequest' => ['owner' => $this->author($acc)],
        ]));
    }

    private function api(PlatformAccount $acc): PendingRequest
    {
        return Http::timeout(60)->withToken($acc->token)->acceptJson()->withHeaders([
            'LinkedIn-Version' => config('hub.linkedin.version'),
            'X-Restli-Protocol-Version' => '2.0.0',
        ]);
    }

    private function check(Response $res): array
    {
        if ($res->successful()) {
            return $res->json() ?? [];
        }
        $msg = $res->json('message') ?? $res->json('error_description') ?? ('HTTP '.$res->status());
        if ($res->status() === 401) {
            $msg = 'LinkedIn access ended ('.$msg.'). Connect LinkedIn again.';
        }

        throw new RuntimeException('LinkedIn: '.$msg);
    }
}

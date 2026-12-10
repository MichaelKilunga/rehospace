<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The few S3 calls the hub needs on Cloudflare R2, signed with AWS Signature V4
 * (R2 uses region "auto"): presigned download links and a streamed upload.
 */
class R2
{
    private function cfg(string $k): string
    {
        return (string) config("hub.r2.$k");
    }

    public function configured(): bool
    {
        return $this->cfg('account_id') !== '' && $this->cfg('key') !== '' && $this->cfg('secret') !== '';
    }

    private function host(): string
    {
        $endpoint = $this->cfg('endpoint') ?: 'https://'.$this->cfg('account_id').'.r2.cloudflarestorage.com';

        return parse_url($endpoint, PHP_URL_HOST);
    }

    private function path(string $key): string
    {
        return '/'.rawurlencode($this->cfg('bucket')).'/'.implode('/', array_map('rawurlencode', explode('/', $key)));
    }

    /** A link that lets anyone download $key for $minutes, with the given file name. */
    public function presignedGet(string $key, int $minutes, ?string $downloadName = null, ?int $now = null): string
    {
        $now ??= time();
        $date = gmdate('Ymd', $now);
        $stamp = gmdate('Ymd\THis\Z', $now);
        $scope = "$date/auto/s3/aws4_request";

        $query = [
            'X-Amz-Algorithm' => 'AWS4-HMAC-SHA256',
            'X-Amz-Credential' => $this->cfg('key').'/'.$scope,
            'X-Amz-Date' => $stamp,
            'X-Amz-Expires' => (string) max(60, min(604800, $minutes * 60)),
            'X-Amz-SignedHeaders' => 'host',
        ];
        if ($downloadName) {
            $query['response-content-disposition'] = 'attachment; filename="'.str_replace('"', '', $downloadName).'"';
        }
        ksort($query);
        $qs = implode('&', array_map(fn ($k, $v) => rawurlencode($k).'='.rawurlencode($v), array_keys($query), $query));

        $path = $this->path($key);
        $canonical = "GET\n$path\n$qs\nhost:".$this->host()."\n\nhost\nUNSIGNED-PAYLOAD";
        $sig = $this->sign($date, "AWS4-HMAC-SHA256\n$stamp\n$scope\n".hash('sha256', $canonical));

        return 'https://'.$this->host().$path.'?'.$qs.'&X-Amz-Signature='.$sig;
    }

    /** Upload a local file to $key (single PUT; R2 accepts up to 5 GB). */
    public function putFile(string $key, string $file, string $contentType = 'application/octet-stream'): void
    {
        if (! is_file($file)) {
            throw new RuntimeException("No such file: $file");
        }
        $now = time();
        $date = gmdate('Ymd', $now);
        $stamp = gmdate('Ymd\THis\Z', $now);
        $scope = "$date/auto/s3/aws4_request";
        $hash = hash_file('sha256', $file);
        $path = $this->path($key);
        $host = $this->host();

        $headers = ['content-type' => $contentType, 'host' => $host, 'x-amz-content-sha256' => $hash, 'x-amz-date' => $stamp];
        $signed = implode(';', array_keys($headers));
        $canonical = "PUT\n$path\n\n".implode('', array_map(fn ($k, $v) => "$k:$v\n", array_keys($headers), $headers))."\n$signed\n$hash";
        $sig = $this->sign($date, "AWS4-HMAC-SHA256\n$stamp\n$scope\n".hash('sha256', $canonical));

        $stream = fopen($file, 'rb');
        try {
            $res = Http::timeout(3600)->withHeaders([
                'Content-Type' => $contentType,
                'x-amz-content-sha256' => $hash,
                'x-amz-date' => $stamp,
                'Authorization' => 'AWS4-HMAC-SHA256 Credential='.$this->cfg('key')."/$scope, SignedHeaders=$signed, Signature=$sig",
            ])->withBody($stream, $contentType)->put("https://$host$path");
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        if (! $res->successful()) {
            throw new RuntimeException('R2 upload failed: HTTP '.$res->status().' '.substr($res->body(), 0, 300));
        }
    }

    private function sign(string $date, string $toSign): string
    {
        $k = hash_hmac('sha256', $date, 'AWS4'.$this->cfg('secret'), true);
        $k = hash_hmac('sha256', 'auto', $k, true);
        $k = hash_hmac('sha256', 's3', $k, true);
        $k = hash_hmac('sha256', 'aws4_request', $k, true);

        return hash_hmac('sha256', $toSign, $k);
    }
}

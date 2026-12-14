<?php

namespace App\Services;

use App\Models\Setting;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;
use Throwable;
use RuntimeException;

/**
 * RehoSpace's own Snippe account: mobile money USSD push and status checks (same API as RehoPOS).
 * A payment counts only after we ask Snippe ourselves (status()), never on what a browser or webhook says.
 */
class Snippe
{
    /** Setting key of the API key saved in the admin (encrypted). It wins over SNIPPE_API_KEY in .env. */
    public const KEY_SETTING = 'snippe.api_key';

    public function configured(): bool
    {
        return $this->key() !== '';
    }

    /** 'admin' when saved on the Payments page, 'env' when only in the server settings, '' when missing. */
    public function source(): string
    {
        return $this->savedKey() !== '' ? 'admin' : ((string) config('services.snippe.api_key') !== '' ? 'env' : '');
    }

    public function key(): string
    {
        return $this->savedKey() ?: (string) config('services.snippe.api_key');
    }

    /** Asks Snippe about a payment that does not exist: refused = bad key; "not found" = the key works. */
    public function test(?string $key = null): string
    {
        try {
            $res = Http::withToken($key ?? $this->key())->timeout(15)->acceptJson()->get($this->base().'/v1/payments/hub-key-check');
        } catch (Throwable) {
            return 'unreachable';
        }

        return in_array($res->status(), [401, 403], true) ? 'refused' : ($res->status() < 500 ? 'ok' : 'unreachable');
    }

    private function savedKey(): string
    {
        $enc = (string) Setting::get(self::KEY_SETTING, '');
        if ($enc === '') {
            return '';
        }
        try {
            return Crypt::decryptString($enc);
        } catch (Throwable) {
            return '';
        }
    }

    /** @return array Snippe's payment data (has "reference") */
    public function push(int $amount, string $phone, array $customer, array $metadata, string $webhookUrl): array
    {
        $res = Http::withToken($this->key())->timeout(30)->acceptJson()
            ->withHeaders(['Idempotency-Key' => substr('hub_'.dechex(time()).'_'.bin2hex(random_bytes(4)), 0, 30)])
            ->post($this->base().'/v1/payments', [
                'payment_type' => 'mobile',
                'details' => ['amount' => $amount, 'currency' => 'TZS'],
                'phone_number' => $phone,
                'customer' => $customer,
                'metadata' => $metadata,
                'webhook_url' => $webhookUrl,
            ]);
        $json = $res->json();
        if ($res->failed() || ! is_array($json) || ($json['status'] ?? '') === 'error') {
            throw new RuntimeException('Snippe: '.($json['message'] ?? 'payment could not start'));
        }

        return is_array($json['data'] ?? null) ? $json['data'] : $json;
    }

    public function status(string $reference): array
    {
        $res = Http::withToken($this->key())->timeout(15)->acceptJson()
            ->get($this->base().'/v1/payments/'.rawurlencode($reference));
        $json = $res->json();
        if ($res->failed() || ! is_array($json) || ($json['status'] ?? '') === 'error') {
            throw new RuntimeException('Snippe status check failed');
        }

        return is_array($json['data'] ?? null) ? $json['data'] : $json;
    }

    /** Snippe sends {"value": 1000, "currency": "TZS"}; a plain number is read too. */
    public static function amountOf(?array $data): ?float
    {
        $amount = $data['amount'] ?? $data['amount_paid'] ?? null;
        if (is_array($amount)) {
            $amount = $amount['value'] ?? $amount['amount'] ?? null;
        }

        return is_numeric($amount) ? (float) $amount : null;
    }

    /** completed | failed | expired | pending */
    public static function outcomeOf(?array $data): string
    {
        $s = strtolower((string) ($data['status'] ?? 'pending'));

        return match (true) {
            in_array($s, ['completed', 'paid', 'success', 'successful'], true) => 'completed',
            in_array($s, ['failed', 'cancelled', 'canceled', 'voided', 'rejected', 'declined'], true) => 'failed',
            $s === 'expired' => 'expired',
            default => 'pending',
        };
    }

    private function base(): string
    {
        return rtrim((string) config('services.snippe.base_url'), '/');
    }
}

<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * RehoSpace's own Snippe account: mobile money USSD push and status checks (same API as RehoPOS).
 * A payment counts only after we ask Snippe ourselves (status()), never on what a browser or webhook says.
 */
class Snippe
{
    public function configured(): bool
    {
        return (string) config('services.snippe.api_key') !== '';
    }

    /** @return array Snippe's payment data (has "reference") */
    public function push(int $amount, string $phone, array $customer, array $metadata, string $webhookUrl): array
    {
        $res = Http::withToken((string) config('services.snippe.api_key'))->timeout(30)->acceptJson()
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
        $res = Http::withToken((string) config('services.snippe.api_key'))->timeout(15)->acceptJson()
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

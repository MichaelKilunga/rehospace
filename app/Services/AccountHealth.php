<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\PlatformAccount;
use Illuminate\Http\Client\ConnectionException;
use Throwable;

/**
 * Asks each network whether our connection really works, so one refused post is never taken
 * for a lost connection. The answer is kept on the account and shown on Home.
 */
class AccountHealth
{
    public function __construct(private Meta $meta, private LinkedIn $linkedin, private Pinterest $pinterest, private TikTok $tiktok, private Sms $sms, private GoogleBusiness $google) {}

    /** @return array{ok: ?bool, error: ?string} ok is null when the network could not be reached. */
    public function check(PlatformAccount $acc): array
    {
        try {
            match ($acc->platform) {
                'facebook', 'instagram' => $this->meta->verifyPage($acc),
                'linkedin' => $this->linkedin->verify($acc),
                'pinterest' => $this->pinterest->token($acc),
                'tiktok' => $this->tiktok->token($acc),
                'google' => $this->google->locations($acc),
                default => null,
            };
            $r = ['ok' => true, 'error' => null];
        } catch (ConnectionException $e) {
            $r = ['ok' => null, 'error' => 'Could not reach the network just now.'];
        } catch (Throwable $e) {
            $r = ['ok' => false, 'error' => mb_substr((string) preg_replace('/\s+/', ' ', $e->getMessage()), 0, 200)];
        }
        $acc->refresh();   // a token may have been renewed during the check
        $acc->forceFill(['extra' => array_merge($acc->extra ?? [], ['health' => $r + ['at' => now()->toIso8601String()]])])->save();

        return $r;
    }

    /** Hourly, Facebook and Instagram: the owner hears about it once a day, and only after two failed checks in a row. */
    public function watch(): void
    {
        foreach (PlatformAccount::whereIn('platform', ['facebook', 'instagram'])->get() as $acc) {
            $failedBefore = ($acc->extra['health']['ok'] ?? null) === false;
            $now = $this->check($acc);
            if ($failedBefore && $now['ok'] === false) {
                AuditLog::record('platform.check_failed', $acc->platform, ['error' => $now['error']]);
                $this->sms->owner('RehoSpace: the '.ucfirst($acc->platform).' connection is not working. Open /admin and press Reconnect.', 'health-'.$acc->platform.'-'.now()->format('Ymd'));
            }
        }
    }
}

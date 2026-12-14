<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;

/**
 * Where one person's authenticator secret, recovery-code hashes and last used step live:
 * the owner's in settings, a staff member's on their user row.
 */
class TotpStore
{
    private function __construct(private ?User $user) {}

    public static function owner(): self
    {
        return new self(null);
    }

    public static function for(User $user): self
    {
        return new self($user);
    }

    public function secret(): string
    {
        return $this->user ? (string) $this->user->totp_secret : (string) Setting::get(Totp::SECRET);
    }

    public function recovery(): array
    {
        $raw = $this->user ? (string) $this->user->totp_recovery : (string) Setting::get(Totp::RECOVERY, '[]');

        return json_decode($raw ?: '[]', true) ?: [];
    }

    public function lastStep(): int
    {
        return $this->user ? (int) $this->user->totp_last_step : (int) Setting::get(Totp::LAST_STEP, 0);
    }

    public function save(?string $secret = null, ?array $recovery = null, ?int $lastStep = null): void
    {
        if ($this->user) {
            $u = $this->user;
            if ($secret !== null) {
                $u->totp_secret = $secret === '' ? null : $secret;
            }
            if ($recovery !== null) {
                $u->totp_recovery = json_encode(array_values($recovery));
            }
            if ($lastStep !== null) {
                $u->totp_last_step = $lastStep;
            }
            $u->save();

            return;
        }
        if ($secret !== null) {
            Setting::put(Totp::SECRET, $secret);
        }
        if ($recovery !== null) {
            Setting::put(Totp::RECOVERY, json_encode(array_values($recovery)));
        }
        if ($lastStep !== null) {
            Setting::put(Totp::LAST_STEP, $lastStep);
        }
    }
}

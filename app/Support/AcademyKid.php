<?php

namespace App\Support;

use App\Models\AcademyLearner;
use Illuminate\Http\Request;

/**
 * A child signed in to Reho Academy with the username and PIN their parent set (children need no phone).
 * The parent's "Change PIN" signs the child out everywhere. The owner can view as a child (no marking lessons done).
 */
class AcademyKid
{
    public const DAYS = 14;

    public static function current(?Request $request = null): ?AcademyLearner
    {
        $request ??= request();
        $s = $request->hasSession() ? $request->session()->get('academy_kid') : null;
        if (! is_array($s)) {
            return null;
        }
        $l = AcademyLearner::with('track')->find((int) ($s['id'] ?? 0));
        if (! $l || ! $l->active || ! $l->is_child || (int) ($s['since'] ?? 0) < now()->subDays(self::DAYS)->timestamp
            || (int) ($s['epoch'] ?? -1) !== (int) $l->session_epoch) {
            $request->session()->forget('academy_kid');

            return null;
        }

        return $l;
    }

    public static function viewedByOwner(?Request $request = null): bool
    {
        $request ??= request();

        return $request->hasSession() && (bool) ($request->session()->get('academy_kid')['by_owner'] ?? false);
    }

    public static function signIn(Request $request, AcademyLearner $l, bool $byOwner = false): void
    {
        if (! $byOwner) {
            $request->session()->regenerate();
        }
        $request->session()->put('academy_kid', ['id' => $l->id, 'since' => now()->timestamp, 'epoch' => (int) $l->session_epoch, 'by_owner' => $byOwner]);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget('academy_kid');
    }
}

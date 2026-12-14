<?php

namespace App\Support;

use App\Models\Subscriber;
use Illuminate\Http\Request;

/**
 * The signed-in member on the public site (phone = account, signed in by SMS code at /familia).
 * The owner can "view as" a member from the admin: same pages, with a banner, and no paying on their behalf.
 */
class Member
{
    public const DAYS = 30;

    public static function current(?Request $request = null): ?Subscriber
    {
        $request ??= request();
        if (! $request->hasSession() || ! $request->session()->has('member_id')) {
            return null;
        }
        if ((int) $request->session()->get('member_since', 0) < now()->subDays(self::DAYS)->timestamp) {
            self::forget($request);

            return null;
        }

        return Subscriber::find((int) $request->session()->get('member_id'));
    }

    /** The owner is looking at the member area as this member. */
    public static function viewedByOwner(?Request $request = null): bool
    {
        $request ??= request();

        return $request->hasSession() && $request->session()->get('member_view_by_owner') === true;
    }

    public static function signIn(Request $request, Subscriber $member, bool $byOwner = false): void
    {
        if (! $byOwner) {
            $request->session()->regenerate();
        }
        $request->session()->put(['member_id' => $member->id, 'member_since' => now()->timestamp, 'member_view_by_owner' => $byOwner]);
    }

    public static function forget(Request $request): void
    {
        $request->session()->forget(['member_id', 'member_since', 'member_view_by_owner']);
    }
}

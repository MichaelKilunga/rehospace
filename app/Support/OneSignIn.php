<?php

namespace App\Support;

use App\Models\Customer;
use App\Models\Setting;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * One sign-in for the RehoSpace account (/account) and Familia (/familia): the phone number is the same
 * person, so signing in to one signs in to the other, and signing out of one signs out of both.
 * Signing in never puts anyone on the SMS list (sms_ok stays off) and never sets a password.
 */
class OneSignIn
{
    /** After an account sign-in: also the Familia member with this phone (made if needed). */
    public static function alsoFamilia(Request $request, Customer $customer): void
    {
        if (! SitePage::signinOn() || Member::current($request)) {
            return;
        }
        $member = Subscriber::firstOrCreate(['phone' => $customer->phone], [
            'name' => $customer->name, 'lang' => $customer->lang ?: 'sw', 'topics' => [], 'sms_ok' => false, 'source' => 'store',
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);
        $member->confirmed_at ??= now();
        $member->last_login_at = now();
        $member->save();
        $request->session()->put(['member_id' => $member->id, 'member_since' => now()->timestamp, 'member_view_by_owner' => false]);
    }

    /** After a Familia sign-in: also the RehoSpace account with this phone (made if needed), unless on hold. */
    public static function alsoAccount(Request $request, Subscriber $member, string $lang): void
    {
        if (! Setting::enabled('accounts') || Auth::guard('customer')->check()) {
            return;
        }
        $customer = Customer::firstOrCreate(['phone' => $member->phone], ['name' => $member->name ?: null, 'lang' => $lang, 'source' => 'signup']);
        if ($customer->blocked) {
            return;
        }
        $customer->forceFill(['last_login_at' => now()])->save();
        Auth::guard('customer')->login($customer, true);
    }

    public static function signOutBoth(Request $request): void
    {
        Auth::guard('customer')->logout();
        Member::forget($request);
    }
}

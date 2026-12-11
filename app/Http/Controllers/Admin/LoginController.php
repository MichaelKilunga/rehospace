<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Owner sign-in, two ways side by side:
 *  - email + password (the default; costs no SMS). The password is set at /admin/password after one SMS
 *    sign-in, or on the server with `php artisan hub:owner-password`.
 *  - a 6-digit code by SMS to the owner's phone (HUB_OWNER_PHONE). Only a keyed hash of the code is kept.
 */
class LoginController extends Controller
{
    private const KEY = 'admin.login';

    public const PASSWORD = 'owner.password_hash';

    public function show(Request $request)
    {
        if ($request->session()->get('owner') === true) {
            return redirect('/admin');
        }
        $phone = (string) config('hub.owner_phone');
        $sent = Cache::has(self::KEY);

        return view('admin.login', [
            'via' => $request->query('via') === 'sms' ? 'sms' : 'email',
            'hasPassword' => (string) Setting::get(self::PASSWORD) !== '',
            'sent' => $sent,
            'phone' => $phone !== '' ? substr(Phone::pretty($phone), 0, 8).' *** '.substr($phone, -3) : null,
        ]);
    }

    public function send(Sms $sms)
    {
        if ((string) config('hub.owner_phone') === '') {
            return redirect('/admin/login?via=sms')->with('error', 'HUB_OWNER_PHONE is not set on the server.');
        }

        $code = (string) random_int(100000, 999999);
        Cache::put(self::KEY, ['hash' => $this->hash($code), 'tries' => 0], now()->addMinutes(config('hub.admin.code_minutes')));

        $ok = $sms->owner("RehoSpace Admin code: $code. Inaisha baada ya dakika ".config('hub.admin.code_minutes').'. Usimpe mtu yeyote.', 'admin-login');
        AuditLog::record('admin.code_sent', null, ['sms' => $ok]);

        return redirect('/admin/login?via=sms')->with($ok ? 'status' : 'error', $ok ? 'Code imetumwa kwa SMS.' : 'SMS haikutumwa. Jaribu tena.');
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:12']);
        $entry = Cache::get(self::KEY);

        if (! $entry) {
            return redirect('/admin/login?via=sms')->with('error', 'Code imeisha muda. Omba nyingine.');
        }

        $code = preg_replace('/\D+/', '', $data['code']);
        if (! hash_equals($entry['hash'], $this->hash($code))) {
            $entry['tries']++;
            if ($entry['tries'] >= config('hub.admin.max_tries')) {
                Cache::forget(self::KEY);
                AuditLog::record('admin.code_locked');

                return redirect('/admin/login?via=sms')->with('error', 'Umekosea mara nyingi. Omba code mpya.');
            }
            Cache::put(self::KEY, $entry, now()->addMinutes(config('hub.admin.code_minutes')));
            AuditLog::record('admin.code_wrong', null, ['tries' => $entry['tries']]);

            return redirect('/admin/login?via=sms')->with('error', 'Code si sahihi.');
        }

        Cache::forget(self::KEY);

        return $this->signIn($request, 'sms');
    }

    public function password(Request $request)
    {
        $data = $request->validate(['email' => 'required|string|max:190', 'password' => 'required|string|max:200']);
        $limit = 'admin-password:'.$request->ip();

        if (RateLimiter::tooManyAttempts($limit, config('hub.admin.max_tries'))) {
            $min = (int) ceil(RateLimiter::availableIn($limit) / 60);

            return redirect('/admin/login')->with('error', "Umekosea mara nyingi. Subiri dakika $min, au ingia kwa SMS.");
        }

        $hash = (string) Setting::get(self::PASSWORD);
        $emailOk = hash_equals(mb_strtolower(trim((string) config('hub.owner_email'))), mb_strtolower(trim($data['email'])));
        // Always run a hash check so a wrong email takes as long as a wrong password.
        $passOk = Hash::check($data['password'], $hash !== '' ? $hash : Hash::make(bin2hex(random_bytes(16))));

        if ($hash === '' || ! $emailOk || ! $passOk) {
            RateLimiter::hit($limit, 15 * 60);
            AuditLog::record('admin.password_wrong');

            return redirect('/admin/login')->withInput($request->only('email'))->with('error', 'Barua pepe au nenosiri si sahihi.');
        }

        RateLimiter::clear($limit);

        return $this->signIn($request, 'password');
    }

    /** The owner sets or changes the password while signed in. */
    public function editPassword()
    {
        return view('admin.password', [
            'hasPassword' => (string) Setting::get(self::PASSWORD) !== '',
            'email' => config('hub.owner_email'),
        ]);
    }

    public function updatePassword(Request $request)
    {
        $hash = (string) Setting::get(self::PASSWORD);
        $rules = ['password' => 'required|string|min:10|max:200|confirmed'];
        if ($hash !== '') {
            $rules['current'] = 'required|string|max:200';
        }
        $data = $request->validate($rules, [
            'password.min' => 'Nenosiri liwe na herufi 10 au zaidi.',
            'password.confirmed' => 'Nenosiri ulizoandika mara mbili hazifanani.',
        ]);

        if ($hash !== '' && ! Hash::check($data['current'], $hash)) {
            return back()->withErrors(['current' => 'Nenosiri la sasa si sahihi.']);
        }

        Setting::put(self::PASSWORD, Hash::make($data['password']));
        AuditLog::record('admin.password_set');

        return redirect('/admin')->with('status', 'Nenosiri limehifadhiwa. Sasa unaingia kwa barua pepe, bila SMS.');
    }

    public function logout(Request $request)
    {
        AuditLog::record('admin.signed_out');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    private function signIn(Request $request, string $via)
    {
        $request->session()->regenerate();
        $request->session()->put('owner', true);
        AuditLog::record('admin.signed_in', null, ['via' => $via]);

        return redirect()->intended('/admin');
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\Phone;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Owner sign-in, two ways side by side:
 *  - email + password (the default; costs no SMS). The password is set at /admin/password after one SMS
 *    sign-in, or on the server with `php artisan hub:owner-password`.
 *  - a 6-digit code by SMS to the owner's phone (HUB_OWNER_PHONE). Only a keyed hash of the code is kept.
 * With the authenticator app turned on (/admin/security) every sign-in needs two things:
 * password + app code (or a recovery code), or SMS code + password.
 * Limits: per IP (wrong passwords), and from all IPs together (password failures lock for 1 h; SMS codes per hour).
 */
class LoginController extends Controller
{
    private const KEY = 'admin.login';

    public const PASSWORD = 'owner.password_hash';

    public const EPOCH = 'owner.session_epoch';

    private const GLOBAL_FAILS = 'admin-password-all';

    private const PENDING_SECONDS = 300;

    public function show(Request $request)
    {
        if ($request->session()->get('owner') === true) {
            return redirect('/admin');
        }
        $phone = (string) config('hub.owner_phone');

        return view('admin.login', [
            'via' => $request->query('via') === 'sms' ? 'sms' : 'email',
            'hasPassword' => (string) Setting::get(self::PASSWORD) !== '',
            'sent' => Cache::has(self::KEY),
            'phone' => $phone !== '' ? substr(Phone::pretty($phone), 0, 8).' *** '.substr($phone, -3) : null,
        ]);
    }

    public function send(Sms $sms)
    {
        if ((string) config('hub.owner_phone') === '') {
            return redirect('/admin/login?via=sms')->with('error', 'HUB_OWNER_PHONE is not set on the server.');
        }
        // A cap for everyone together, so nobody can spend the SMS credit by asking for codes.
        if (RateLimiter::tooManyAttempts('admin-sms-all', (int) config('hub.admin.sms_codes_per_hour'))) {
            AuditLog::record('admin.code_capped');

            return redirect('/admin/login?via=sms')->with('error', 'Too many codes were asked for this hour. Try again later, or sign in with email.');
        }
        RateLimiter::hit('admin-sms-all', 3600);

        $code = (string) random_int(100000, 999999);
        Cache::put(self::KEY, ['hash' => $this->hash($code), 'tries' => 0], now()->addMinutes(config('hub.admin.code_minutes')));

        $ok = $sms->owner("RehoSpace Admin code: $code. Valid for ".config('hub.admin.code_minutes').' minutes. Do not share it.', 'admin-login');
        AuditLog::record('admin.code_sent', null, ['sms' => $ok]);

        return redirect('/admin/login?via=sms')->with($ok ? 'status' : 'error', $ok ? 'Code sent by SMS.' : 'The SMS was not sent. Try again.');
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:12']);
        $entry = Cache::get(self::KEY);

        if (! $entry) {
            return redirect('/admin/login?via=sms')->with('error', 'The code has expired. Ask for a new one.');
        }

        $code = preg_replace('/\D+/', '', $data['code']);
        if (! hash_equals($entry['hash'], $this->hash($code))) {
            $entry['tries']++;
            if ($entry['tries'] >= config('hub.admin.max_tries')) {
                Cache::forget(self::KEY);
                AuditLog::record('admin.code_locked');

                return redirect('/admin/login?via=sms')->with('error', 'Too many wrong tries. Ask for a new code.');
            }
            Cache::put(self::KEY, $entry, now()->addMinutes(config('hub.admin.code_minutes')));
            AuditLog::record('admin.code_wrong', null, ['tries' => $entry['tries']]);

            return redirect('/admin/login?via=sms')->with('error', 'Wrong code.');
        }

        Cache::forget(self::KEY);

        // Second step: with the authenticator on, the SMS code alone is not enough; the password is asked too.
        if (Totp::enabled() && (string) Setting::get(self::PASSWORD) !== '') {
            return $this->pending($request, 'sms');
        }

        return $this->signIn($request, 'sms');
    }

    public function password(Request $request, Sms $sms)
    {
        $data = $request->validate(['email' => 'required|string|max:190', 'password' => 'required|string|max:200']);
        $limit = 'admin-password:'.$request->ip();

        if (RateLimiter::tooManyAttempts(self::GLOBAL_FAILS, (int) config('hub.admin.global_password_failures'))) {
            $min = (int) ceil(RateLimiter::availableIn(self::GLOBAL_FAILS) / 60);

            return redirect('/admin/login')->with('error', "Password sign-in is locked for $min min after many wrong tries. Sign in by SMS.");
        }
        if (RateLimiter::tooManyAttempts($limit, config('hub.admin.max_tries'))) {
            $min = (int) ceil(RateLimiter::availableIn($limit) / 60);

            return redirect('/admin/login')->with('error', "Too many wrong tries. Wait $min min, or sign in by SMS.");
        }

        if (! $this->passwordOk($data['password'], $data['email'])) {
            RateLimiter::hit($limit, 15 * 60);
            RateLimiter::hit(self::GLOBAL_FAILS, 3600);
            AuditLog::record('admin.password_wrong');
            if (RateLimiter::tooManyAttempts(self::GLOBAL_FAILS, (int) config('hub.admin.global_password_failures'))
                && Cache::add('admin-lock-sms', 1, 3600)) {
                AuditLog::record('admin.password_locked');
                $sms->owner('RehoSpace Admin: many wrong passwords from the internet. Password sign-in is locked for 1 hour. You can still sign in by SMS.', 'admin-lock-'.now()->format('YmdH'));
            }

            return redirect('/admin/login')->withInput($request->only('email'))->with('error', 'Wrong email or password.');
        }

        RateLimiter::clear($limit);

        if (Totp::enabled()) {
            return $this->pending($request, 'password');
        }

        return $this->signIn($request, 'password');
    }

    /** Second step page: app code after a password, or password after an SMS code. */
    public function confirmForm(Request $request)
    {
        $p = $this->pendingState($request);
        if (! $p) {
            return redirect('/admin/login')->with('error', 'Please sign in again.');
        }

        return view('admin.login-confirm', ['via' => $p['via']]);
    }

    public function confirm(Request $request)
    {
        $p = $this->pendingState($request);
        if (! $p) {
            return redirect('/admin/login')->with('error', 'Please sign in again.');
        }
        $ok = false;
        $method = null;
        if ($p['via'] === 'password') {
            $data = $request->validate(['code' => 'required|string|max:20']);
            $method = Totp::check($data['code']);
            $ok = $method !== null;
        } else {
            $data = $request->validate(['password' => 'required|string|max:200']);
            $ok = $this->passwordOk($data['password']);
            if (! $ok) {
                RateLimiter::hit(self::GLOBAL_FAILS, 3600);
            }
        }

        if (! $ok) {
            $p['tries']++;
            AuditLog::record('admin.second_step_wrong', null, ['via' => $p['via'], 'tries' => $p['tries']]);
            if ($p['tries'] >= config('hub.admin.max_tries')) {
                $request->session()->forget('owner_pending');

                return redirect('/admin/login')->with('error', 'Too many wrong tries. Start again.');
            }
            $request->session()->put('owner_pending', $p);

            return back()->with('error', $p['via'] === 'password' ? 'Wrong code.' : 'Wrong password.');
        }

        $request->session()->forget('owner_pending');
        if ($method === 'recovery') {
            AuditLog::record('admin.recovery_code_used', null, ['left' => Totp::recoveryLeft()]);
        }

        return $this->signIn($request, $p['via'].'+'.($method ?? 'password'), $method === 'recovery'
            ? 'You used a recovery code. '.Totp::recoveryLeft().' left — make new ones under Security.' : null);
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
            'password.min' => 'The password needs 10 characters or more.',
            'password.confirmed' => 'The two new passwords do not match.',
        ]);

        if ($hash !== '' && ! Hash::check($data['current'], $hash)) {
            return back()->withErrors(['current' => 'The current password is wrong.']);
        }

        Setting::put(self::PASSWORD, Hash::make($data['password']));
        AuditLog::record('admin.password_set');

        return redirect('/admin')->with('status', 'Password saved.');
    }

    public function logout(Request $request)
    {
        AuditLog::record('admin.signed_out');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    private function passwordOk(string $password, ?string $email = null): bool
    {
        $hash = (string) Setting::get(self::PASSWORD);
        $emailOk = $email === null || hash_equals(mb_strtolower(trim((string) config('hub.owner_email'))), mb_strtolower(trim($email)));
        // Always run a hash check so a wrong email takes as long as a wrong password.
        $passOk = Hash::check($password, $hash !== '' ? $hash : Hash::make(bin2hex(random_bytes(16))));

        return $hash !== '' && $emailOk && $passOk;
    }

    private function pending(Request $request, string $via)
    {
        $request->session()->regenerate();
        $request->session()->put('owner_pending', ['via' => $via, 'until' => now()->timestamp + self::PENDING_SECONDS, 'tries' => 0]);
        AuditLog::record('admin.first_step_ok', null, ['via' => $via]);

        return redirect('/admin/login/confirm');
    }

    private function pendingState(Request $request): ?array
    {
        $p = $request->session()->get('owner_pending');

        return is_array($p) && ($p['until'] ?? 0) > now()->timestamp ? $p : null;
    }

    private function signIn(Request $request, string $via, ?string $note = null)
    {
        $ipHash = hash('sha256', $request->ip().config('app.key'));
        $seen = AuditLog::where('action', 'admin.signed_in')->where('ip_hash', $ipHash)->where('created_at', '>=', now()->subDays(90))->exists();
        $before = AuditLog::where('action', 'admin.signed_in')->exists();

        $request->session()->regenerate();
        $request->session()->put('owner', true);
        $request->session()->put('owner_since', now()->timestamp);
        $request->session()->put('owner_epoch', (int) Setting::get(self::EPOCH, 0));
        AuditLog::record('admin.signed_in', null, ['via' => $via, 'new_network' => ! $seen]);

        if (! $seen && $before && Setting::enabled('admin_signin_sms')) {
            app(Sms::class)->owner('RehoSpace Admin: new sign-in from a new network at '.now()->timezone('Africa/Dar_es_Salaam')->format('H:i').' ('.$via.'). Not you? Open /admin/security: sign out all devices and change the password.', 'admin-signin-'.substr($ipHash, 0, 12));
        }

        return redirect()->intended('/admin')->with('status', $note);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

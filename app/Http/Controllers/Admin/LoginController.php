<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\User;
use App\Services\Sms;
use App\Support\Phone;
use App\Support\Totp;
use App\Support\TotpStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Admin sign-in for the owner and for staff, two ways side by side:
 *  - email + password (the default; costs no SMS). The owner's email keeps the owner's flow; any other
 *    email is checked against active staff. A wrong email or password gives the same answer and takes as long.
 *  - a 6-digit code by SMS. With no number typed, the code goes to the owner (HUB_OWNER_PHONE). A typed number
 *    gets a code only if it is the owner's or an active staff member's; the answer is the same either way.
 * With the authenticator app on (owner: /admin/security; staff: /admin/me) every sign-in needs two things:
 * password + app code (or a recovery code), or SMS code + password.
 * Limits: per IP (wrong passwords), and from all IPs together (password failures lock for 1 h; SMS codes per hour).
 * Staff can sign in only while the "staff_access" switch is on.
 */
class LoginController extends Controller
{
    private const KEY = 'admin.login';

    public const PASSWORD = 'owner.password_hash';

    public const EPOCH = 'owner.session_epoch';

    private const GLOBAL_FAILS = 'admin-password-all';

    private const PENDING_SECONDS = 300;

    private const SENT_ANSWER = 'If this number is registered, a code was sent by SMS.';

    public function show(Request $request)
    {
        if ($request->session()->get('owner') === true || $request->session()->has('staff_id')) {
            return redirect('/admin');
        }

        return view('admin.login', [
            'via' => $request->query('via') === 'sms' ? 'sms' : 'email',
            'hasPassword' => (string) Setting::get(self::PASSWORD) !== '',
            'sent' => $this->smsTarget($request) !== null,
        ]);
    }

    public function send(Request $request, Sms $sms)
    {
        $data = $request->validate(['phone' => 'nullable|string|max:20']);
        $typed = trim((string) ($data['phone'] ?? ''));
        $ownerPhone = Phone::normalise((string) config('hub.owner_phone'));

        $staff = null;
        if ($typed === '') {
            if (! $ownerPhone) {
                return redirect('/admin/login?via=sms')->with('error', 'HUB_OWNER_PHONE is not set on the server.');
            }
            $for = 'owner';
        } else {
            $phone = Phone::normalise($typed);
            if (! $phone) {
                return redirect('/admin/login?via=sms')->withInput()->with('error', 'That phone number is not valid. Example: 0712 345 678.');
            }
            if ($ownerPhone && hash_equals($ownerPhone, $phone)) {
                $for = 'owner';
            } else {
                $staff = Setting::enabled('staff_access') ? User::where('phone', $phone)->where('active', true)->whereNotNull('role_id')->first() : null;
                $for = $staff ? 'staff:'.$staff->id : 'none';
            }
        }

        // A cap for everyone together, so nobody can spend the SMS credit by asking for codes.
        if (RateLimiter::tooManyAttempts('admin-sms-all', (int) config('hub.admin.sms_codes_per_hour'))) {
            AuditLog::record('admin.code_capped');

            return redirect('/admin/login?via=sms')->with('error', 'Too many codes were asked for this hour. Try again later, or sign in with email.');
        }
        RateLimiter::hit('admin-sms-all', 3600);

        $minutes = (int) config('hub.admin.code_minutes');
        $request->session()->put('sms_for', ['for' => $for, 'until' => now()->addMinutes($minutes)->timestamp, 'tries' => 0]);
        $text = fn (string $code) => "RehoSpace Admin code: $code. Valid for $minutes minutes. Do not share it.";

        if ($for === 'owner') {
            $code = (string) random_int(100000, 999999);
            Cache::put(self::KEY, ['hash' => $this->hash($code), 'tries' => 0], now()->addMinutes($minutes));
            $ok = $sms->owner($text($code), 'admin-login');
            AuditLog::record('admin.code_sent', null, ['sms' => $ok]);
            if ($typed === '') {
                return redirect('/admin/login?via=sms')->with($ok ? 'status' : 'error', $ok ? 'Code sent by SMS.' : 'The SMS was not sent. Try again.');
            }
        } elseif ($staff) {
            $code = (string) random_int(100000, 999999);
            Cache::put(self::KEY.'.staff.'.$staff->id, ['hash' => $this->hash($code), 'tries' => 0], now()->addMinutes($minutes));
            $ok = $sms->send($staff->phone, $text($code), 'admin-login-'.$staff->id.'-'.now()->timestamp);
            AuditLog::record('admin.code_sent', 'staff '.$staff->id, ['sms' => $ok]);
        } else {
            AuditLog::record('admin.code_unknown_phone');
        }

        return redirect('/admin/login?via=sms')->with('status', self::SENT_ANSWER);
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:12']);
        $target = $this->smsTarget($request) ?? (Cache::has(self::KEY) ? 'owner' : null);
        $code = preg_replace('/\D+/', '', $data['code']);

        if ($target === null) {
            return redirect('/admin/login?via=sms')->with('error', 'The code has expired. Ask for a new one.');
        }

        if ($target === 'none') {
            return $this->wrongCode($request, null);
        }

        $key = $target === 'owner' ? self::KEY : self::KEY.'.staff.'.substr($target, 6);
        $entry = Cache::get($key);
        if (! $entry) {
            return redirect('/admin/login?via=sms')->with('error', 'The code has expired. Ask for a new one.');
        }
        if (! hash_equals($entry['hash'], $this->hash($code))) {
            return $this->wrongCode($request, $key, $entry);
        }

        Cache::forget($key);
        $request->session()->forget('sms_for');

        if ($target === 'owner') {
            // Second step: with the authenticator on, the SMS code alone is not enough; the password is asked too.
            if (Totp::enabled() && (string) Setting::get(self::PASSWORD) !== '') {
                return $this->pending($request, 'sms');
            }

            return $this->signIn($request, 'sms');
        }

        $user = $this->staffById((int) substr($target, 6));
        if (! $user) {
            return redirect('/admin/login?via=sms')->with('error', 'The code has expired. Ask for a new one.');
        }
        if ($user->hasTotp()) {
            return $this->pending($request, 'sms', $user);
        }

        return $this->signInStaff($request, $user, 'sms');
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

        $staff = null;
        if ($this->isOwnerEmail($data['email'])) {
            $ok = $this->passwordOk($data['password'], $data['email']);
        } else {
            $staff = Setting::enabled('staff_access')
                ? User::with('role')->whereRaw('lower(email) = ?', [mb_strtolower(trim($data['email']))])->where('active', true)->whereNotNull('role_id')->first()
                : null;
            // Always run a hash check so an unknown email takes as long as a wrong password.
            $ok = Hash::check($data['password'], $staff?->password ?: Hash::make(bin2hex(random_bytes(16)))) && $staff !== null;
        }

        if (! $ok) {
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

        if ($staff) {
            return $staff->hasTotp() ? $this->pending($request, 'password', $staff) : $this->signInStaff($request, $staff, 'password');
        }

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
        $user = $p && ! empty($p['user']) ? $this->staffById((int) $p['user']) : null;
        if (! $p || (! empty($p['user']) && ! $user)) {
            $request->session()->forget('owner_pending');

            return redirect('/admin/login')->with('error', 'Please sign in again.');
        }
        $store = $user ? TotpStore::for($user) : TotpStore::owner();
        $method = null;
        if ($p['via'] === 'password') {
            $data = $request->validate(['code' => 'required|string|max:20']);
            $method = Totp::check($data['code'], $store);
            $ok = $method !== null;
        } else {
            $data = $request->validate(['password' => 'required|string|max:200']);
            $ok = $user ? Hash::check($data['password'], (string) $user->password) : $this->passwordOk($data['password']);
            if (! $ok) {
                RateLimiter::hit(self::GLOBAL_FAILS, 3600);
            }
        }

        if (! $ok) {
            $p['tries']++;
            AuditLog::record('admin.second_step_wrong', $user ? 'staff '.$user->id : null, ['via' => $p['via'], 'tries' => $p['tries']]);
            if ($p['tries'] >= config('hub.admin.max_tries')) {
                $request->session()->forget('owner_pending');

                return redirect('/admin/login')->with('error', 'Too many wrong tries. Start again.');
            }
            $request->session()->put('owner_pending', $p);

            return back()->with('error', $p['via'] === 'password' ? 'Wrong code.' : 'Wrong password.');
        }

        $request->session()->forget('owner_pending');
        $via = $p['via'].'+'.($method ?? 'password');
        $note = $method === 'recovery'
            ? 'You used a recovery code. '.Totp::recoveryLeft($store).' left — make new ones under '.($user ? 'My account' : 'Security').'.' : null;
        if ($method === 'recovery') {
            AuditLog::record('admin.recovery_code_used', $user ? 'staff '.$user->id : null, ['left' => Totp::recoveryLeft($store)]);
        }

        return $user ? $this->signInStaff($request, $user, $via, $note) : $this->signIn($request, $via, $note);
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
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    private function wrongCode(Request $request, ?string $key, ?array $entry = null)
    {
        $s = $request->session()->get('sms_for');
        $tries = $entry ? $entry['tries'] + 1 : (int) ($s['tries'] ?? 0) + 1;
        if ($tries >= config('hub.admin.max_tries')) {
            if ($key) {
                Cache::forget($key);
            }
            $request->session()->forget('sms_for');
            AuditLog::record('admin.code_locked');

            return redirect('/admin/login?via=sms')->with('error', 'Too many wrong tries. Ask for a new code.');
        }
        if ($key && $entry) {
            $entry['tries'] = $tries;
            Cache::put($key, $entry, now()->addMinutes(config('hub.admin.code_minutes')));
        }
        if (is_array($s)) {
            $s['tries'] = $tries;
            $request->session()->put('sms_for', $s);
        }
        AuditLog::record('admin.code_wrong', null, ['tries' => $tries]);

        return redirect('/admin/login?via=sms')->with('error', 'Wrong code.');
    }

    /** "owner", "staff:ID" or "none" while a code asked for from this browser is still valid. */
    private function smsTarget(Request $request): ?string
    {
        $s = $request->session()->get('sms_for');

        return is_array($s) && ($s['until'] ?? 0) > now()->timestamp ? (string) $s['for'] : null;
    }

    private function isOwnerEmail(string $email): bool
    {
        $owner = mb_strtolower(trim((string) config('hub.owner_email')));

        return $owner !== '' && hash_equals($owner, mb_strtolower(trim($email)));
    }

    private function staffById(int $id): ?User
    {
        if (! Setting::enabled('staff_access')) {
            return null;
        }

        return User::with('role')->where('id', $id)->where('active', true)->whereNotNull('role_id')->first();
    }

    private function passwordOk(string $password, ?string $email = null): bool
    {
        $hash = (string) Setting::get(self::PASSWORD);
        $emailOk = $email === null || $this->isOwnerEmail($email);
        // Always run a hash check so a wrong email takes as long as a wrong password.
        $passOk = Hash::check($password, $hash !== '' ? $hash : Hash::make(bin2hex(random_bytes(16))));

        return $hash !== '' && $emailOk && $passOk;
    }

    private function pending(Request $request, string $via, ?User $user = null)
    {
        $request->session()->regenerate();
        $request->session()->put('owner_pending', ['via' => $via, 'user' => $user?->id, 'until' => now()->timestamp + self::PENDING_SECONDS, 'tries' => 0]);
        AuditLog::record('admin.first_step_ok', $user ? 'staff '.$user->id : null, ['via' => $via]);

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
        $owner = AuditLog::where('action', 'admin.signed_in')->whereNull('user_id');
        $seen = (clone $owner)->where('ip_hash', $ipHash)->where('created_at', '>=', now()->subDays(90))->exists();
        $before = (clone $owner)->exists();

        Auth::logout();
        $request->session()->forget(['staff_id', 'staff_since', 'staff_epoch']);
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

    private function signInStaff(Request $request, User $user, string $via, ?string $note = null)
    {
        $request->session()->forget(['owner', 'owner_since']);
        $request->session()->regenerate();
        Auth::login($user);
        $request->session()->put('staff_id', $user->id);
        $request->session()->put('staff_since', now()->timestamp);
        $request->session()->put('staff_epoch', (int) $user->session_epoch);
        $request->session()->put('owner_epoch', (int) Setting::get(self::EPOCH, 0));
        $user->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('admin.signed_in', 'staff '.$user->id, ['via' => $via, 'staff' => $user->name]);

        return redirect()->intended('/admin')->with('status', $note);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

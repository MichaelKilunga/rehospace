<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Services\Sms;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Owner sign-in: a 6-digit code goes by SMS to the owner's phone (HUB_OWNER_PHONE).
 * Only a keyed hash of the code is kept, for a few minutes, with a limit on tries.
 */
class LoginController extends Controller
{
    private const KEY = 'admin.login';

    public function show(Request $request)
    {
        if ($request->session()->get('owner') === true) {
            return redirect('/admin');
        }
        $phone = (string) config('hub.owner_phone');

        return view('admin.login', [
            'sent' => Cache::has(self::KEY),
            'phone' => $phone !== '' ? substr(Phone::pretty($phone), 0, 8).' *** '.substr($phone, -3) : null,
        ]);
    }

    public function send(Sms $sms)
    {
        if ((string) config('hub.owner_phone') === '') {
            return back()->with('error', 'HUB_OWNER_PHONE is not set on the server.');
        }

        $code = (string) random_int(100000, 999999);
        Cache::put(self::KEY, ['hash' => $this->hash($code), 'tries' => 0], now()->addMinutes(config('hub.admin.code_minutes')));

        $ok = $sms->owner("RehoSpace Admin code: $code. Inaisha baada ya dakika ".config('hub.admin.code_minutes').'. Usimpe mtu yeyote.', 'admin-login');
        AuditLog::record('admin.code_sent', null, ['sms' => $ok]);

        return redirect('/admin/login')->with($ok ? 'status' : 'error', $ok ? 'Code imetumwa kwa SMS.' : 'SMS haikutumwa. Jaribu tena.');
    }

    public function verify(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:12']);
        $entry = Cache::get(self::KEY);

        if (! $entry) {
            return redirect('/admin/login')->with('error', 'Code imeisha muda. Omba nyingine.');
        }

        $code = preg_replace('/\D+/', '', $data['code']);
        if (! hash_equals($entry['hash'], $this->hash($code))) {
            $entry['tries']++;
            if ($entry['tries'] >= config('hub.admin.max_tries')) {
                Cache::forget(self::KEY);
                AuditLog::record('admin.code_locked');

                return redirect('/admin/login')->with('error', 'Umekosea mara nyingi. Omba code mpya.');
            }
            Cache::put(self::KEY, $entry, now()->addMinutes(config('hub.admin.code_minutes')));
            AuditLog::record('admin.code_wrong', null, ['tries' => $entry['tries']]);

            return redirect('/admin/login')->with('error', 'Code si sahihi.');
        }

        Cache::forget(self::KEY);
        $request->session()->regenerate();
        $request->session()->put('owner', true);
        AuditLog::record('admin.signed_in');

        return redirect()->intended('/admin');
    }

    public function logout(Request $request)
    {
        AuditLog::record('admin.signed_out');
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login');
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }
}

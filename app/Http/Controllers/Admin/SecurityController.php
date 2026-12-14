<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Support\Totp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** Owner security: authenticator app, recovery codes, sign out everywhere, recent sign-ins. */
class SecurityController extends Controller
{
    public function index(Request $request)
    {
        $setup = $request->session()->get('totp_setup');

        return view('admin.security', [
            'enabled' => Totp::enabled(),
            'hasPassword' => (string) Setting::get(LoginController::PASSWORD) !== '',
            'recoveryLeft' => Totp::recoveryLeft(),
            'setup' => $setup,
            'uri' => $setup ? Totp::uri($setup, (string) config('hub.owner_email')) : null,
            'codes' => $request->session()->get('recovery_codes'),
            'alertSms' => Setting::enabled('admin_signin_sms'),
            'events' => AuditLog::whereIn('action', ['admin.signed_in', 'admin.password_wrong', 'admin.second_step_wrong', 'admin.password_locked',
                'admin.code_locked', 'admin.code_capped', 'admin.recovery_code_used', 'admin.signed_out_everywhere', 'admin.totp_on', 'admin.totp_off'])
                ->with('user')->latest('id')->limit(30)->get(),
        ]);
    }

    public function start(Request $request)
    {
        if (Totp::enabled()) {
            return redirect('/admin/security');
        }
        $request->session()->put('totp_setup', Totp::newSecret());

        return redirect('/admin/security#setup');
    }

    public function enable(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:20', 'password' => 'required|string|max:200']);
        $setup = $request->session()->get('totp_setup');
        if (! $setup || Totp::enabled()) {
            return redirect('/admin/security');
        }
        if (! $this->passwordOk($data['password'])) {
            return back()->with('error', 'Wrong password.');
        }
        $step = Totp::match($setup, $data['code']);
        if ($step === null) {
            return back()->with('error', 'Wrong code. Check the phone clock and type the newest code.');
        }

        $codes = Totp::enable($setup, $step);
        $request->session()->forget('totp_setup');
        AuditLog::record('admin.totp_on');

        return redirect('/admin/security')->with('recovery_codes', $codes)->with('status', 'Authenticator app is ON. Save the recovery codes below.');
    }

    public function disable(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:20', 'password' => 'required|string|max:200']);
        if (! $this->passwordOk($data['password']) || Totp::check($data['code']) === null) {
            AuditLog::record('admin.totp_off_wrong');

            return back()->with('error', 'Wrong password or code.');
        }
        Totp::disable();
        AuditLog::record('admin.totp_off');

        return redirect('/admin/security')->with('status', 'Authenticator app is OFF.');
    }

    public function newCodes(Request $request)
    {
        $data = $request->validate(['code' => 'required|string|max:20']);
        if (! Totp::enabled() || Totp::check($data['code']) === null) {
            return back()->with('error', 'Wrong code.');
        }
        $codes = Totp::newRecoveryCodes();
        AuditLog::record('admin.recovery_codes_new');

        return redirect('/admin/security')->with('recovery_codes', $codes)->with('status', 'New recovery codes made. The old ones no longer work.');
    }

    /** Ends every sign-in on every device, except this one. */
    public function signOutEverywhere(Request $request)
    {
        $epoch = (int) Setting::get(LoginController::EPOCH, 0) + 1;
        Setting::put(LoginController::EPOCH, $epoch);
        $request->session()->regenerate();
        $request->session()->put('owner_epoch', $epoch);
        AuditLog::record('admin.signed_out_everywhere');

        return redirect('/admin/security')->with('status', 'All other devices are signed out.');
    }

    private function passwordOk(string $password): bool
    {
        $hash = (string) Setting::get(LoginController::PASSWORD);

        return $hash !== '' && Hash::check($password, $hash);
    }
}

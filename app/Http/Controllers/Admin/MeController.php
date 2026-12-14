<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Access;
use App\Support\Totp;
use App\Support\TotpStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** A staff member's own account: password, authenticator app, hand-posting SMS. The owner uses Security. */
class MeController extends Controller
{
    public function index(Request $request)
    {
        $user = Access::staff();
        if (! $user) {
            return redirect('/admin/security');
        }
        $setup = $request->session()->get('totp_setup');

        return view('admin.me', [
            'u' => $user,
            'setup' => $setup,
            'uri' => $setup ? Totp::uri($setup, $user->email) : null,
            'codes' => $request->session()->get('recovery_codes'),
            'recoveryLeft' => Totp::recoveryLeft(TotpStore::for($user)),
        ]);
    }

    public function password(Request $request)
    {
        $user = $this->user();
        $data = $request->validate(['current' => 'required|string|max:200', 'password' => 'required|string|min:10|max:200|confirmed'], [
            'password.min' => 'The password needs 10 characters or more.',
            'password.confirmed' => 'The two new passwords do not match.',
        ]);
        if (! Hash::check($data['current'], (string) $user->password)) {
            return back()->withErrors(['current' => 'The current password is wrong.']);
        }
        $user->forceFill(['password' => Hash::make($data['password'])])->save();
        AuditLog::record('staff.password_changed', $user->name);

        return redirect('/admin/me')->with('status', 'Password saved.');
    }

    public function handPosting(Request $request)
    {
        $user = $this->user();
        $user->forceFill(['sms_hand_posting' => $request->boolean('on')])->save();
        AuditLog::record('staff.hand_posting_sms', $user->name, ['on' => $user->sms_hand_posting]);

        return redirect('/admin/me')->with('status', $user->sms_hand_posting ? 'You will get an SMS when a post needs hand-posting.' : 'Hand-posting SMS is off.');
    }

    public function totpStart(Request $request)
    {
        if ($this->user()->hasTotp()) {
            return redirect('/admin/me');
        }
        $request->session()->put('totp_setup', Totp::newSecret());

        return redirect('/admin/me#setup');
    }

    public function totpOn(Request $request)
    {
        $user = $this->user();
        $data = $request->validate(['code' => 'required|string|max:20', 'password' => 'required|string|max:200']);
        $setup = $request->session()->get('totp_setup');
        if (! $setup || $user->hasTotp()) {
            return redirect('/admin/me');
        }
        if (! Hash::check($data['password'], (string) $user->password)) {
            return back()->with('error', 'Wrong password.');
        }
        $step = Totp::match($setup, $data['code']);
        if ($step === null) {
            return back()->with('error', 'Wrong code. Check the phone clock and type the newest code.');
        }
        $codes = Totp::enable($setup, $step, TotpStore::for($user));
        $request->session()->forget('totp_setup');
        AuditLog::record('staff.totp_on', $user->name);

        return redirect('/admin/me')->with('recovery_codes', $codes)->with('status', 'Authenticator app is ON. Save the recovery codes below.');
    }

    public function totpOff(Request $request)
    {
        $user = $this->user();
        if ($user->role?->require_totp) {
            return back()->with('error', 'Your role needs the authenticator app, so it cannot be turned off.');
        }
        $data = $request->validate(['code' => 'required|string|max:20', 'password' => 'required|string|max:200']);
        if (! Hash::check($data['password'], (string) $user->password) || Totp::check($data['code'], TotpStore::for($user)) === null) {
            return back()->with('error', 'Wrong password or code.');
        }
        Totp::disable(TotpStore::for($user));
        AuditLog::record('staff.totp_off', $user->name);

        return redirect('/admin/me')->with('status', 'Authenticator app is OFF.');
    }

    private function user()
    {
        $user = Access::staff();
        abort_unless($user, 403);

        return $user;
    }
}

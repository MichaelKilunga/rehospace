<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Role;
use App\Models\Setting;
use App\Models\StaffInvite;
use App\Models\User;
use App\Services\Sms;
use App\Support\Phone;
use App\Support\Totp;
use App\Support\TotpStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

/** Owner only: add staff, give them a role, deactivate them, sign them out, send a new invite. */
class StaffController extends Controller
{
    public function index()
    {
        return view('admin.staff', [
            'staff' => User::with('role')->orderByDesc('active')->orderBy('name')->get(),
            'roles' => Role::orderBy('name')->get(),
            'on' => Setting::enabled('staff_access'),
            'invite' => session('invite_link'),
        ]);
    }

    public function store(Request $request, Sms $sms)
    {
        $data = $this->validated($request);
        $user = User::create($data + ['password' => Hash::make(bin2hex(random_bytes(24))), 'active' => true]);
        AuditLog::record('staff.added', $user->name, ['role' => $user->role?->name]);

        return $this->sendInvite($user, $sms, 'Staff member added.');
    }

    public function edit(User $user)
    {
        return view('admin.staff-edit', ['u' => $user->load('role'), 'roles' => Role::orderBy('name')->get()]);
    }

    public function update(Request $request, User $user)
    {
        $data = $this->validated($request, $user);
        $data['sms_hand_posting'] = $request->boolean('sms_hand_posting');
        $user->update($data);
        AuditLog::record('staff.updated', $user->name, ['role' => $user->role?->name]);

        return redirect('/admin/staff')->with('status', $user->name.': saved.');
    }

    public function toggle(User $user)
    {
        $user->forceFill(['active' => ! $user->active, 'session_epoch' => $user->session_epoch + 1])->save();
        AuditLog::record($user->active ? 'staff.activated' : 'staff.deactivated', $user->name);

        return back()->with('status', $user->name.($user->active ? ' can sign in again.' : ' is deactivated and signed out.'));
    }

    public function signOut(User $user)
    {
        $user->forceFill(['session_epoch' => $user->session_epoch + 1])->save();
        AuditLog::record('staff.signed_out', $user->name);

        return back()->with('status', $user->name.' is signed out on every device.');
    }

    public function resetTotp(User $user)
    {
        Totp::disable(TotpStore::for($user));
        $user->forceFill(['session_epoch' => $user->session_epoch + 1])->save();
        AuditLog::record('staff.totp_reset', $user->name);

        return back()->with('status', $user->name.': authenticator app removed. They can set it up again under My account.');
    }

    public function invite(User $user, Sms $sms)
    {
        AuditLog::record('staff.invite_resent', $user->name);

        return $this->sendInvite($user, $sms, 'New invite made. The old link no longer works.');
    }

    private function sendInvite(User $user, Sms $sms, string $done)
    {
        $link = StaffInvite::issue($user);
        $sent = $user->phone && $sms->send($user->phone,
            "RehoSpace Admin: you have been added as staff. Set your password within ".StaffInvite::HOURS." hours: $link", 'staff-invite-'.$user->id.'-'.now()->timestamp);

        return redirect('/admin/staff')->with('status', $done.($sent ? ' The invite link was sent by SMS.' : ' No SMS was sent: give them the link below.'))
            ->with('invite_link', ['name' => $user->name, 'url' => $link]);
    }

    private function validated(Request $request, ?User $user = null): array
    {
        $request->merge(['email' => mb_strtolower(trim((string) $request->input('email')))]);
        $request->merge(['phone' => $request->filled('phone') ? Phone::normalise((string) $request->input('phone')) ?? 'invalid' : null]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'email' => ['required', 'email', 'max:190', Rule::unique('users', 'email')->ignore($user?->id),
                Rule::notIn([mb_strtolower((string) config('hub.owner_email'))])],
            'phone' => ['nullable', 'regex:/^255\d{9}$/', Rule::unique('users', 'phone')->ignore($user?->id),
                Rule::notIn([Phone::normalise((string) config('hub.owner_phone'))])],
            'role_id' => ['required', 'exists:roles,id'],
        ], [
            'phone.regex' => 'That phone number is not valid. Example: 0712 345 678.',
            'email.not_in' => 'That is the owner\'s email.',
            'phone.not_in' => 'That is the owner\'s phone.',
        ]);
        $data['email'] = mb_strtolower(trim($data['email']));

        return $data;
    }
}

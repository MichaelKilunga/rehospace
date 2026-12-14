<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\StaffInvite;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;

/** A new staff member opens the one-time link and sets a password (10+ characters). */
class InviteController extends Controller
{
    public function show(string $token)
    {
        $invite = StaffInvite::findValid($token);

        return response()->view('admin.invite', ['invite' => $invite?->load('user'), 'token' => $token], $invite ? 200 : 410)
            ->header('Referrer-Policy', 'no-referrer');
    }

    public function store(Request $request, string $token)
    {
        $invite = StaffInvite::findValid($token);
        if (! $invite) {
            return redirect('/admin/invite/'.$token);
        }
        $data = $request->validate(['password' => 'required|string|min:10|max:200|confirmed'], [
            'password.min' => 'The password needs 10 characters or more.',
            'password.confirmed' => 'The two passwords do not match.',
        ]);

        $user = $invite->user;
        $user->forceFill(['password' => Hash::make($data['password']), 'session_epoch' => $user->session_epoch + 1])->save();
        $invite->update(['used_at' => now()]);
        AuditLog::record('staff.password_set', $user->name);

        return redirect('/admin/login')->withInput(['email' => $user->email])
            ->with('status', 'Password saved. Sign in with your email and the new password.');
    }
}

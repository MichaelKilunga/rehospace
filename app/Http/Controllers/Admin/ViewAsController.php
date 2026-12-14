<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Subscriber;
use App\Models\User;
use App\Support\Member;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * "View as": the owner sees the admin exactly as one staff member does, or the member area as one member does,
 * to manage, support, train and find bugs. Every start and stop is in the audit log, and actions taken meanwhile
 * are marked "viewed as". While viewing, a staff member's password and app cannot be changed and members cannot be charged.
 */
class ViewAsController extends Controller
{
    public const MINUTES = 60;

    public function staff(Request $request, User $user)
    {
        abort_unless($user->role, 422, 'Give this person a role first.');
        $s = $request->session();
        AuditLog::record('admin.view_as_started', 'staff '.$user->id, ['name' => $user->name]);

        $s->put('view_as', ['owner_since' => $s->get('owner_since'), 'owner_epoch' => $s->get('owner_epoch'), 'until' => now()->addMinutes(self::MINUTES)->timestamp]);
        $s->forget(['owner', 'owner_since']);
        Auth::login($user);
        $s->put(['staff_id' => $user->id, 'staff_since' => now()->timestamp, 'staff_epoch' => (int) $user->session_epoch]);

        return redirect('/admin')->with('status', 'You are now seeing the admin as '.$user->name.'. Press "Back to owner" at the top when done.');
    }

    public function stopStaff(Request $request)
    {
        abort_unless(is_array($request->session()->get('view_as')), 404);
        self::restore($request);

        return redirect('/admin/staff')->with('status', 'Back to your own account.');
    }

    /** Ends "View as" and puts the owner's own sign-in back. */
    public static function restore(Request $request): void
    {
        $s = $request->session();
        $v = (array) $s->get('view_as');
        $name = Auth::user()?->name;
        Auth::logout();
        $s->forget(['staff_id', 'staff_since', 'staff_epoch', 'view_as']);
        $s->put(['owner' => true, 'owner_since' => (int) ($v['owner_since'] ?? 0), 'owner_epoch' => (int) ($v['owner_epoch'] ?? -1)]);
        AuditLog::record('admin.view_as_stopped', null, ['name' => $name]);
    }

    public function member(Request $request, Subscriber $subscriber)
    {
        AuditLog::record('member.view_as_started', 'subscriber '.$subscriber->id);
        Member::signIn($request, $subscriber, byOwner: true);

        return redirect($subscriber->lang === 'en' ? '/familia' : '/sw/familia');
    }
}

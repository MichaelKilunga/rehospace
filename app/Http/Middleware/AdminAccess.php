<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\LoginController;
use App\Models\Setting;
use App\Models\User;
use App\Support\Access;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin area: the owner, or an active staff member while staff sign-in is switched on.
 * A sign-in lasts at most hub.admin.session_hours. The owner's "Sign out all devices" ends every
 * sign-in (staff too); "Sign out" on one staff member ends theirs; deactivating ends it at the next click.
 *
 * Usage: 'admin' (any signed-in person), 'admin:owner' (owner only), 'admin:posts,edit' (an area and level).
 */
class AdminAccess
{
    public function handle(Request $request, Closure $next, ?string $area = null, string $level = 'view'): Response
    {
        $session = $request->session();
        $maxAge = now()->timestamp - 3600 * (int) config('hub.admin.session_hours');
        $ownerEpoch = (int) Setting::get(LoginController::EPOCH, 0);

        if ($session->get('owner') === true) {
            if ((int) $session->get('owner_since', 0) < $maxAge || (int) $session->get('owner_epoch', -1) !== $ownerEpoch) {
                return $this->ended($request);
            }
        } elseif ($session->has('staff_id')) {
            $user = User::with('role')->find((int) $session->get('staff_id'));
            if (! $user || ! $user->active || ! $user->role || ! Setting::enabled('staff_access')
                || (int) $session->get('staff_since', 0) < $maxAge
                || (int) $session->get('staff_epoch', -1) !== (int) $user->session_epoch
                || (int) $session->get('owner_epoch', -1) !== $ownerEpoch
                || Auth::id() !== $user->id) {
                return $this->ended($request);
            }
            Auth::setUser($user);
            // A role that needs the authenticator app: nothing but "My account" until it is set up.
            if ($user->role->require_totp && ! $user->hasTotp() && ! $request->is('admin/me', 'admin/me/*', 'admin/logout')) {
                return redirect('/admin/me')->with('error', 'Your role needs the authenticator app. Set it up below to continue.');
            }
        } else {
            $session->put('url.intended', $request->fullUrl());

            return redirect('/admin/login');
        }

        if ($area !== null && ! ($area === 'owner' ? Access::isOwner() : Access::can($area, $level))) {
            abort(403, 'You do not have access to this page.');
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }

    private function ended(Request $request): Response
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/admin/login')->with('error', 'Your sign-in has ended. Please sign in again.');
    }
}

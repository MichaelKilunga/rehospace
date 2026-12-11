<?php

namespace App\Http\Middleware;

use App\Http\Controllers\Admin\LoginController;
use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The admin area is for the owner only. A sign-in lasts at most hub.admin.session_hours,
 * and "Sign out all devices" (a new session epoch) ends every other sign-in at once.
 */
class OwnerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->session();
        $expired = $session->get('owner') === true && (
            (int) $session->get('owner_since', 0) < now()->timestamp - 3600 * (int) config('hub.admin.session_hours')
            || (int) $session->get('owner_epoch', -1) !== (int) Setting::get(LoginController::EPOCH, 0)
        );
        if ($expired) {
            $session->invalidate();
            $session->regenerateToken();

            return redirect('/admin/login')->with('error', 'Your sign-in has ended. Please sign in again.');
        }

        if ($session->get('owner') !== true) {
            $session->put('url.intended', $request->fullUrl());

            return redirect('/admin/login');
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}

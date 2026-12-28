<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * An app may ask (confirm=1) that people always see a sign-in screen, even when this browser is already
 * signed in here: "Continue as 0712 *** 678" or another number. Without it they land inside the app with no
 * screen in between, which looks as if the app had no lock at all. Asked once per sign-in.
 */
class ConfirmSignIn
{
    public const DONE = 'signin_confirmed';

    public function handle(Request $request, Closure $next)
    {
        if ($request->is('oauth/authorize') && $request->boolean('confirm') && Auth::guard('customer')->check()
            && ! $request->session()->pull(self::DONE)) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect((str_starts_with((string) $request->query('ui_locales'), 'en') ? '' : '/sw').'/account/continue');
        }

        return $next($request);
    }
}
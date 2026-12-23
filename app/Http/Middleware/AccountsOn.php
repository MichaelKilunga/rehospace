<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;

/**
 * RehoSpace accounts are off until the owner switches them on. "Sign in with RehoSpace" (/oauth/*)
 * has its own switch on top: the account pages can be tried before any app uses them.
 */
class AccountsOn
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(Setting::enabled('accounts'), 404);
        if ($request->is('oauth/*') || $request->is('api/account/*')) {
            abort_unless(Setting::enabled('accounts_apps'), 404);
        }

        return $next($request);
    }
}

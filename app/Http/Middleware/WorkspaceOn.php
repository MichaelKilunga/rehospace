<?php

namespace App\Http\Middleware;

use App\Models\Setting;
use Closure;
use Illuminate\Http\Request;

/** RehoSpace Workspace is off until the owner switches it on (it also needs RehoSpace accounts on). */
class WorkspaceOn
{
    public function handle(Request $request, Closure $next)
    {
        abort_unless(Setting::enabled('accounts') && Setting::enabled('workspace'), 404);

        return $next($request);
    }
}

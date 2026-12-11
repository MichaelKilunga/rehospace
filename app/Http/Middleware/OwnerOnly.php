<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** The admin area is for the owner only: signed in with a code sent to the owner's phone. */
class OwnerOnly
{
    public function handle(Request $request, Closure $next): Response
    {
        if ($request->session()->get('owner') !== true) {
            $request->session()->put('url.intended', $request->fullUrl());

            return redirect('/admin/login');
        }

        $response = $next($request);
        $response->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $response->headers->set('Cache-Control', 'no-store');

        return $response;
    }
}

<?php

namespace App\Http\Middleware;

use App\Services\Visitors;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Adds one to today's count for a public page. Only the page is kept: no address, device, cookie or person. */
class CountVisit
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        if ($request->isMethod('GET') && ! $request->is('admin', 'admin/*', 'api/*', 'up') && Visitors::isRobot((string) $request->userAgent())) {
            rescue(fn () => Visitors::robot($request));

            return;
        }
        if (! $request->isMethod('GET') || $response->getStatusCode() !== 200 || $request->is('admin', 'admin/*', 'api/*', 'up', 'x/*')
            || ! str_contains((string) $response->headers->get('Content-Type'), 'text/html')
            || Visitors::isRobot((string) $request->userAgent())) {
            return;
        }
        // The owner and staff looking at their own site are not visitors.
        if ($request->hasSession() && ($request->session()->get('owner') === true || $request->session()->has('staff_id'))) {
            return;
        }
        $route = $request->route();
        // Personal links (orders, download codes, stop links) are counted under their pattern, never by their code.
        $page = $route && array_intersect(array_keys($route->parameters()), ['token', 'code', 'reference', 'id', 'sig'])
            ? $route->uri() : trim($request->path(), '/');
        try {
            DB::table('daily_visits')->upsert([['day' => now()->timezone('Africa/Dar_es_Salaam')->toDateString(), 'page' => '/'.mb_substr($page, 0, 99), 'n' => 1]],
                ['day', 'page'], ['n' => DB::raw('daily_visits.n + 1')]);
        } catch (\Throwable $e) {
            report($e);   // counting must never break a page
        }
    }
}

<?php

use App\Http\Middleware\SecurityHeaders;
use App\Support\SitePage;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        $middleware->append(SecurityHeaders::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\CountVisit::class);
        $middleware->appendToGroup('web', \App\Http\Middleware\ConfirmSignIn::class);
        $middleware->alias(['admin' => \App\Http\Middleware\AdminAccess::class]);
        // "Sign in with RehoSpace" (/oauth/authorize) sends a signed-out customer to the account sign-in page,
        // in Swahili unless the app asks for English (ui_locales=en). After signing in they go back to the app.
        $middleware->redirectGuestsTo(fn (Request $request) => $request->expectsJson() ? null
            : (str_starts_with((string) $request->query('ui_locales'), 'en') ? '/account' : '/sw/account'));
        // Cloudflare sits in front of the site: trust its addresses only (see App\Support\TrustedProxies).
        $middleware->trustProxies(at: \App\Support\TrustedProxies::LIST);
        // The static contact page posts its enquiry as JSON with no session token; spam is
        // held back by the honeypot and rate limit, and a lead can do nothing but be stored.
        // Links in our emails carry their own signature; mail providers post the one-click stop without a session.
        $middleware->validateCsrfTokens(except: ['lead', 'webhooks/snippe', 'api/programmes/applications', 'familia/email/*', 'sw/familia/email/*']);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        // Public pages answer a missing page with the site's own 404 page.
        $exceptions->render(function (NotFoundHttpException $e, Request $request) {
            if ($request->is('api/*') || $request->expectsJson() || $request->is('admin*')) {
                return null;
            }

            return response(SitePage::render('en', '404'), 404)->header('Content-Type', 'text/html; charset=utf-8');
        });
    })->create();

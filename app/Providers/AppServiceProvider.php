<?php

namespace App\Providers;

use App\Models\OAuthClient;
use Illuminate\Support\ServiceProvider;
use Laravel\Passport\Passport;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        Passport::$deviceCodeGrantEnabled = false; // no TV-style "enter this code" sign-in
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Visitors report: the visit in which someone left a number (never in the way of saving it).
        \App\Models\Lead::created(fn () => rescue(fn () => \App\Services\Visitors::markLead(request())));

        // "Sign in with RehoSpace": the hub is the sign-in provider for our own apps (authorization code + PKCE).
        // Every client is ours (created on the server), so there is no "allow this app?" screen.
        Passport::useClientModel(OAuthClient::class);
        Passport::tokensCan([
            'profile' => 'Name, phone, email and business name',
            'products' => 'The RehoSpace products the customer uses',
        ]);
        Passport::defaultScopes(['profile']);
        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(30));
        Passport::authorizationView(fn () => abort(404)); // never shown: OAuthClient skips the prompt
    }
}

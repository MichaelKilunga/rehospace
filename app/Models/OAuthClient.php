<?php

namespace App\Models;

use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Passport\Client;

/**
 * An app that signs people in with "Sign in with RehoSpace". Every client is one of our own apps, created
 * on the server (php artisan passport:client), so the customer is never asked "allow this app?".
 */
class OAuthClient extends Client
{
    protected $table = 'oauth_clients';

    public function skipsAuthorization(Authenticatable $user, array $scopes): bool
    {
        return true;
    }
}

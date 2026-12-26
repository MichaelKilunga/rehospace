<?php

use App\Http\Controllers\Api\AgentEventController;
use App\Http\Controllers\Api\InstallEventController;
use Illuminate\Support\Facades\Route;

// Events from the licence servers (rehopos.com, pillpointone.com), HMAC-signed.
Route::post('/leads/install', InstallEventController::class)->middleware('throttle:120,1');

// Customers and payments brought by company agents, from our own systems, signed the same way.
Route::post('/agents/events', AgentEventController::class)->middleware('throttle:300,1');

// RehoSpace accounts: our apps report their owners (signed the same way), and read who signed in.
Route::post('/offers', [\App\Http\Controllers\Api\OffersApiController::class, 'list'])->middleware([\App\Http\Middleware\AccountsOn::class, 'throttle:600,1']);
Route::post('/offers/hide', [\App\Http\Controllers\Api\OffersApiController::class, 'hide'])->middleware([\App\Http\Middleware\AccountsOn::class, 'throttle:120,1']);
Route::post('/customers/events', \App\Http\Controllers\Api\CustomerEventController::class)
    ->middleware([\App\Http\Middleware\AccountsOn::class, 'throttle:300,1']);
Route::get('/account/me', \App\Http\Controllers\Api\AccountMeController::class)
    ->middleware([\App\Http\Middleware\AccountsOn::class, 'auth:api', 'throttle:120,1']);

// Visits to the public site, reported by public/js/visit.js (switch "visitors"). No session on purpose.
Route::post('/visit/open', [\App\Http\Controllers\Api\VisitController::class, 'open'])->middleware('throttle:240,1');
Route::post('/visit/time', [\App\Http\Controllers\Api\VisitController::class, 'time'])->middleware('throttle:480,1');

// Central payments: our apps send RehoSpace's own income (subscriptions, SMS, licences) through the hub.
// Signed the same way; switch "central_payments" (status keeps answering for payments already started).
Route::post('/payments/push', [\App\Http\Controllers\Api\HubPaymentsApiController::class, 'push'])->middleware('throttle:120,1');
Route::post('/payments/status', [\App\Http\Controllers\Api\HubPaymentsApiController::class, 'status'])->middleware('throttle:600,1');

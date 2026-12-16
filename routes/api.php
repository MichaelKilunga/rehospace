<?php

use App\Http\Controllers\Api\AgentEventController;
use App\Http\Controllers\Api\InstallEventController;
use Illuminate\Support\Facades\Route;

// Events from the licence servers (rehopos.com, pillpointone.com), HMAC-signed.
Route::post('/leads/install', InstallEventController::class)->middleware('throttle:120,1');

// Customers and payments brought by company agents, from our own systems, signed the same way.
Route::post('/agents/events', AgentEventController::class)->middleware('throttle:300,1');

<?php

use App\Http\Controllers\Api\InstallEventController;
use Illuminate\Support\Facades\Route;

// Events from the licence servers (rehopos.com, pillpointone.com), HMAC-signed.
Route::post('/leads/install', InstallEventController::class)->middleware('throttle:120,1');

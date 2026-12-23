<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/account/me with the access token from "Sign in with RehoSpace".
 * Scope "profile" (always): who signed in. Scope "products": what they use, so an app can find its own shop.
 */
class AccountMeController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        /** @var Customer $customer */
        $customer = $request->user('api');
        if (! $customer || $customer->blocked) {
            return response()->json(['ok' => false, 'error' => 'blocked'], 403);
        }

        $out = ['ok' => true, 'customer' => $customer->profile()];
        if ($customer->tokenCan('products')) {
            $out['products'] = $customer->products()->get()->map(fn ($p) => [
                'product' => $p->product_key,
                'external_ref' => $p->external_ref,
                'label' => $p->label,
                'plan' => $p->plan,
                'status' => $p->currentStatus(),
                'expires_at' => $p->expires_at?->toIso8601String(),
            ])->values();
        }

        return response()->json($out);
    }
}

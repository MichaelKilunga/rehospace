<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Offer;
use App\Models\OfferHide;
use App\Models\Setting;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suggestions inside our apps (signed like the customer reports): an app asks which offers its owner
 * should see, shows them gently, and tells us when the owner hides one, so it stays hidden everywhere.
 *
 *   POST /api/offers {"phone": "2557...", "lang": "sw"}             -> {"ok": true, "offers": [{id, product, headline, body, url, trial}]}
 *   POST /api/offers/hide {"phone": "2557...", "offer_id": 3}       -> {"ok": true}
 */
class OffersApiController extends Controller
{
    public function list(Request $request): JsonResponse
    {
        if ($bad = $this->refuse($request)) {
            return $bad;
        }
        $customer = Customer::byPhone((string) $request->json('phone'));
        if (! $customer || $customer->blocked || ! Setting::enabled('offers')) {
            return response()->json(['ok' => true, 'offers' => []]);
        }
        $sw = $request->json('lang') !== 'en';

        return response()->json(['ok' => true, 'offers' => Offer::forCustomer($customer)->map(fn (Offer $o) => [
            'id' => $o->id, 'product' => $o->product_key, 'headline' => $o->headline($sw), 'body' => $o->body($sw),
            'url' => $o->goUrl(), 'trial' => $o->trial,
        ])->values()]);
    }

    public function hide(Request $request): JsonResponse
    {
        if ($bad = $this->refuse($request)) {
            return $bad;
        }
        $customer = Customer::byPhone((string) $request->json('phone'));
        $offer = (int) $request->json('offer_id');
        if ($customer && Offer::whereKey($offer)->exists()) {
            OfferHide::firstOrCreate(['customer_id' => $customer->id, 'offer_id' => $offer]);
        }

        return response()->json(['ok' => true]);
    }

    private function refuse(Request $request): ?JsonResponse
    {
        $secret = (string) config('hub.webhook_secret');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower((string) $request->header('X-Hub-Signature')))) {
            return response()->json(['ok' => false, 'error' => 'signature'], 401);
        }

        return Phone::normalise((string) $request->json('phone')) ? null : response()->json(['ok' => false, 'error' => 'phone'], 422);
    }
}

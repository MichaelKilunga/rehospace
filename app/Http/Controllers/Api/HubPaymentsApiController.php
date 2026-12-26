<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\HubPayment;
use App\Models\Setting;
use App\Services\HubPayments;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use RuntimeException;

/**
 * Central payments for our apps (signed like the customer reports, X-Hub-Signature).
 *
 *   POST /api/payments/push   {"app":"rehopos","kind":"subscription","amount":15000,"phone":"0712...","description":"...","payer_name":"...","app_reference":"SUB_..."}
 *        -> {"ok": true, "reference": "RSP...", "status": "pending"}
 *   POST /api/payments/status {"app":"rehopos","reference":"RSP..."}
 *        -> {"ok": true, "data": {Snippe's payment data: status, amount, ...}}
 *
 * While the "central_payments" switch is off every call answers 503 {"error":"off"}, and the app uses its own Snippe.
 */
class HubPaymentsApiController extends Controller
{
    public function push(Request $request, HubPayments $payments): JsonResponse
    {
        if ($bad = $this->refuse($request)) {
            return $bad;
        }
        if (! Setting::enabled('central_payments')) {
            return response()->json(['ok' => false, 'error' => 'off'], 503);
        }
        $v = Validator::make((array) $request->json()->all(), [
            'app' => 'required|in:'.implode(',', array_keys(HubPayment::APPS)),
            'kind' => 'required|in:'.implode(',', array_keys(HubPayment::KINDS)),
            'amount' => 'required|integer|min:100|max:50000000',
            'phone' => 'required|string|max:20',
            'description' => 'nullable|string|max:300',
            'payer_name' => 'nullable|string|max:120',
            'app_reference' => 'nullable|string|max:80',
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'error' => 'invalid', 'fields' => array_keys($v->errors()->toArray())], 422);
        }
        try {
            $pay = $payments->start($v->validated());
        } catch (RuntimeException $e) {
            // 502: Snippe refused or could not be reached. The app falls back to its own Snippe.
            return response()->json(['ok' => false, 'error' => $e->getMessage() === 'phone' ? 'phone' : 'not_started'], $e->getMessage() === 'phone' ? 422 : 502);
        }

        return response()->json(['ok' => true, 'reference' => $pay->reference, 'status' => $pay->status]);
    }

    public function status(Request $request, HubPayments $payments): JsonResponse
    {
        if ($bad = $this->refuse($request)) {
            return $bad;
        }
        // Answers even with the switch off: payments started earlier must still finish.
        $pay = HubPayment::where('reference', (string) $request->json('reference'))->where('app', (string) $request->json('app'))->first();
        if (! $pay) {
            return response()->json(['ok' => false, 'error' => 'not_found'], 404);
        }

        return response()->json(['ok' => true, 'data' => $payments->sync($pay)]);
    }

    private function refuse(Request $request): ?JsonResponse
    {
        $secret = (string) config('hub.webhook_secret');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower((string) $request->header('X-Hub-Signature')))) {
            return response()->json(['ok' => false, 'error' => 'signature'], 401);
        }

        return null;
    }
}

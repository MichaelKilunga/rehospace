<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AgentSale;
use App\Models\HubAgent;
use App\Services\AgentSales;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * customer_joined / customer_paid / payment_reversed from our own systems, for customers who signed up with
 * an agent's code. Signed: X-Hub-Signature = hex HMAC-SHA256 of the raw body with HUB_WEBHOOK_SECRET.
 * Repeats are harmless. An unknown code is answered with ok, so the system does not keep retrying.
 */
class AgentEventController extends Controller
{
    public function __invoke(Request $request, AgentSales $sales): JsonResponse
    {
        $secret = (string) config('hub.webhook_secret');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower((string) $request->header('X-Hub-Signature')))) {
            return response()->json(['ok' => false, 'error' => 'signature'], 401);
        }

        $v = Validator::make($request->json()->all(), [
            'event' => ['required', 'in:customer_joined,customer_paid,payment_reversed'],
            'product' => ['required', Rule::in(array_keys(AgentSale::PRODUCTS))],
            'agent' => ['required', 'string', 'max:12'],
            'customer' => ['required', 'string', 'max:80'],
            'name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:30'],
            'what' => ['nullable', 'string', 'max:255'],
            'reference' => ['required_unless:event,customer_joined', 'string', 'max:100'],
            'amount_tzs' => ['required_if:event,customer_paid', 'integer', 'min:1', 'max:1000000000'],
            'at' => ['nullable', 'date'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'errors' => $v->errors()], 422);
        }
        $d = $v->validated();

        if ($d['event'] === 'payment_reversed') {
            $sales->reversed($d['product'], $d['reference']);

            return response()->json(['ok' => true]);
        }

        $agent = HubAgent::with('subscriber')->where('code', strtoupper($d['agent']))->first();
        if (! $agent) {
            return response()->json(['ok' => true, 'ignored' => 'unknown agent']);
        }
        $name = isset($d['name']) ? mb_substr(trim($d['name']), 0, 120) : null;
        $phone = Phone::normalise($d['phone'] ?? null);

        if ($d['event'] === 'customer_joined') {
            if ($agent->status === 'active') {
                $sales->joined($agent, $d['product'], $name, $phone);
            }

            return response()->json(['ok' => true]);
        }

        $sale = $sales->paid($agent, [
            'product' => $d['product'], 'reference' => $d['reference'], 'customer' => $d['customer'], 'name' => $name, 'phone' => $phone,
            'what' => isset($d['what']) ? mb_substr($d['what'], 0, 120) : null, 'amount' => (int) $d['amount_tzs'],
            'at' => isset($d['at']) ? Carbon::parse($d['at'])->utc() : now(),
        ]);

        return response()->json(['ok' => true, 'id' => $sale->id]);
    }
}

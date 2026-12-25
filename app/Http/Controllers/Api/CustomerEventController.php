<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Our apps report their owners here, so every customer has one record with all their products.
 * Signed like the licence events: X-Hub-Signature = hex HMAC-SHA256 of the raw body with HUB_WEBHOOK_SECRET.
 *
 * account_upserted: a shop/pharmacy/account was created or changed (plan, status, expiry, owner's phone).
 * account_removed:  it was closed; the link stays, marked cancelled.
 *
 * The owner's phone links the product to their RehoSpace account (made if it does not exist).
 * A link made by staff is never moved by a report. Names and email fill only empty fields:
 * what the customer typed in their account wins.
 */
class CustomerEventController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('hub.webhook_secret');
        $sig = (string) $request->header('X-Hub-Signature');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower($sig))) {
            return response()->json(['ok' => false, 'error' => 'signature'], 401);
        }

        $v = Validator::make($request->json()->all(), [
            'event' => ['required', 'in:account_upserted,account_removed'],
            'product' => ['required', 'in:'.implode(',', array_keys(CustomerProduct::PRODUCTS))],
            'external_ref' => ['required', 'string', 'max:100'],
            'phone' => ['nullable', 'string', 'max:20'],
            'name' => ['nullable', 'string', 'max:120'],
            'business_name' => ['nullable', 'string', 'max:160'],
            'email' => ['nullable', 'email', 'max:190'],
            'label' => ['nullable', 'string', 'max:160'],
            'plan' => ['nullable', 'string', 'max:60'],
            'status' => ['nullable', 'in:'.implode(',', CustomerProduct::STATUSES)],
            'expires_at' => ['nullable', 'date'],
            'open_url' => ['nullable', 'url:https', 'max:255'],
            'meta' => ['nullable', 'array'],
            'at' => ['required', 'date'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'errors' => $v->errors()], 422);
        }
        $d = $v->validated();
        $at = Carbon::parse($d['at'])->utc();
        $phone = Phone::normalise($d['phone'] ?? null);

        return DB::transaction(function () use ($d, $at, $phone) {
            $row = CustomerProduct::where('product_key', $d['product'])->where('external_ref', $d['external_ref'])->lockForUpdate()->first();

            // An older report than the one we already have changes nothing (reports can arrive out of order).
            if ($row && $row->reported_at && $row->reported_at->gt($at)) {
                return response()->json(['ok' => true, 'stale' => true, 'customer_id' => $row->customer_id]);
            }

            if ($d['event'] === 'account_removed') {
                if ($row) {
                    $row->update(['status' => 'cancelled', 'reported_at' => $at]);
                }

                return response()->json(['ok' => true, 'customer_id' => $row?->customer_id]);
            }

            $customer = $row && $row->linked_by === 'staff' ? $row->customer : null;
            if (! $customer && $phone) {
                $customer = Customer::firstOrCreate(['phone' => $phone], ['source' => 'app', 'lang' => 'sw']);
                if ($customer->wasRecentlyCreated) {
                    AuditLog::record('account.opened_by_app', 'customer '.$customer->id, ['product' => $d['product']]);
                }
            }
            $customer ??= $row?->customer;
            if (! $customer) {
                return response()->json(['ok' => false, 'error' => 'phone'], 422); // a new link needs the owner's phone
            }

            $this->fillEmpty($customer, $d);

            $values = array_filter([
                'label' => $d['label'] ?? null,
                'plan' => $d['plan'] ?? null,
                'status' => $d['status'] ?? null,
                'open_url' => $d['open_url'] ?? null,
                'meta' => $d['meta'] ?? null,
            ], fn ($x) => $x !== null) + [
                'customer_id' => $customer->id,
                'expires_at' => isset($d['expires_at']) ? Carbon::parse($d['expires_at']) : ($row?->expires_at),
                'reported_at' => $at,
            ];

            if ($row) {
                $row->update($values);
            } else {
                $row = CustomerProduct::create($values + ['product_key' => $d['product'], 'external_ref' => $d['external_ref'], 'linked_by' => 'app']);
            }

            \App\Support\CrossSell::maybeEarned($customer, $d['product'], (string) ($d['status'] ?? ''));

            return response()->json(['ok' => true, 'customer_id' => $customer->id, 'link_id' => $row->id]);
        });
    }

    private function fillEmpty(Customer $customer, array $d): void
    {
        foreach (['name', 'business_name'] as $f) {
            if (empty($customer->$f) && ! empty($d[$f])) {
                $customer->$f = trim($d[$f]);
            }
        }
        $email = isset($d['email']) ? mb_strtolower(trim($d['email'])) : null;
        if (empty($customer->email) && $email && ! Customer::where('email', $email)->exists()) {
            $customer->email = $email;
        }
        if ($customer->isDirty()) {
            $customer->save();
        }
    }
}

<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Download;
use App\Models\InstallEvent;
use App\Models\Lead;
use App\Support\Phone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;

/**
 * install_registered / licence_bought from the licence servers.
 * Signed: X-Hub-Signature = hex HMAC-SHA256 of the raw body with HUB_WEBHOOK_SECRET.
 * Repeats are harmless (unique on event + machine_hash + at).
 */
class InstallEventController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $secret = (string) config('hub.webhook_secret');
        $sig = (string) $request->header('X-Hub-Signature');
        if ($secret === '' || ! hash_equals(hash_hmac('sha256', $request->getContent(), $secret), strtolower($sig))) {
            return response()->json(['ok' => false, 'error' => 'signature'], 401);
        }

        $v = Validator::make($request->json()->all(), [
            'event' => ['required', 'in:install_registered,licence_bought'],
            'product' => ['required', 'in:rehopos,pillpointone'],
            'machine_hash' => ['required', 'regex:/^[a-f0-9]{64}$/'],
            'business_name' => ['nullable', 'string', 'max:255'],
            'phone' => ['nullable', 'string', 'max:20'],
            'ref' => ['nullable', 'string', 'max:16'],
            'download_code' => ['nullable', 'string', 'max:8'],
            'offer' => ['nullable', 'string', 'max:16'],
            'amount_tzs' => ['nullable', 'integer', 'min:0'],
            'at' => ['required', 'date'],
        ]);
        if ($v->fails()) {
            return response()->json(['ok' => false, 'errors' => $v->errors()], 422);
        }
        $d = $v->validated();

        $phone = Phone::normalise($d['phone'] ?? null);
        $code = isset($d['download_code']) ? strtoupper($d['download_code']) : null;
        $at = Carbon::parse($d['at'])->utc();

        $download = $code ? Download::where('code', $code)->first() : null;
        if (! $download && $phone) {
            $download = Download::where('phone', $phone)->where('product', $d['product'])->latest('id')->first();
        }

        $event = InstallEvent::firstOrCreate(
            ['event' => $d['event'], 'machine_hash' => $d['machine_hash'], 'happened_at' => $at],
            [
                'product' => $d['product'],
                'business_name' => $d['business_name'] ?? null,
                'phone' => $phone,
                'ref' => isset($d['ref']) ? strtoupper($d['ref']) : ($download?->ref),
                'download_code' => $code,
                'download_id' => $download?->id,
                'offer' => $d['offer'] ?? null,
                'amount_tzs' => $d['amount_tzs'] ?? null,
            ]
        );

        if ($event->wasRecentlyCreated) {
            Lead::create([
                'source' => $d['event'] === 'licence_bought' ? 'purchase' : 'install',
                'business' => $event->business_name,
                'phone' => $phone,
                'product' => $d['product'],
                'ref' => $event->ref,
                'status' => $d['event'] === 'licence_bought' ? 'won' : 'new',
                'message' => $d['event'] === 'licence_bought'
                    ? 'Bought '.($event->offer ?? 'licence').($event->amount_tzs ? ' for TZS '.number_format($event->amount_tzs) : '')
                    : 'Installed and registered the free period',
            ]);
        }

        // Downloaded through an agent's link, then bought: the agent's sale (the same payment is counted once).
        if ($d['event'] === 'licence_bought' && (int) $event->amount_tzs > 0 && $download?->hub_agent_id
            && $agent = \App\Models\HubAgent::with('subscriber')->find($download->hub_agent_id)) {
            app(\App\Services\AgentSales::class)->paid($agent, [
                'product' => $d['product'], 'reference' => 'licence-'.$event->id, 'customer' => 'machine-'.$d['machine_hash'],
                'name' => $event->business_name, 'phone' => $phone ?? $download->phone, 'what' => 'offline licence', 'amount' => (int) $event->amount_tzs, 'at' => $at,
            ]);
        }

        return response()->json(['ok' => true, 'id' => $event->id, 'linked_download' => $download?->code]);
    }
}

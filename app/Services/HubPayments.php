<?php

namespace App\Services;

use App\Models\Customer;
use App\Models\HubPayment;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Central payments. An app (RehoPOS, PillPointOne, PushSMS, Daycare) keeps its own pay screen, prices and
 * activation; only the money step comes here: we send the mobile-money push with RehoSpace's Snippe key,
 * follow it to the end, keep the record, and tell the app "check payment X now". The app then asks us for
 * the status (signed) and runs its own activation, exactly as if Snippe had answered it directly: our
 * status answer is Snippe's own payment data.
 */
class HubPayments
{
    /** Minutes between attempts to tell an app a payment is done. */
    private const NOTIFY_BACKOFF = [1, 2, 5, 15, 30, 60, 180, 360];

    public function __construct(private Snippe $snippe) {}

    /** @param array{app:string,kind:string,amount:int,phone:string,description?:string,payer_name?:string,app_reference?:string} $in */
    public function start(array $in): HubPayment
    {
        $phone = Phone::normalise($in['phone']) ?? throw new RuntimeException('phone');
        $pay = HubPayment::create([
            'reference' => 'RSP'.strtoupper(bin2hex(random_bytes(8))),
            'app' => $in['app'], 'kind' => $in['kind'], 'app_reference' => $in['app_reference'] ?? null,
            'amount_tzs' => $in['amount'], 'phone' => $phone,
            'description' => isset($in['description']) ? mb_substr($in['description'], 0, 160) : null,
            'payer_name' => isset($in['payer_name']) ? mb_substr($in['payer_name'], 0, 80) : null,
            'customer_id' => Customer::byPhone($phone)?->id,
            'status' => 'pending',
        ]);
        $name = trim((string) $pay->payer_name) ?: $pay->appName();
        try {
            $data = $this->snippe->push($pay->amount_tzs, $phone,
                ['firstname' => mb_substr($name, 0, 40), 'lastname' => $pay->appName(), 'email' => 'payments@rehospace.com'],
                ['payment_reference' => $pay->reference, 'type' => 'hub_app', 'app' => $pay->app, 'kind' => $pay->kind],
                rtrim((string) config('site.url'), '/').'/webhooks/snippe');
        } catch (Throwable $e) {
            $pay->update(['status' => 'failed', 'gateway_response' => ['error' => mb_substr($e->getMessage(), 0, 180)]]);
            Log::warning("Hub payment {$pay->reference} ({$pay->app}) could not start: ".$e->getMessage());
            throw new RuntimeException('not_started');
        }
        $pay->update(['gateway_reference' => $data['reference'] ?? null, 'gateway_response' => $data]);

        return $pay;
    }

    /**
     * Asks Snippe how the payment stands and records the end. Returns Snippe's payment data for the app
     * (our stored copy once the payment has ended), or a {"status": "..."} stand-in while we cannot ask.
     */
    public function sync(HubPayment $pay): array
    {
        if ($pay->status !== 'pending' || ! $pay->gateway_reference) {
            return $this->answer($pay->fresh());
        }
        try {
            $remote = $this->snippe->status($pay->gateway_reference);
        } catch (Throwable) {
            return ['status' => 'pending', 'reference' => $pay->reference];
        }
        $outcome = Snippe::outcomeOf($remote);
        if ($outcome === 'pending') {
            return $remote;
        }
        $ended = DB::transaction(function () use ($pay, $remote, $outcome) {
            $p = HubPayment::whereKey($pay->id)->lockForUpdate()->first();
            if ($p->status !== 'pending') {
                return false;
            }
            $status = $outcome;
            if ($outcome === 'completed') {
                $paid = Snippe::amountOf($remote);
                $status = $paid !== null && $paid + 0.5 >= $p->amount_tzs ? 'completed' : 'amount_mismatch';
            }
            $p->update(['status' => $status, 'gateway_response' => $remote, 'completed_at' => $status === 'completed' ? now() : null,
                'next_notify_at' => now()]);

            return true;
        });
        if ($ended) {
            $this->notify($pay->fresh());
        }

        return $this->answer($pay->fresh());
    }

    /** Tells the app to check the payment now. It answers 2xx once it has run its own check. */
    public function notify(HubPayment $pay): bool
    {
        if ($pay->status === 'pending' || $pay->notified_at) {
            return (bool) $pay->notified_at;
        }
        $url = (string) (config('hub.payments.apps.'.$pay->app) ?? '');
        if ($url === '') {
            $pay->update(['notify_error' => 'no address for this app', 'next_notify_at' => null]);

            return false;
        }
        $body = json_encode(['reference' => $pay->reference, 'status' => $pay->status]);
        try {
            $res = Http::timeout(15)->withHeaders([
                'X-Hub-Signature' => hash_hmac('sha256', $body, (string) config('hub.webhook_secret')),
                'Content-Type' => 'application/json',
            ])->withBody($body, 'application/json')->post($url);
            $ok = $res->successful();
            $error = $ok ? null : 'HTTP '.$res->status();
        } catch (Throwable $e) {
            $ok = false;
            $error = mb_substr($e->getMessage(), 0, 180);
        }
        $tries = $pay->notify_attempts + 1;
        $wait = self::NOTIFY_BACKOFF[min($tries - 1, count(self::NOTIFY_BACKOFF) - 1)];
        $pay->update([
            'notify_attempts' => $tries,
            'notified_at' => $ok ? now() : null,
            'notify_error' => $error,
            // After the last step we stop by ourselves; the owner can press "Tell the app again".
            'next_notify_at' => $ok || $tries >= count(self::NOTIFY_BACKOFF) + 4 ? null : now()->addMinutes($wait),
        ]);

        return $ok;
    }

    /** Every few minutes: follow payments still waiting (webhook missed) and retell apps that did not answer. */
    public function tick(): array
    {
        $synced = 0;
        HubPayment::where('status', 'pending')->whereNotNull('gateway_reference')
            ->where('created_at', '<=', now()->subMinute())->where('created_at', '>=', now()->subHours(2))
            ->orderBy('id')->limit(100)->get()->each(function (HubPayment $p) use (&$synced) {
                $this->sync($p);
                $synced++;
            });
        // Two hours and still not paid: the phone prompt is long gone.
        HubPayment::where('status', 'pending')->where('created_at', '<', now()->subHours(2))->update(['status' => 'expired', 'next_notify_at' => now()]);

        $told = 0;
        HubPayment::where('status', '!=', 'pending')->whereNull('notified_at')->whereNotNull('next_notify_at')
            ->where('next_notify_at', '<=', now())->orderBy('id')->limit(100)->get()
            ->each(function (HubPayment $p) use (&$told) {
                $told += $this->notify($p) ? 1 : 0;
            });

        return ['synced' => $synced, 'told' => $told];
    }

    private function answer(HubPayment $pay): array
    {
        $data = is_array($pay->gateway_response) && isset($pay->gateway_response['status']) ? $pay->gateway_response : [];
        // Our own end wins (e.g. expired after a day, or a short payment Snippe called completed).
        if ($pay->status !== 'completed' && $pay->status !== 'pending') {
            $data['status'] = $pay->status === 'amount_mismatch' ? ($data['status'] ?? 'completed') : $pay->status;
        }

        // hub_status: what we decided (completed, amount_mismatch, ...), for apps without their own amount check.
        return ['hub_status' => $pay->status] + $data + ['status' => $pay->status, 'reference' => $pay->reference];
    }
}

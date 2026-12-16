<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\ClientOrder;
use App\Models\ClientPayment;
use App\Models\Earning;
use App\Models\HubAgent;
use App\Models\Kit;
use App\Models\Setting;
use App\Models\StoreProduct;
use App\Support\Phone;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

/**
 * Client orders: send the payment link, confirm with Snippe itself, count stock, work out what agents and
 * partners earn, and ask for support renewals. Clients always pay RehoSpace, never an agent or partner.
 */
class ClientOrders
{
    public function __construct(private Snippe $snippe, private Sms $sms) {}

    /** Sends (or sends again) the payment link by SMS. */
    public function send(ClientOrder $o): bool
    {
        if (! in_array($o->status, ['draft', 'sent'], true)) {
            throw new RuntimeException('not_sendable');
        }
        $o->update(['status' => 'sent', 'sent_at' => now()]);
        AuditLog::record('order.sent', $o->number());
        $sw = $o->lang !== 'en';

        return $this->sms->send($o->phone, $sw
            ? 'RehoSpace: '.$this->first($o).', malipo ya '.Str::limit($o->title, 60).' ni '.StoreProduct::money($o->amount_tzs).'. Ona maelezo na ulipe kwa simu hapa: '.$o->payUrl()
            : 'RehoSpace: '.$this->first($o).', the payment for '.Str::limit($o->title, 60).' is '.StoreProduct::money($o->amount_tzs).'. See the details and pay by phone here: '.$o->payUrl(),
            'order-'.$o->id.'-'.$o->sent_at->timestamp);
    }

    public function checkout(ClientOrder $o, string $phone): ClientPayment
    {
        if ($o->status !== 'sent' || $o->amount_tzs < 1) {
            throw new RuntimeException('not_payable');
        }
        $pay = ClientPayment::create(['reference' => $this->reference(), 'client_order_id' => $o->id, 'amount_tzs' => $o->amount_tzs, 'phone' => $phone, 'status' => 'pending']);
        try {
            $data = $this->snippe->push($o->amount_tzs, $phone, ['firstname' => mb_substr($o->client_name, 0, 40), 'lastname' => 'RehoSpace', 'email' => 'orders@rehospace.com'],
                ['payment_reference' => $pay->reference, 'type' => 'hub_order'], rtrim((string) config('site.url'), '/').'/webhooks/snippe');
        } catch (Throwable $e) {
            $pay->update(['status' => 'failed']);
            Log::warning("Client payment {$pay->reference} could not start: ".$e->getMessage());
            throw new RuntimeException('payment_not_started');
        }
        $pay->update(['gateway_reference' => $data['reference'] ?? null, 'gateway_response' => $data]);

        return $pay;
    }

    public function sync(ClientPayment $pay): string
    {
        if ($pay->status !== 'pending' || ! $pay->gateway_reference) {
            return $pay->status;
        }
        try {
            $remote = $this->snippe->status($pay->gateway_reference);
        } catch (Throwable) {
            return $pay->status;
        }
        $outcome = Snippe::outcomeOf($remote);
        if (in_array($outcome, ['failed', 'expired'], true)) {
            ClientPayment::whereKey($pay->id)->where('status', 'pending')->update(['status' => $outcome, 'gateway_response' => json_encode($remote)]);
        }
        if ($outcome === 'completed') {
            $done = DB::transaction(function () use ($pay, $remote) {
                $p = ClientPayment::whereKey($pay->id)->lockForUpdate()->first();
                if ($p->status !== 'pending') {
                    return false;
                }
                $paid = Snippe::amountOf($remote);
                $full = $paid !== null && $paid + 0.5 >= $p->amount_tzs;
                $p->update(['status' => $full ? 'completed' : 'amount_mismatch', 'gateway_response' => $remote, 'completed_at' => $full ? now() : null]);

                return $full;
            });
            if ($done) {
                $this->markPaid($pay->order()->first(), $pay->fresh());
            }
        }

        return $pay->fresh()->status;
    }

    /** Paid at the office or by bank. */
    public function payByHand(ClientOrder $o, string $note): void
    {
        if (! in_array($o->status, ['draft', 'sent'], true)) {
            throw new RuntimeException('not_payable');
        }
        $pay = ClientPayment::create(['reference' => $this->reference(), 'client_order_id' => $o->id, 'amount_tzs' => $o->amount_tzs, 'status' => 'completed', 'completed_at' => now(), 'note' => $note]);
        $this->markPaid($o, $pay);
    }

    private function markPaid(ClientOrder $order, ClientPayment $pay): void
    {
        $first = DB::transaction(function () use ($order) {
            $o = ClientOrder::whereKey($order->id)->lockForUpdate()->first();
            if (in_array($o->status, ['paid', 'delivered', 'refunded'], true)) {
                return false;
            }
            // A renewal paid early starts when the running contract ends, so no days are lost.
            $from = now()->timezone('Africa/Dar_es_Salaam')->startOfDay();
            $ends = ClientOrder::where('renewed_by_id', $o->id)->first()?->renews_on;
            if ($ends && $ends->toDateString() > $from->toDateString()) {
                $from = $ends->copy();
            }
            $o->update(['status' => 'paid', 'paid_at' => now(), 'renews_on' => $o->renew_months ? $from->addMonthsNoOverflow($o->renew_months)->toDateString() : null]);
            if ($o->kit_id) {
                Kit::whereKey($o->kit_id)->whereNotNull('stock')->where('stock', '>', 0)->decrement('stock');
            }
            $this->agentEarning($o);

            return true;
        });
        $o = $order->fresh();
        if (! $first) {
            $this->sms->owner('RehoSpace: '.$o->number().' was paid AGAIN ('.StoreProduct::money($pay->amount_tzs).', '.$pay->reference.'). Check and send it back: rehospace.com/admin/orders/'.$o->id, 'order-twice-'.$pay->id);

            return;
        }
        AuditLog::record('order.paid', $o->number(), ['payment' => $pay->reference, 'by_hand' => $pay->note]);
        $this->sms->send($o->phone, $o->lang !== 'en'
            ? 'RehoSpace: asante '.$this->first($o).', tumepokea '.StoreProduct::money($pay->amount_tzs).' kwa '.Str::limit($o->title, 60).'. Risiti: '.$pay->reference.'. Tutawasiliana nawe kuhusu hatua inayofuata.'
            : 'RehoSpace: thank you '.$this->first($o).', we received '.StoreProduct::money($pay->amount_tzs).' for '.Str::limit($o->title, 60).'. Receipt: '.$pay->reference.'. We will contact you about the next step.',
            'order-paid-'.$o->id);
        if (Setting::enabled('store_sale_sms')) {
            $this->sms->owner('RehoSpace: '.StoreProduct::money($pay->amount_tzs).' paid for '.$o->number().' ('.Str::limit($o->title, 40).') by '.$o->client_name.'.', 'order-sale-'.$o->id);
        }
    }

    /** Work handed over. This is when a partner's share becomes owed (the client has already paid). */
    public function deliver(ClientOrder $order): void
    {
        DB::transaction(function () use ($order) {
            $o = ClientOrder::whereKey($order->id)->lockForUpdate()->first();
            if ($o->status !== 'paid') {
                throw new RuntimeException('not_paid');
            }
            $o->update(['status' => 'delivered', 'delivered_at' => now()]);
            $share = (int) floor($o->amount_tzs * (float) $o->partner_percent / 100);
            if ($o->partner_id && $share > 0) {
                Earning::firstOrCreate(['person_type' => 'partner', 'person_id' => $o->partner_id, 'client_order_id' => $o->id],
                    ['base_tzs' => $o->amount_tzs, 'mode' => 'share', 'percent' => $o->partner_percent, 'amount_tzs' => $share, 'status' => 'owed']);
            }
        });
        AuditLog::record('order.delivered', $order->number());
    }

    /** Money sent back by hand: earnings not yet paid out are dropped. Returns false when some were already paid out. */
    public function refund(ClientOrder $order): bool
    {
        $clean = DB::transaction(function () use ($order) {
            $o = ClientOrder::whereKey($order->id)->lockForUpdate()->first();
            if (! in_array($o->status, ['paid', 'delivered'], true)) {
                throw new RuntimeException('not_paid');
            }
            $o->update(['status' => 'refunded', 'renews_on' => null]);
            Earning::where('client_order_id', $o->id)->where('status', 'owed')->update(['status' => 'void']);

            return ! Earning::where('client_order_id', $o->id)->where('status', 'paid')->exists();
        });
        AuditLog::record('order.refunded', $order->number());

        return $clean;
    }

    /** Daily: two weeks before a support contract ends, make the next order and send its payment link. Returns how many. */
    public function renewals(): int
    {
        $n = 0;
        ClientOrder::whereIn('status', ['paid', 'delivered'])->whereNull('renewed_by_id')->whereNotNull('renews_on')
            ->where('renews_on', '<=', now()->timezone('Africa/Dar_es_Salaam')->addDays(14)->toDateString())->get()
            ->each(function (ClientOrder $o) use (&$n) {
                $next = DB::transaction(function () use ($o) {
                    $o = ClientOrder::whereKey($o->id)->lockForUpdate()->first();
                    if ($o->renewed_by_id) {
                        return null;
                    }
                    $next = ClientOrder::create($o->only(['kind', 'title', 'details', 'client_name', 'phone', 'lang', 'amount_tzs', 'hub_agent_id', 'renew_months'])
                        + ['status' => 'draft', 'pay_token' => Str::random(32), 'note' => 'Renewal of '.$o->number()]);
                    $o->update(['renewed_by_id' => $next->id]);

                    return $next;
                });
                if ($next) {
                    $this->send($next);
                    $n++;
                }
            });

        return $n;
    }

    /** The agent's commission at today's rate, kept with the order for good. */
    private function agentEarning(ClientOrder $o): void
    {
        $agent = $o->hub_agent_id ? HubAgent::where('status', 'active')->find($o->hub_agent_id) : null;
        [$mode, $percent] = HubAgent::rate($o->kind, $agent);
        $amount = (int) floor($o->amount_tzs * $percent / 100);
        $own = $agent?->kind === 'customer' && Phone::normalise($o->phone) === $agent->subscriber?->phone;   // nobody is rewarded for their own order
        if ($agent && $amount > 0 && ! $own) {
            Earning::firstOrCreate(['person_type' => 'agent', 'person_id' => $agent->id, 'client_order_id' => $o->id],
                ['base_tzs' => $o->amount_tzs, 'mode' => $mode, 'percent' => $percent, 'amount_tzs' => $amount, 'status' => 'owed']);
        }
    }

    private function reference(): string
    {
        return 'RC'.strtoupper(bin2hex(random_bytes(7)));
    }

    private function first(ClientOrder $o): string
    {
        return trim(strtok($o->client_name, ' ') ?: $o->client_name);
    }
}

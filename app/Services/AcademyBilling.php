<?php

namespace App\Services;

use App\Models\AcademyLearner;
use App\Models\AcademyOrder;
use App\Models\AcademyTerm;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StoreCoupon;
use App\Models\StoreProduct;
use App\Models\Subscriber;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Reho Academy payments: a month (30 days) or a school term, for one or more learners, paid by Snippe mobile money.
 * Like the store, it counts as paid only when Snippe itself confirms the full amount, and only once.
 */
class AcademyBilling
{
    public const MONTH_DAYS = 30;

    public function __construct(private Snippe $snippe, private Sms $sms) {}

    /**
     * Price lines for these learners. Extra children on the Kids track get the track's sibling discount.
     *
     * @param  Collection<int, AcademyLearner>  $learners
     * @return array{lines: array, total: int}|null  null when a learner's track has no price for the period
     */
    public static function quote(Collection $learners, string $period): ?array
    {
        $lines = [];
        $kids = 0;
        foreach ($learners as $l) {
            $base = $l->track->price($period);
            if ($base === null) {
                return null;
            }
            $price = $base;
            if ($l->is_child && $l->track->isKids() && $kids++ > 0 && $l->track->sibling_discount > 0) {
                $price = $base - (int) floor($base * $l->track->sibling_discount / 100);
            }
            $lines[] = ['learner_id' => $l->id, 'track_id' => $l->academy_track_id, 'name' => $l->first_name, 'price' => $price];
        }

        return ['lines' => $lines, 'total' => array_sum(array_column($lines, 'price'))];
    }

    /** @param Collection<int, AcademyLearner> $learners */
    public function checkout(Subscriber $buyer, Collection $learners, string $period, string $phone, ?string $couponCode, ?string $ref): AcademyOrder
    {
        $quote = self::quote($learners, $period);
        $term = $period === 'term' ? AcademyTerm::current() : null;
        if (! $quote || ($period === 'term' && ! $term)) {
            throw new RuntimeException('no_price');
        }
        $coupon = $quote['total'] > 0 ? StoreCoupon::findUsable($couponCode, null) : null;
        $discount = $coupon ? $coupon->discountOn($quote['total']) : 0;
        $amount = $quote['total'] - $discount;

        $order = AcademyOrder::create([
            'reference' => 'RA'.strtoupper(bin2hex(random_bytes(7))),
            'subscriber_id' => $buyer->id, 'period' => $period, 'academy_term_id' => $term?->id,
            'lines' => $quote['lines'], 'store_coupon_id' => $coupon?->id,
            'price_tzs' => $quote['total'], 'discount_tzs' => $discount, 'amount_tzs' => $amount,
            'phone' => $phone, 'status' => 'pending', 'ref' => $ref ?? $buyer->ref,
        ]);
        if ($amount === 0) {
            $this->complete($order, ['status' => 'completed', 'amount' => 0, 'free' => true]);

            return $order->fresh();
        }
        try {
            $data = $this->snippe->push($amount, $phone, [
                'firstname' => mb_substr($buyer->name ?: 'Mzazi', 0, 40), 'lastname' => 'RehoAcademy', 'email' => $buyer->email ?: 'academy@rehospace.com',
            ], ['payment_reference' => $order->reference, 'type' => 'hub_academy'], rtrim((string) config('site.url'), '/').'/webhooks/snippe');
        } catch (Throwable $e) {
            $order->update(['status' => 'failed']);
            Log::warning("Academy: payment {$order->reference} could not start: ".$e->getMessage());
            throw new RuntimeException('payment_not_started');
        }
        $order->update(['gateway_reference' => $data['reference'] ?? null, 'gateway_response' => $data]);

        return $order;
    }

    public function sync(AcademyOrder $order): string
    {
        if ($order->status !== 'pending' || ! $order->gateway_reference) {
            return $order->status;
        }
        try {
            $remote = $this->snippe->status($order->gateway_reference);
        } catch (Throwable) {
            return $order->status;
        }
        $outcome = Snippe::outcomeOf($remote);
        if ($outcome === 'completed') {
            return $this->complete($order, $remote);
        }
        if (in_array($outcome, ['failed', 'expired'], true)) {
            AcademyOrder::whereKey($order->id)->where('status', 'pending')->update(['status' => $outcome, 'gateway_response' => json_encode($remote)]);
        }

        return $order->fresh()->status;
    }

    private function complete(AcademyOrder $order, array $remote): string
    {
        $done = DB::transaction(function () use ($order, $remote) {
            $order = AcademyOrder::whereKey($order->id)->lockForUpdate()->first();
            if ($order->status !== 'pending') {
                return null;
            }
            $paid = Snippe::amountOf($remote);
            if ($order->amount_tzs > 0 && ($paid === null || $paid + 0.5 < $order->amount_tzs)) {
                Log::warning("Academy: {$order->reference} paid ".var_export($paid, true)." of {$order->amount_tzs}; not completed.");
                $order->update(['status' => 'amount_mismatch', 'gateway_response' => $remote]);

                return null;
            }
            $order->update(['status' => 'completed', 'gateway_response' => $remote, 'completed_at' => now()]);
            if ($order->store_coupon_id) {
                StoreCoupon::whereKey($order->store_coupon_id)->increment('used');
            }
            foreach (collect($order->lines)->pluck('learner_id') as $id) {
                $l = AcademyLearner::whereKey($id)->lockForUpdate()->first();
                if (! $l) {
                    continue;
                }
                if ($order->period === 'term' && $order->term) {
                    $until = $order->term->ends_on->copy()->timezone('Africa/Dar_es_Salaam')->endOfDay()->utc();
                    $l->paid_until = $l->paid_until && $l->paid_until->greaterThan($until) ? $l->paid_until : $until;
                } else {
                    $from = $l->paid_until && $l->paid_until->isFuture() ? $l->paid_until : now();
                    $l->paid_until = $from->copy()->addDays(self::MONTH_DAYS);
                }
                $l->save();
            }

            return $order;
        });
        if ($done) {
            $this->afterSale($done);
        }

        return $order->fresh()->status;
    }

    private function afterSale(AcademyOrder $order): void
    {
        $buyer = $order->subscriber;
        $sw = $buyer->lang !== 'en';
        AuditLog::record('academy.paid', $order->reference, ['amount' => $order->amount_tzs, 'period' => $order->period, 'learners' => count($order->lines), 'ref' => $order->ref]);
        $until = $order->learners()->max('paid_until');
        $date = $until ? \Illuminate\Support\Carbon::parse($until)->timezone('Africa/Dar_es_Salaam')->format('d/m/Y') : '';
        $names = collect($order->lines)->pluck('name')->implode(', ');
        $this->sms->send($buyer->phone, $sw
            ? "Reho Academy: asante! Malipo ya ".StoreProduct::money($order->amount_tzs)." ({$order->reference}) yamepokelewa. {$names}: masomo yako wazi hadi {$date}. rehospace.com/sw/academy/account"
            : "Reho Academy: thank you! Payment of ".StoreProduct::money($order->amount_tzs)." ({$order->reference}) received. {$names}: open until {$date}. rehospace.com/academy/account",
            'academy-receipt-'.$order->reference);
        if ($order->amount_tzs > 0 && Setting::enabled('store_sale_sms')) {
            $this->sms->owner('Reho Academy: '.StoreProduct::money($order->amount_tzs).' paid for '.count($order->lines).' learner(s), '.$order->period
                .' by '.($buyer->name ?: $buyer->phone).($order->ref ? ' (from '.$order->ref.')' : '').'.', 'academy-sale-'.$order->reference);
        }
    }
}

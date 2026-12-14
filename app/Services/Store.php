<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StoreCoupon;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Models\Subscriber;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Learning store payments. Checkout sends a mobile money prompt to the buyer's phone (Snippe USSD push);
 * an order is completed only after Snippe itself says it is paid for the full amount, and only once.
 */
class Store
{
    public function __construct(private Snippe $snippe, private Sms $sms) {}

    /** What the buyer pays, after a coupon. @return array{0:int,1:int,2:?StoreCoupon} [amount, discount, coupon] */
    public function price(StoreProduct $product, ?string $couponCode): array
    {
        $coupon = StoreCoupon::findUsable($couponCode, $product);
        $discount = $coupon ? $coupon->discountOn($product->price_tzs) : 0;

        return [$product->price_tzs - $discount, $discount, $coupon];
    }

    public function checkout(Subscriber $buyer, StoreProduct $product, string $phone, ?string $couponCode, ?string $ref): StoreOrder
    {
        [$amount, $discount, $coupon] = $this->price($product, $couponCode);
        $order = StoreOrder::create([
            'reference' => 'RS'.strtoupper(bin2hex(random_bytes(7))),
            'subscriber_id' => $buyer->id,
            'store_product_id' => $product->id,
            'store_coupon_id' => $coupon?->id,
            'price_tzs' => $product->price_tzs,
            'discount_tzs' => $discount,
            'amount_tzs' => $amount,
            'phone' => $phone,
            'status' => 'pending',
            'ref' => $ref ?? $buyer->ref,
        ]);

        // A 100% coupon: nothing to pay.
        if ($amount === 0) {
            $this->complete($order, ['status' => 'completed', 'amount' => 0, 'free' => true]);

            return $order->fresh();
        }

        try {
            $data = $this->snippe->push($amount, $phone, [
                'firstname' => mb_substr($buyer->name ?: 'Mwanafamilia', 0, 40),
                'lastname' => 'RehoSpace',
                'email' => $buyer->email ?: 'store@rehospace.com',
            ], ['payment_reference' => $order->reference, 'type' => 'hub_store', 'product' => $product->slug], rtrim((string) config('site.url'), '/').'/webhooks/snippe');
        } catch (Throwable $e) {
            $order->update(['status' => 'failed']);
            Log::warning("Store: payment {$order->reference} could not start: ".$e->getMessage());
            throw new RuntimeException('payment_not_started');
        }
        $order->update(['gateway_reference' => $data['reference'] ?? null, 'gateway_response' => $data]);

        return $order;
    }

    /** Asks Snippe how the payment stands and completes the order when paid. Returns the status. */
    public function sync(StoreOrder $order): string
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
            StoreOrder::whereKey($order->id)->where('status', 'pending')->update(['status' => $outcome, 'gateway_response' => json_encode($remote)]);
        }

        return $order->fresh()->status;
    }

    private function complete(StoreOrder $order, array $remote): string
    {
        $done = DB::transaction(function () use ($order, $remote) {
            $order = StoreOrder::whereKey($order->id)->lockForUpdate()->first();
            if ($order->status !== 'pending') {
                return null;
            }
            $paid = Snippe::amountOf($remote);
            if ($order->amount_tzs > 0 && ($paid === null || $paid + 0.5 < $order->amount_tzs)) {
                Log::warning("Store: {$order->reference} paid ".var_export($paid, true)." of {$order->amount_tzs}; not completed.");
                $order->update(['status' => 'amount_mismatch', 'gateway_response' => $remote]);

                return null;
            }
            $order->update(['status' => 'completed', 'gateway_response' => $remote, 'completed_at' => now()]);
            if ($order->store_coupon_id) {
                StoreCoupon::whereKey($order->store_coupon_id)->increment('used');
            }
            $product = $order->product;
            if ($product->type === 'membership' && $product->membership_days) {
                $sub = Subscriber::whereKey($order->subscriber_id)->lockForUpdate()->first();
                $from = $sub->pro_until && $sub->pro_until->isFuture() ? $sub->pro_until : now();
                $sub->update(['pro_until' => $from->copy()->addDays($product->membership_days)]);
            }

            return $order;
        });

        if ($done) {
            $this->afterSale($done);
        }

        return $order->fresh()->status;
    }

    private function afterSale(StoreOrder $order): void
    {
        $product = $order->product;
        $buyer = $order->subscriber;
        $sw = $buyer->lang !== 'en';
        AuditLog::record('store.sold', $order->reference, ['product' => $product->slug, 'amount' => $order->amount_tzs, 'ref' => $order->ref]);

        $next = match ($product->type) {
            'membership' => $sw ? 'Familia Pro iko hai hadi '.$buyer->fresh()->pro_until->timezone('Africa/Dar_es_Salaam')->format('d/m/Y').'.' : 'Familia Pro is active until '.$buyer->fresh()->pro_until->timezone('Africa/Dar_es_Salaam')->format('d/m/Y').'.',
            'session' => $sw ? 'Tutakupigia ndani ya siku 2 za kazi kupanga muda.' : 'We will call you within 2 working days to book a time.',
            default => $sw ? 'Kipakue kwenye Maktaba yako: rehospace.com/sw/familia' : 'Download it from your library: rehospace.com/familia',
        };
        $this->sms->send($buyer->phone, ($sw ? 'RehoSpace: asante! Malipo ya ' : 'RehoSpace: thank you! Payment of ')
            .StoreProduct::money($order->amount_tzs).($sw ? ' kwa "' : ' for "').mb_substr($product->title($sw), 0, 50).'" ('.$order->reference.')'
            .($sw ? ' yamepokelewa. ' : ' received. ').$next, 'store-receipt-'.$order->reference);

        if (Setting::enabled('store_sale_sms')) {
            $this->sms->owner('RehoSpace store: '.mb_substr($product->title_en, 0, 40).' sold for '.StoreProduct::money($order->amount_tzs)
                .' to '.($buyer->name ?: $buyer->phone).($order->ref ? ' (from '.$order->ref.')' : '').'.', 'store-sale-'.$order->reference);
        }
    }

    /** Has this member got the product: bought (not refunded), or included in an active Familia Pro. */
    public static function owns(Subscriber $member, StoreProduct $product): bool
    {
        if ($product->in_pro && $member->isPro()) {
            return true;
        }

        return StoreOrder::where('subscriber_id', $member->id)->where('store_product_id', $product->id)->where('status', 'completed')->exists();
    }
}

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

    /**
     * Price before a coupon for one offer ("read", "download" or "buy"). Someone who can already read an e-book
     * pays only the difference to download it. Null when the offer does not exist.
     */
    public static function basePrice(StoreProduct $product, string $access, ?Subscriber $buyer = null): ?int
    {
        $offers = $product->offers();
        if (! array_key_exists($access, $offers)) {
            return null;
        }
        if ($access === 'download' && $buyer && isset($offers['read']) && self::level($buyer, $product) === 'read') {
            return max(0, $offers['download'] - $offers['read']);
        }

        return $offers[$access];
    }

    /** What the buyer pays, after a coupon. @return array{0:int,1:int,2:?StoreCoupon} [amount, discount, coupon] */
    public function price(StoreProduct $product, ?string $couponCode, string $access = 'buy', ?Subscriber $buyer = null): array
    {
        $base = (int) self::basePrice($product, $access, $buyer);
        $coupon = $base > 0 ? StoreCoupon::findUsable($couponCode, $product) : null;
        $discount = $coupon ? min($base, $coupon->discountOn($base)) : 0;

        return [$base - $discount, $discount, $coupon];
    }

    public function checkout(Subscriber $buyer, StoreProduct $product, string $phone, ?string $couponCode, ?string $ref, string $access = 'buy'): StoreOrder
    {
        [$amount, $discount, $coupon] = $this->price($product, $couponCode, $access, $buyer);
        $order = StoreOrder::create([
            'access' => $product->isEbook() ? $access : null,
            'reference' => 'RS'.strtoupper(bin2hex(random_bytes(7))),
            'subscriber_id' => $buyer->id,
            'store_product_id' => $product->id,
            'store_coupon_id' => $coupon?->id,
            'price_tzs' => $amount + $discount,
            'discount_tzs' => $discount,
            'amount_tzs' => $amount,
            'phone' => $phone,
            'status' => 'pending',
            'ref' => $ref ?? $buyer->ref,
        ]);

        // Free, or a 100% coupon: nothing to pay.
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
        AuditLog::record($order->amount_tzs > 0 ? 'store.sold' : 'store.free_claimed', $order->reference, ['product' => $product->slug, 'access' => $order->access, 'amount' => $order->amount_tzs, 'ref' => $order->ref]);
        $lib = $sw ? 'rehospace.com/sw/familia' : 'rehospace.com/familia';

        $next = match ($product->type) {
            'membership' => $sw ? 'Familia Pro iko hai hadi '.$buyer->fresh()->pro_until->timezone('Africa/Dar_es_Salaam')->format('d/m/Y').'.' : 'Familia Pro is active until '.$buyer->fresh()->pro_until->timezone('Africa/Dar_es_Salaam')->format('d/m/Y').'.',
            'session' => $sw ? 'Tutakupigia ndani ya siku 2 za kazi kupanga muda.' : 'We will call you within 2 working days to book a time.',
            default => $order->access === 'read'
                ? ($sw ? 'Kisome kwenye Maktaba yako: '.$lib : 'Read it in your library: '.$lib)
                : ($sw ? 'Kipakue kwenye Maktaba yako: '.$lib : 'Download it from your library: '.$lib),
        };
        if ($order->amount_tzs === 0) {
            $this->sms->send($buyer->phone, 'RehoSpace: "'.mb_substr($product->title($sw), 0, 60).'" '.($sw ? 'ni chako bure. ' : 'is yours, free. ').$next, 'store-receipt-'.$order->reference);

            return;
        }
        $this->sms->send($buyer->phone, ($sw ? 'RehoSpace: asante! Malipo ya ' : 'RehoSpace: thank you! Payment of ')
            .StoreProduct::money($order->amount_tzs).($sw ? ' kwa "' : ' for "').mb_substr($product->title($sw), 0, 50).'" ('.$order->reference.')'
            .($sw ? ' yamepokelewa. ' : ' received. ').$next, 'store-receipt-'.$order->reference);

        if (Setting::enabled('store_sale_sms')) {
            $this->sms->owner('RehoSpace store: '.mb_substr($product->title_en, 0, 40).' sold for '.StoreProduct::money($order->amount_tzs)
                .' to '.($buyer->name ?: $buyer->phone).($order->ref ? ' (from '.$order->ref.')' : '').'.', 'store-sale-'.$order->reference);
        }
    }

    /**
     * How far a member can open a product: "download" (also reads), "read", or null. From paid or free orders
     * (not refunded), or from an active Familia Pro when the product gives Pro members access.
     * Products other than e-books count as "download" once bought.
     */
    public static function level(Subscriber $member, StoreProduct $product): ?string
    {
        $levels = StoreOrder::where('subscriber_id', $member->id)->where('store_product_id', $product->id)->where('status', 'completed')
            ->pluck('access')->map(fn ($a) => $a === 'read' ? 'read' : 'download')->all();
        if ($member->isPro() && in_array($product->pro_access, ['read', 'download'], true)) {
            $levels[] = $product->pro_access;
        }

        return in_array('download', $levels, true) ? 'download' : ($levels ? 'read' : null);
    }

    /** Can this member open the product at this level ("read" is also met by "download"). */
    public static function owns(Subscriber $member, StoreProduct $product, string $access = 'read'): bool
    {
        $level = self::level($member, $product);

        return $level === 'download' || ($level === 'read' && $access === 'read');
    }
}

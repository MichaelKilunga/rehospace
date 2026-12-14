<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A discount code, e.g. for a college class. Counted as used only when an order is paid. */
class StoreCoupon extends Model
{
    protected $guarded = ['id'];

    protected $casts = ['active' => 'boolean', 'expires_at' => 'datetime'];

    /** A coupon tied to a product works only for it; a coupon with no product also works for Reho Academy ($product null). */
    public static function findUsable(?string $code, ?StoreProduct $product): ?self
    {
        $code = strtoupper(trim((string) $code));
        if ($code === '') {
            return null;
        }
        $c = static::where('code', $code)->where('active', true)->first();
        if (! $c || ($c->expires_at && $c->expires_at->isPast()) || ($c->max_uses !== null && $c->used >= $c->max_uses)
            || ($c->store_product_id && $c->store_product_id !== $product?->id)) {
            return null;
        }

        return $c;
    }

    public function discountOn(int $price): int
    {
        $off = $this->percent ? (int) floor($price * $this->percent / 100) : (int) $this->amount_off;

        return max(0, min($price, $off));
    }
}

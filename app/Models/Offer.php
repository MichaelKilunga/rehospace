<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * A cross-sell rule: "uses one of `has`, does not use `product_key`, and one of their products reports
 * `meta_key` >= `meta_min`" -> suggest `product_key`. Each rule has its own on/off.
 */
class Offer extends Model
{
    /** One tap from the account: RehoPOS fills in sign-up from the RehoSpace account. */
    public const TRIAL_URLS = [
        'rehopos' => 'https://rehopos.com/auth/rehospace',
        'pillpointone' => 'https://pillpointone.com/register',
        'pushsms' => 'https://pushsms.rehospace.com/register',
        'daycare' => 'https://daycare.rehospace.com/register',
    ];

    protected $guarded = ['id'];

    protected $casts = ['has' => 'array', 'trial' => 'boolean', 'active' => 'boolean'];

    public function scopeLive(Builder $q): Builder
    {
        return $q->where('active', true)->orderBy('sort')->orderBy('id');
    }

    /** Keys that count as already using the suggested product (online and offline versions). */
    public function sameKeys(): array
    {
        return CustomerProduct::MORE[$this->product_key][0] ?? [$this->product_key];
    }

    /** @param Collection<int, CustomerProduct> $products the customer's products */
    public function matches(Collection $products): bool
    {
        $have = $products->pluck('product_key')->all();
        if (array_intersect($this->sameKeys(), $have)) {
            return false;
        }
        $from = $this->has ? $products->whereIn('product_key', $this->has) : $products;
        if ($this->has && $from->isEmpty()) {
            return false;
        }
        if ($this->meta_key && $this->meta_min !== null) {
            return $from->contains(fn (CustomerProduct $p) => (int) (($p->meta ?? [])[$this->meta_key] ?? 0) >= $this->meta_min);
        }

        return true;
    }

    public function goUrl(): string
    {
        $url = (string) $this->url;

        return str_starts_with($url, 'https://') ? $url
            : (self::TRIAL_URLS[$this->product_key] ?? (CustomerProduct::MORE[$this->product_key][3] ?? 'https://rehospace.com'));
    }

    public function headline(bool $sw): string
    {
        return $sw || ! $this->headline_en ? $this->headline_sw : $this->headline_en;
    }

    public function body(bool $sw): ?string
    {
        return $sw || ! $this->body_en ? $this->body_sw : $this->body_en;
    }

    /** Live offers for this customer, minus the ones they hid. */
    public static function forCustomer(Customer $customer, ?Collection $products = null, int $limit = 2): Collection
    {
        if (! Setting::enabled('offers')) {
            return collect();
        }
        $products ??= $customer->products()->get();
        $hidden = OfferHide::where('customer_id', $customer->id)->pluck('offer_id')->all();

        return static::live()->whereNotIn('id', $hidden)->get()->filter(fn (Offer $o) => $o->matches($products))->take($limit)->values();
    }

    /** Customers this offer matches now (for SMS, WhatsApp and the call list). */
    public function audience(): Collection
    {
        $hidden = OfferHide::where('offer_id', $this->id)->pluck('customer_id')->all();

        return Customer::where('blocked', false)->whereNotIn('id', $hidden)->with('products')->get()
            ->filter(fn (Customer $c) => $this->matches($c->products))->values();
    }
}

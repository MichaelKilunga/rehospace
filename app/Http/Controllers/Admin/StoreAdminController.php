<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\StoreCoupon;
use App\Models\StoreOrder;
use App\Models\StoreProduct;
use App\Services\PrivateFiles;
use App\Services\Snippe;
use App\Services\Store;
use App\Support\Access;
use App\Support\PdfStamp;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/** Learning store admin: sales, orders, products (files are kept privately), coupons. */
class StoreAdminController extends Controller
{
    public function index(Request $request)
    {
        $since = now()->subDays(30);
        $paid = StoreOrder::where('status', 'completed')->where('completed_at', '>=', $since);
        $q = StoreOrder::with(['product', 'subscriber'])->latest('id');
        if (in_array($request->query('status'), ['pending', 'completed', 'failed', 'expired', 'amount_mismatch', 'refunded'], true)) {
            $q->where('status', $request->query('status'));
        }

        return view('admin.store', [
            'on' => Setting::enabled('store'),
            'payReady' => app(Snippe::class)->configured(),
            'stampReady' => PdfStamp::available(),
            'total' => (clone $paid)->sum('amount_tzs'),
            'count' => (clone $paid)->count(),
            'byProduct' => (clone $paid)->selectRaw('store_product_id, count(*) as n, sum(amount_tzs) as tzs')->groupBy('store_product_id')->with('product')->get(),
            'byRef' => (clone $paid)->whereNotNull('ref')->selectRaw('ref, count(*) as n, sum(amount_tzs) as tzs')->groupBy('ref')->orderByDesc('tzs')->limit(8)->get(),
            'orders' => $q->paginate(30)->withQueryString(),
            'products' => StoreProduct::orderBy('sort')->orderBy('id')->get(),
            'coupons' => StoreCoupon::with('product')->latest('id')->get(),
            'canEdit' => Access::can('store', 'edit'),
        ]);
    }

    public function order(StoreOrder $order)
    {
        return view('admin.store-order', ['o' => $order->load(['product', 'subscriber', 'coupon']), 'canEdit' => Access::can('store', 'edit')]);
    }

    public function sync(StoreOrder $order, Store $store)
    {
        $status = $store->sync($order);

        return back()->with('status', 'Checked with Snippe: '.$status.'.');
    }

    public function refund(Request $request, StoreOrder $order)
    {
        abort_unless($order->status === 'completed', 422);
        $data = $request->validate(['note' => 'required|string|max:200']);
        $order->update(['status' => 'refunded', 'refunded_at' => now(), 'refund_note' => $data['note']]);
        AuditLog::record('store.refunded', $order->reference, ['note' => $data['note']]);

        return back()->with('status', 'Marked as refunded: the buyer loses access to it. Send the money back by hand in Snippe or mobile money.');
    }

    public function create()
    {
        return view('admin.store-product', ['p' => new StoreProduct(['type' => 'ebook', 'download_on' => true, 'pro_access' => 'none']), 'stampReady' => PdfStamp::available()]);
    }

    public function edit(StoreProduct $product)
    {
        return view('admin.store-product', ['p' => $product, 'stampReady' => PdfStamp::available()]);
    }

    public function store(Request $request, PrivateFiles $files)
    {
        $product = new StoreProduct;
        $this->save($request, $product, $files);
        AuditLog::record('store.product_added', $product->slug);

        return redirect('/admin/store/products/'.$product->id)->with('status', 'Product saved. It shows in the store once you tick "On sale".');
    }

    public function update(Request $request, StoreProduct $product, PrivateFiles $files)
    {
        $this->save($request, $product, $files);
        AuditLog::record('store.product_updated', $product->slug, ['active' => $product->active, 'price' => $product->price_tzs]);

        return back()->with('status', 'Saved.');
    }

    public function coupon(Request $request)
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:30', 'regex:/^[A-Za-z0-9-]+$/', Rule::unique('store_coupons', 'code')],
            'percent' => ['nullable', 'integer', 'min:1', 'max:100', 'required_without:amount_off'],
            'amount_off' => ['nullable', 'integer', 'min:1', 'required_without:percent'],
            'store_product_id' => ['nullable', 'exists:store_products,id'],
            'max_uses' => ['nullable', 'integer', 'min:1'],
            'expires_at' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:120'],
        ]);
        $data['code'] = strtoupper($data['code']);
        $c = StoreCoupon::create($data);
        AuditLog::record('store.coupon_added', $c->code);

        return back()->with('status', 'Coupon '.$c->code.' added.');
    }

    public function toggleCoupon(StoreCoupon $coupon)
    {
        $coupon->update(['active' => ! $coupon->active]);
        AuditLog::record('store.coupon_'.($coupon->active ? 'on' : 'off'), $coupon->code);

        return back();
    }

    private function save(Request $request, StoreProduct $product, PrivateFiles $files): void
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(StoreProduct::TYPES))],
            'slug' => ['nullable', 'string', 'max:80', 'regex:/^[a-z0-9-]+$/', Rule::unique('store_products', 'slug')->ignore($product->id)],
            'title_sw' => ['required', 'string', 'max:160'],
            'title_en' => ['required', 'string', 'max:160'],
            'summary_sw' => ['nullable', 'string', 'max:300'],
            'summary_en' => ['nullable', 'string', 'max:300'],
            'body_sw' => ['nullable', 'string', 'max:10000'],
            'body_en' => ['nullable', 'string', 'max:10000'],
            'price_tzs' => ['required', 'integer', 'min:0', 'max:10000000'],
            'read_price_tzs' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'pro_access' => ['nullable', Rule::in(array_keys(StoreProduct::PRO_ACCESS))],
            'membership_days' => ['nullable', 'integer', 'min:1', 'max:3660', Rule::requiredIf($request->input('type') === 'membership')],
            'sort' => ['nullable', 'integer', 'min:0', 'max:999'],
            'cover' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:4096'],
            'file' => ['nullable', 'file', $request->input('type') === 'workbook' ? 'mimes:xlsx' : 'mimes:pdf', 'max:61440'],
            'sample' => ['nullable', 'file', 'mimes:pdf', 'max:20480'],
        ]);

        $product->fill(collect($data)->except(['cover', 'file', 'sample', 'slug', 'read_price_tzs'])->all());
        // E-books: reading online is on when ticked (empty price = free); download can be switched off.
        $isEbook = $data['type'] === 'ebook';
        $product->pro_access = $data['pro_access'] ?? 'none';
        $product->read_price_tzs = $isEbook && $request->boolean('read_on') ? (int) ($data['read_price_tzs'] ?? 0) : null;
        $product->download_on = ! $isEbook || $request->boolean('download_on');
        if ($isEbook && $product->read_price_tzs === null && ! $product->download_on) {
            $product->download_on = true;
            session()->flash('error', 'An e-book needs reading online or download (or both). Download was left on.');
        }
        $product->slug = ($data['slug'] ?? null) ?: ($product->slug ?: Str::slug($data['title_en']) ?: 'item-'.Str::lower(Str::random(6)));
        $product->active = $request->boolean('active');
        $product->sort = (int) ($data['sort'] ?? 0);

        if ($request->hasFile('cover')) {
            $name = $product->slug.'-'.Str::lower(Str::random(6)).'.'.$request->file('cover')->extension();
            $request->file('cover')->move(public_path('media/store'), $name);
            $product->cover = 'store/'.$name;
        }
        foreach (['file' => 'file_key', 'sample' => 'sample_key'] as $field => $column) {
            if ($request->hasFile($field)) {
                $f = $request->file($field);
                $ext = $field === 'file' && $data['type'] === 'workbook' ? 'xlsx' : 'pdf';
                $product->{$column} = $files->put('store/'.$product->slug.'/'.Str::lower(Str::random(16)).'.'.$ext, $f->getRealPath(), StoreProduct::MIME[$ext]);
                if ($field === 'file') {
                    $product->file_name = $f->getClientOriginalName();
                    $product->file_size = $f->getSize();
                }
            }
        }
        if ($product->active && in_array($product->type, ['ebook', 'workbook'], true) && ! $product->file_key) {
            $product->active = false;
            session()->flash('error', 'An e-book or workbook needs its file before it can go on sale.');
        }
        $product->save();
    }
}

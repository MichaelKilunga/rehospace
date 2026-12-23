<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * RehoSpace accounts (customers): one record per business owner with every product they use.
 * View: the list and each record. Edit: add a customer, change details, link products, hold an account.
 */
class CustomersController extends Controller
{
    public function index(Request $request)
    {
        $q = trim((string) $request->query('q'));
        $product = (string) $request->query('product');

        $list = Customer::query()
            ->withCount('products')
            ->when($q !== '', function ($w) use ($q) {
                $phone = Phone::normalise($q);
                $w->where(function ($w) use ($q, $phone) {
                    $w->where('name', 'like', "%$q%")->orWhere('business_name', 'like', "%$q%")->orWhere('email', 'like', "%$q%")
                        ->orWhere('phone', 'like', '%'.preg_replace('/\D+/', '', $q).'%');
                    if ($phone) {
                        $w->orWhere('phone', $phone);
                    }
                });
            })
            ->when($product !== '' && isset(CustomerProduct::PRODUCTS[$product]), fn ($w) => $w->whereHas('products', fn ($p) => $p->where('product_key', $product)))
            ->latest('id')
            ->paginate(50)
            ->withQueryString();

        return view('admin.customers', [
            'customers' => $list,
            'counts' => [
                'Accounts' => Customer::count(),
                'Signed in (30 days)' => Customer::where('last_login_at', '>=', now()->subDays(30))->count(),
                'With 2+ products' => Customer::has('products', '>=', 2)->count(),
                'No product linked' => Customer::doesntHave('products')->count(),
            ],
            'byProduct' => CustomerProduct::selectRaw('product_key, count(*) as n')->groupBy('product_key')->pluck('n', 'product_key'),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'phone' => 'required|string|max:20',
            'name' => 'nullable|string|max:120',
            'business_name' => 'nullable|string|max:160',
        ]);
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->with('error', 'That phone number is not valid. Example: 0712 345 678.');
        }
        if ($existing = Customer::where('phone', $phone)->first()) {
            return redirect("/admin/customers/{$existing->id}")->with('status', 'This number already has an account. Here it is.');
        }
        $c = Customer::create(['phone' => $phone, 'name' => ($data['name'] ?? null) ?: null, 'business_name' => ($data['business_name'] ?? null) ?: null, 'source' => 'staff', 'lang' => 'sw']);
        AuditLog::record('customer.added', 'customer '.$c->id);

        return redirect("/admin/customers/{$c->id}")->with('status', 'Account added. The customer signs in with an SMS code to this number.');
    }

    public function show(Customer $customer)
    {
        return view('admin.customer', [
            'c' => $customer,
            'products' => $customer->products()->orderBy('product_key')->get(),
            'log' => AuditLog::where('subject', 'customer '.$customer->id)->latest('id')->limit(20)->get(),
        ]);
    }

    public function update(Request $request, Customer $customer)
    {
        $request->merge(['email' => $request->filled('email') ? mb_strtolower(trim((string) $request->input('email'))) : null]);
        $data = $request->validate([
            'phone' => 'required|string|max:20',
            'name' => 'nullable|string|max:120',
            'business_name' => 'nullable|string|max:160',
            'email' => ['nullable', 'email', 'max:190', Rule::unique('customers', 'email')->ignore($customer->id)],
            'lang' => 'required|in:sw,en',
            'notes' => 'nullable|string|max:5000',
        ]);
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->with('error', 'That phone number is not valid.');
        }
        if ($phone !== $customer->phone && Customer::where('phone', $phone)->exists()) {
            return back()->withInput()->with('error', 'Another account already has that phone number.');
        }
        $before = $customer->only(['phone', 'email']);
        $customer->update(['phone' => $phone] + collect($data)->except('phone')->map(fn ($v) => is_string($v) ? (trim($v) ?: null) : $v)->all() + ['lang' => $data['lang']]);
        AuditLog::record('customer.updated', 'customer '.$customer->id, array_filter(['phone_changed' => $before['phone'] !== $phone, 'email_changed' => $before['email'] !== $customer->email]));

        return back()->with('status', 'Saved.');
    }

    public function block(Customer $customer)
    {
        $customer->update(['blocked' => ! $customer->blocked]);
        if ($customer->blocked) {
            $customer->tokens()->update(['revoked' => true]); // apps lose access at once
        }
        AuditLog::record($customer->blocked ? 'customer.held' : 'customer.released', 'customer '.$customer->id);

        return back()->with('status', $customer->blocked ? 'Account on hold: the customer cannot sign in, and apps signed in with it are signed out.' : 'Account released: the customer can sign in again.');
    }

    /** Staff link a product to the customer. A staff link is never moved by the apps' reports. */
    public function link(Request $request, Customer $customer)
    {
        $data = $this->linkData($request);
        $taken = CustomerProduct::where('product_key', $data['product_key'])->where('external_ref', $data['external_ref'])->first();
        if ($taken && $taken->customer_id !== $customer->id) {
            return back()->withInput()->with('error', 'That '.CustomerProduct::PRODUCTS[$data['product_key']].' account is already linked to another customer (#'.$taken->customer_id.'). Unlink it there first.');
        }
        $row = CustomerProduct::updateOrCreate(
            ['product_key' => $data['product_key'], 'external_ref' => $data['external_ref']],
            $data + ['customer_id' => $customer->id, 'linked_by' => 'staff']
        );
        AuditLog::record('customer.linked', 'customer '.$customer->id, ['product' => $row->product_key, 'ref' => $row->external_ref]);

        return back()->with('status', 'Linked: '.$row->productName().'.');
    }

    public function updateLink(Request $request, Customer $customer, CustomerProduct $link)
    {
        abort_unless($link->customer_id === $customer->id, 404);
        $data = $this->linkData($request, $link);
        $link->update($data + ['linked_by' => 'staff']);
        AuditLog::record('customer.link_changed', 'customer '.$customer->id, ['product' => $link->product_key, 'ref' => $link->external_ref]);

        return back()->with('status', 'Saved: '.$link->productName().'.');
    }

    public function unlink(Customer $customer, CustomerProduct $link)
    {
        abort_unless($link->customer_id === $customer->id, 404);
        AuditLog::record('customer.unlinked', 'customer '.$customer->id, ['product' => $link->product_key, 'ref' => $link->external_ref]);
        $link->delete();

        return back()->with('status', 'Unlinked.');
    }

    private function linkData(Request $request, ?CustomerProduct $link = null): array
    {
        $rules = [
            'label' => 'nullable|string|max:160',
            'plan' => 'nullable|string|max:60',
            'status' => ['required', Rule::in(CustomerProduct::STATUSES)],
            'expires_at' => 'nullable|date',
            'open_url' => 'nullable|url:https|max:255',
        ];
        if (! $link) {
            $rules['product_key'] = ['required', Rule::in(array_keys(CustomerProduct::PRODUCTS))];
            $rules['external_ref'] = 'required|string|max:100';
        }
        $d = $request->validate($rules, ['open_url.url' => 'The "Open" address must start with https://.']);
        $d['expires_at'] = ! empty($d['expires_at']) ? Carbon::parse($d['expires_at'], 'Africa/Dar_es_Salaam')->endOfDay()->utc() : null;
        foreach (['label', 'plan', 'open_url'] as $f) {
            $d[$f] = isset($d[$f]) ? (trim($d[$f]) ?: null) : null;
        }
        if (isset($d['external_ref'])) {
            $d['external_ref'] = trim($d['external_ref']);
        }

        return $d;
    }
}

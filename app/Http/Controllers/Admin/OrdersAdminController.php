<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClientOrder;
use App\Models\ClientPayment;
use App\Models\HubAgent;
use App\Models\Kit;
use App\Models\Lead;
use App\Models\Professional;
use App\Models\Setting;
use App\Services\ClientOrders;
use App\Services\Snippe;
use App\Support\Access;
use App\Support\Phone;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/** Client orders (kits, setup, support, projects) with their payment links, and the kits catalogue. */
class OrdersAdminController extends Controller
{
    public function index(Request $request)
    {
        $status = array_key_exists((string) $request->query('status'), ClientOrder::STATUSES) ? $request->query('status') : null;

        return view('admin.orders', [
            'orders' => ClientOrder::with('agent.subscriber')->when($status, fn ($q) => $q->where('status', $status))->latest('id')->paginate(30)->withQueryString(),
            'counts' => ClientOrder::selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status'), 'status' => $status,
            'on' => Setting::enabled('client_orders'), 'kitsOn' => Setting::enabled('kits'), 'payReady' => app(Snippe::class)->configured(),
            'kits' => Kit::orderBy('sort')->orderBy('id')->get(), 'canEdit' => Access::can('orders', 'edit'),
        ]);
    }

    public function create(Request $request)
    {
        $lead = $request->filled('lead') && Access::can('leads') ? Lead::find((int) $request->query('lead')) : null;
        $o = new ClientOrder(['kind' => 'kit', 'lang' => 'sw', 'status' => 'draft', 'lead_id' => $lead?->id, 'client_name' => $lead?->business ?: $lead?->name,
            'phone' => $lead?->phone, 'hub_agent_id' => $lead?->hub_agent_id]);

        return $this->form($o);
    }

    public function edit(ClientOrder $order)
    {
        return $order->status === 'draft' ? $this->form($order) : redirect('/admin/orders/'.$order->id)->with('error', 'Only a draft can be changed. Use "Back to draft" first.');
    }

    private function form(ClientOrder $o)
    {
        return view('admin.order-form', ['o' => $o, 'kits' => Kit::orderBy('sort')->get(), 'agents' => HubAgent::with('subscriber')->where('status', 'active')->get(),
            'partners' => Professional::where('kind', 'partner')->where('status', 'active')->whereNotNull('agreed_at')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $o = $this->save($request, new ClientOrder(['status' => 'draft', 'pay_token' => Str::random(32), 'created_by' => auth()->id()]));

        return redirect('/admin/orders/'.$o->id)->with('status', 'Saved as a draft. Check it, then send the payment link.');
    }

    public function update(Request $request, ClientOrder $order)
    {
        abort_unless($order->status === 'draft', 422, 'Only a draft can be changed.');
        $this->save($request, $order);

        return redirect('/admin/orders/'.$order->id)->with('status', 'Saved.');
    }

    public function show(ClientOrder $order)
    {
        return view('admin.order', ['o' => $order->load(['agent.subscriber', 'kit', 'partner']), 'payments' => $order->payments()->latest('id')->get(),
            'earnings' => $order->earnings()->get(), 'next' => $order->renewed_by_id ? ClientOrder::find($order->renewed_by_id) : null,
            'on' => Setting::enabled('client_orders'), 'canEdit' => Access::can('orders', 'edit'), 'owner' => Access::isOwner()]);
    }

    /** send | draft | hand | deliver | cancel | refund */
    public function act(Request $request, ClientOrder $order, ClientOrders $orders)
    {
        $data = $request->validate(['do' => 'required|in:send,draft,hand,deliver,cancel,refund', 'note' => 'nullable|required_if:do,hand|string|max:200']);
        $pending = fn () => $order->payments()->where('status', 'pending')->exists();
        try {
            switch ($data['do']) {
                case 'send':
                    if (! Setting::enabled('client_orders')) {
                        return back()->with('error', 'Turn on "Client orders" on the Home page first, or the link will not open.');
                    }

                    return $orders->send($order) ? back()->with('status', 'Sent: the client got the payment link by SMS.')
                        : back()->with('error', 'The SMS did not go out. Copy the link below and send it yourself, or try again.');
                case 'hand':
                    $orders->payByHand($order, $data['note']);

                    return back()->with('status', 'Marked as paid. The client got a receipt SMS.');
                case 'deliver':
                    $orders->deliver($order);

                    return back()->with('status', 'Marked as delivered.');
                case 'refund':
                    abort_unless(Access::isOwner(), 403);

                    return $orders->refund($order) ? back()->with('status', 'Marked as refunded. Send the money back yourself; nothing more is owed to the agent or partner.')
                        : back()->with('error', 'Marked as refunded, but an agent or partner was already paid for this order. Settle that with them.');
                default:   // draft, cancel
                    abort_unless(in_array($order->status, ['draft', 'sent'], true), 422);
                    if ($pending()) {
                        return back()->with('error', 'A payment is still going through. Wait a few minutes, then check it.');
                    }
                    $order->update(['status' => $data['do'] === 'draft' ? 'draft' : 'cancelled']);
                    AuditLog::record('order.'.$data['do'], $order->number());

                    return back()->with('status', $data['do'] === 'draft' ? 'Back to draft: the link is closed until you send it again.' : 'Cancelled: the link no longer works.');
            }
        } catch (\Symfony\Component\HttpKernel\Exception\HttpException $e) {
            throw $e;   // "not allowed" answers pass through
        } catch (RuntimeException) {
            return back()->with('error', 'That cannot be done while the order is "'.(ClientOrder::STATUSES[$order->fresh()->status] ?? '').'".');
        }
    }

    public function check(ClientPayment $payment, ClientOrders $orders)
    {
        return back()->with('status', 'Checked with Snippe: '.$orders->sync($payment).'.');
    }

    public function saveKit(Request $request, ?Kit $kit = null)
    {
        $data = $request->validate(['title_sw' => 'required|string|max:160', 'title_en' => 'required|string|max:160', 'body_sw' => 'nullable|string|max:3000', 'body_en' => 'nullable|string|max:3000',
            'price_tzs' => 'required|integer|min:0|max:100000000', 'stock' => 'nullable|integer|min:0|max:100000', 'sort' => 'nullable|integer|min:0|max:999']);
        $kit = $kit ?? new Kit;
        $kit->fill(['active' => $request->boolean('active'), 'sort' => (int) ($data['sort'] ?? 0)] + $data)->save();
        AuditLog::record('kit.saved', 'kit '.$kit->id);

        return redirect('/admin/orders#kits')->with('status', 'Kit saved.');
    }

    private function save(Request $request, ClientOrder $o): ClientOrder
    {
        $data = $request->validate([
            'kind' => ['required', Rule::in(array_keys(ClientOrder::KINDS))], 'title' => 'required|string|max:160', 'details' => 'nullable|string|max:3000',
            'client_name' => 'required|string|max:120', 'phone' => 'required|string|max:20', 'lang' => 'required|in:sw,en',
            'amount_tzs' => 'required|integer|min:500|max:100000000', 'renew_months' => 'nullable|integer|min:1|max:24',
            'kit_id' => 'nullable|exists:kits,id', 'hub_agent_id' => 'nullable|exists:hub_agents,id', 'lead_id' => 'nullable|exists:leads,id', 'partner_id' => 'nullable|integer', 'note' => 'nullable|string|max:500',
        ]);
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'That phone number is not valid. Example: 0712 345 678.']);
        }
        $data['phone'] = $phone;
        $data['kit_id'] = $data['kind'] === 'kit' ? ($data['kit_id'] ?? null) : null;
        $data['renew_months'] = $data['kind'] === 'support' ? ($data['renew_months'] ?? null) : null;
        // Only a partner who has signed can be given a job; the share of that day stays with the order.
        $partner = ! empty($data['partner_id']) ? Professional::where('kind', 'partner')->where('status', 'active')->whereNotNull('agreed_at')->find($data['partner_id']) : null;
        if (! empty($data['partner_id']) && ! $partner) {
            throw ValidationException::withMessages(['partner_id' => 'That partner is not active or has not signed the agreement.']);
        }
        $data['partner_id'] = $partner?->id;
        $data['partner_percent'] = $partner?->share_percent;
        $o->fill($data)->save();
        AuditLog::record('order.saved', $o->number(), ['amount' => $o->amount_tzs]);

        return $o;
    }
}

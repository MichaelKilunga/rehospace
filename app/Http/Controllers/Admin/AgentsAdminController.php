<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AgentSale;
use App\Models\AuditLog;
use App\Models\ClientOrder;
use App\Models\Earning;
use App\Models\HubAgent;
use App\Models\Lead;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Services\AgentSales;
use App\Services\Sms;
use App\Support\Access;
use App\Support\Phone;
use Illuminate\Http\Request;

/** Company agents: approve, pause, commission rates (owner), clients, earnings and payouts. */
class AgentsAdminController extends Controller
{
    public function index()
    {
        return view('admin.agents', [
            'agents' => HubAgent::with('subscriber')->withCount('leads')->latest('id')->paginate(50),
            'owed' => Earning::where('person_type', 'agent')->where('status', 'owed')->selectRaw('person_id, sum(amount_tzs) as n')->groupBy('person_id')->pluck('n', 'person_id'),
            'applied' => Access::can('leads') ? Lead::where('source', 'agent')->whereIn('status', ['new', 'contacted'])->latest('id')->limit(30)->get() : collect(),
            'on' => Setting::enabled('agents'), 'owner' => Access::isOwner(), 'canEdit' => Access::can('agents', 'edit'),
            'mode' => HubAgent::rate('kit')[0], 'flat' => (float) Setting::get('agents.flat', 0),
            'rates' => collect(self::kinds())->map(fn ($l, $k) => (float) Setting::get('agents.rate.'.$k, 0)),
            'kinds' => self::kinds(), 'appLimit' => AgentSales::limit(), 'customerRate' => HubAgent::customerRate(),
        ]);
    }

    public function show(HubAgent $agent)
    {
        return view('admin.agent', ['a' => $agent->load('subscriber'), 'leads' => $agent->leads()->latest('id')->limit(50)->get(),
            'earnings' => $agent->earnings()->with(['order', 'sale'])->latest('id')->limit(100)->get(),
            'owed' => (int) $agent->earnings()->where('status', 'owed')->sum('amount_tzs'), 'canEdit' => Access::can('agents', 'edit'),
            'sales' => $agent->sales()->with('earning')->latest('id')->limit(100)->get()]);
    }

    /** What an agent can earn on: [key => English name]. */
    private static function kinds(): array
    {
        return array_map(fn ($l) => $l[1], ClientOrder::KINDS) + array_map(fn ($p) => $p[0].' payments', AgentSale::PRODUCTS);
    }

    /** A payment that should not earn (refunded, a mistake). Already paid out amounts stay recorded. */
    public function cancelSale(AgentSale $sale, AgentSales $sales)
    {
        abort_if($sale->reversed_at !== null, 422);

        return $sales->cancel($sale, 'by hand')
            ? back()->with('status', 'Cancelled: this payment no longer earns commission.')
            : back()->with('status', 'Marked as cancelled. No unpaid commission was waiting on it.');
    }

    public function store(Request $request, Sms $sms)
    {
        $data = $request->validate(['name' => 'required|string|max:80', 'phone' => 'required|string|max:20', 'area' => 'nullable|string|max:80', 'lead_id' => 'nullable|exists:leads,id']);
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => 'That phone number is not valid. Example: 0712 345 678.']);
        }
        $s = Subscriber::firstOrCreate(['phone' => $phone], ['name' => $data['name'], 'lang' => 'sw', 'topics' => [], 'sms_ok' => false, 'source' => 'agent', 'confirmed_at' => now()]);
        if (HubAgent::where('subscriber_id', $s->id)->exists()) {
            return back()->withInput()->withErrors(['phone' => 'This number is already an agent.']);
        }
        if (! $s->name) {
            $s->update(['name' => $data['name']]);
        }
        $a = HubAgent::create(['subscriber_id' => $s->id, 'code' => HubAgent::newCode(), 'status' => 'active', 'area' => $data['area'] ?? null]);
        if (! empty($data['lead_id'])) {
            Lead::whereKey($data['lead_id'])->update(['status' => 'won']);
        }
        AuditLog::record('agent.approved', $a->code);
        $site = rtrim((string) config('site.url'), '/');
        $ok = $sms->send($phone, $s->lang === 'en'
            ? "RehoSpace: welcome as our agent! Your code is {$a->code}. Register clients and see your earnings here: $site/agent"
            : "RehoSpace: karibu kuwa wakala wetu! Namba yako ya wakala ni {$a->code}. Sajili wateja na uone mapato yako hapa: $site/sw/agent", 'agent-'.$a->id);

        return redirect('/admin/agents/'.$a->id)->with('status', 'Approved. Code '.$a->code.($ok ? ' was sent by SMS.' : '. The SMS did not go out: tell them yourself.').(Setting::enabled('agents') ? '' : ' Turn on "Agents" on the Home page so their area opens.'));
    }

    /** A customer we already had, brought by this agent: their requests and unpaid orders count as the agent's from now on. */
    public function linkClient(Request $request, HubAgent $agent)
    {
        $data = $request->validate(['phone' => 'required|string|max:20', 'name' => 'nullable|string|max:120']);
        $phone = Phone::international($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => 'That phone number is not valid. Example: 0712 345 678.']);
        }
        if ($phone === $agent->subscriber?->phone) {
            return back()->withInput()->withErrors(['phone' => 'That is this person\'s own number.']);
        }
        $other = Lead::where('phone', $phone)->whereNotNull('hub_agent_id')->where('hub_agent_id', '!=', $agent->id)->with('agent')->latest('id')->first();
        if ($other) {
            return back()->withInput()->withErrors(['phone' => 'This customer already belongs to '.($other->agent?->code ?? 'another agent').'.']);
        }
        $leads = Lead::where('phone', $phone)->whereNull('hub_agent_id')->update(['hub_agent_id' => $agent->id]);
        if (! Lead::where('phone', $phone)->exists()) {
            Lead::create(['source' => 'agent-client', 'name' => $data['name'] ?? null, 'phone' => $phone, 'status' => 'contacted', 'hub_agent_id' => $agent->id, 'message' => 'Existing customer, linked by hand']);
        }
        $orders = ClientOrder::where('phone', $phone)->whereNull('hub_agent_id')->whereIn('status', ['draft', 'sent'])->update(['hub_agent_id' => $agent->id]);
        AuditLog::record('agent.client_linked', $agent->code, ['leads' => $leads, 'orders' => $orders]);

        return back()->with('status', 'Linked to '.$agent->code.'.'.($orders ? " $orders unpaid order(s) now count for them." : ''));
    }

    public function toggle(HubAgent $agent)
    {
        $agent->update(['status' => $agent->status === 'active' ? 'suspended' : 'active']);
        AuditLog::record('agent.'.$agent->status, $agent->code);

        return back()->with('status', $agent->status === 'active' ? 'Active again.' : 'Paused: no new clients or earnings. What they already earned stays.');
    }

    /** The owner sets the commission. Past earnings keep the rate of their day. */
    public function rates(Request $request)
    {
        $rules = ['mode' => 'required|in:flat,per_kind', 'flat' => 'nullable|numeric|min:0|max:90', 'app_limit' => 'nullable|integer|min:0|max:1000', 'customer' => 'nullable|numeric|min:0|max:90', 'cross' => 'nullable|numeric|min:0|max:90'];
        foreach (array_keys(self::kinds()) as $k) {
            $rules['rate.'.$k] = 'nullable|numeric|min:0|max:90';
        }
        $data = $request->validate($rules);
        Setting::put('agents.mode', $data['mode']);
        Setting::put('agents.flat', (string) ($data['flat'] ?? 0));
        Setting::put('agents.customer', (string) ($data['customer'] ?? 0));
        Setting::put('agents.cross', isset($data['cross']) ? (string) $data['cross'] : '');
        Setting::put('agents.app_limit', (string) ($data['app_limit'] ?? 0));
        foreach (array_keys(self::kinds()) as $k) {
            Setting::put('agents.rate.'.$k, (string) ($data['rate'][$k] ?? 0));
        }
        AuditLog::record('agent.rates', null, $data);

        return back()->with('status', 'Commission saved. It applies to orders paid from now on.');
    }

    /** Record that a person was paid everything they are owed now (agents and partners). */
    public function payout(Request $request, string $type, int $id, Sms $sms)
    {
        abort_unless(in_array($type, ['agent', 'partner'], true) && Access::can($type.'s', 'edit'), 403);
        $data = $request->validate(['note' => 'required|string|max:200', 'total' => 'required|integer|min:1']);
        $rows = Earning::where('person_type', $type)->where('person_id', $id)->where('status', 'owed')->get();
        if ((int) $rows->sum('amount_tzs') !== (int) $data['total']) {
            return back()->with('error', 'The amount owed changed while you were on this page. Check the new total and try again.');
        }
        $n = Earning::whereIn('id', $rows->pluck('id'))->where('status', 'owed')->update(['status' => 'paid', 'paid_at' => now(), 'paid_note' => $data['note'], 'paid_by' => auth()->id()]);
        if ($n === 0) {
            return back()->with('error', 'Already recorded.');
        }
        AuditLog::record($type.'.paid_out', "$type $id", ['total' => $data['total'], 'rows' => $n]);

        return back()->with('status', 'Recorded: '.\App\Models\StoreProduct::money((int) $data['total']).' paid out.');
    }
}

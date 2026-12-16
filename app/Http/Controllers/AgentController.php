<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\ClientOrder;
use App\Models\HubAgent;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\Member;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;

/** The company agent's own area (switch "agents"): their code and link, clients they brought, sales and earnings. */
class AgentController extends Controller
{
    /** /a/CODE: remembers the agent for 30 days, so a request from this phone counts as their client. */
    public function link(string $code)
    {
        abort_unless(Setting::enabled('agents'), 404);
        $agent = HubAgent::active($code);
        $res = redirect('/sw/products');

        return $agent ? $res->cookie(HubAgent::COOKIE, $agent->code, 60 * 24 * 30) : $res;
    }

    public function area(Request $request, string $lang)
    {
        abort_unless(Setting::enabled('agents'), 404);
        $sw = $lang === 'sw';
        $m = Member::current($request);
        if (! $m) {
            $request->session()->put('member_intended', ($sw ? '/sw' : '').'/agent');

            return redirect(($sw ? '/sw' : '').'/familia');
        }
        $agent = HubAgent::where('subscriber_id', $m->id)->first();
        $sum = fn (string $status) => $agent ? (int) $agent->earnings()->where('status', $status)->sum('amount_tzs') : 0;
        $body = view('hub.agent', ['sw' => $sw, 'a' => $agent, 'byOwner' => Member::viewedByOwner($request),
            'clients' => $agent ? $agent->leads()->latest('id')->limit(50)->get() : collect(),
            'earnings' => $agent ? $agent->earnings()->with(['order', 'sale'])->latest('id')->limit(50)->get() : collect(),
            'owed' => $sum('owed'), 'paid' => $sum('paid'),
            'sales' => $agent ? ClientOrder::where('hub_agent_id', $agent->id)->whereIn('status', ['paid', 'delivered'])->count() + $agent->sales()->whereNull('reversed_at')->count() : 0,
            'link' => $agent ? rtrim((string) config('site.url'), '/').'/a/'.$agent->code : null])->render();

        return response(SitePage::wrap($lang, 'agent', $sw ? 'Eneo la wakala | RehoSpace' : 'Agent area | RehoSpace', '', $body))
            ->header('Content-Type', 'text/html; charset=utf-8')->header('X-Robots-Tag', 'noindex');
    }

    /** /refer, /sw/alika: a Familia member gets their own link. Open only when the owner has set a reward. */
    public function refer(Request $request, string $lang)
    {
        abort_unless(HubAgent::referralsOpen(), 404);
        $sw = $lang === 'sw';
        $m = Member::current($request);
        if ($m && HubAgent::where('subscriber_id', $m->id)->exists()) {
            return redirect(($sw ? '/sw' : '').'/agent');
        }

        return SitePage::response($lang, $sw ? 'alika' : 'refer', $sw ? 'Alika Mfanyabiashara Mwenzako | RehoSpace' : 'Bring Another Business | RehoSpace',
            $sw ? 'Pata link yako. Mwenzako akinunua mfumo wetu kupitia link hiyo, unapata zawadi.' : 'Get your own link. When another business buys from us through it, you get a reward.',
            view('hub.refer', ['sw' => $sw, 'm' => $m])->render(), ['en' => '/refer', 'sw' => '/sw/alika']);
    }

    public function getLink(Request $request, string $lang)
    {
        abort_unless(HubAgent::referralsOpen(), 404);
        $b = $lang === 'sw' ? '/sw' : '';
        $m = Member::current($request);
        if (! $m) {
            $request->session()->put('member_intended', $lang === 'sw' ? '/sw/alika' : '/refer');

            return redirect($b.'/familia');
        }
        abort_if(Member::viewedByOwner($request), 403);
        $a = HubAgent::firstOrCreate(['subscriber_id' => $m->id], ['code' => HubAgent::newCode(), 'status' => 'active', 'kind' => 'customer']);
        if ($a->wasRecentlyCreated) {
            AuditLog::record('agent.customer_link', $a->code);
        }

        return redirect($b.'/agent');
    }

    /** The agent registers a client they talked to; our team calls them. The first agent to register a number keeps it for 90 days. */
    public function addClient(Request $request, string $lang, Sms $sms)
    {
        abort_unless(Setting::enabled('agents'), 404);
        $sw = $lang === 'sw';
        $m = Member::current($request);
        $agent = $m && ! Member::viewedByOwner($request) ? HubAgent::where('subscriber_id', $m->id)->where('status', 'active')->where('kind', 'agent')->first() : null;
        abort_unless((bool) $agent, 403);
        $data = $request->validate(['name' => 'required|string|max:120', 'business' => 'nullable|string|max:120', 'phone' => 'required|string|max:20', 'need' => 'required|string|max:500']);
        $back = redirect(($sw ? '/sw' : '').'/agent');
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return $back->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        $taken = Lead::where('phone', $phone)->whereNotNull('hub_agent_id')->where('created_at', '>', now()->subDays(90))->first();
        if ($taken) {
            return $back->withInput()->withErrors(['phone' => (int) $taken->hub_agent_id === $agent->id
                ? ($sw ? 'Tayari umemsajili mteja huyu.' : 'You already registered this client.')
                : ($sw ? 'Mteja huyu tayari amesajiliwa. Tuulize kama una swali.' : 'This client is already registered. Ask us if you have a question.')]);
        }
        $lead = Lead::create(['source' => 'agent-client', 'name' => $data['name'], 'business' => $data['business'] ?? null, 'phone' => $phone, 'message' => $data['need'], 'hub_agent_id' => $agent->id]);
        AuditLog::record('agent.client_added', 'lead '.$lead->id, ['agent' => $agent->code]);
        if (Setting::enabled('leads_sms')) {
            $sms->owner('RehoSpace: agent '.$agent->code.' added a client: '.$data['name'].' '.$phone.'. See /admin/leads', 'lead-'.$lead->id);
        }

        return $back->with('status', $sw ? 'Asante! Tutampigia mteja wako. Utaona hapa akilipa.' : 'Thank you! We will call your client. You will see it here when they pay.');
    }
}

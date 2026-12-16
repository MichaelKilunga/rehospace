<?php

namespace App\Http\Controllers;

use App\Models\HubAgent;
use App\Models\Lead;
use App\Models\Setting;
use App\Services\LeadCare;
use App\Services\Sms;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;

/** "Acha namba, tukupigie" on articles and share pages, and the contact form. */
class LeadController extends Controller
{
    /** What a company agent says they can sell (the /agents form). */
    private const SELLS = [
        'systems' => 'business systems',
        'sms' => 'bulk SMS',
        'websites' => 'websites & software',
        'hardware' => 'computers & devices',
        'training' => 'training',
    ];

    public function store(Request $request, Sms $sms, LeadCare $care)
    {
        $sw = $request->input('lang') !== 'en';
        if ($request->filled('website')) {
            return $this->done($request, $sw);
        }

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:120'],
            'business' => ['nullable', 'string', 'max:120'],
            'phone' => ['required', 'string', 'max:20'],
            'product' => ['nullable', 'string', 'max:30'],
            'message' => ['nullable', 'string', 'max:1000'],
            'about' => ['nullable', 'string', 'max:120'],
            'result' => ['nullable', 'string', 'max:1000'],
            'ref' => ['nullable', 'string', 'max:16'],
            'source' => ['nullable', 'in:'.implode(',', Lead::SOURCES)],
            'area' => ['nullable', 'string', 'max:80'],
            'sells' => ['nullable', 'array', 'max:5'],
            'sells.*' => ['in:'.implode(',', array_keys(self::SELLS))],
        ], ['phone.required' => $sw ? 'Andika namba yako ya simu.' : 'Enter your phone number.']);

        // Company-agent applications from /agents: the area and what they can sell go into the message.
        if (($data['source'] ?? null) === 'agent') {
            $data['product'] = 'rehospace';
            $data['business'] = $data['area'] ?? null;
            $sells = array_map(fn ($k) => self::SELLS[$k], array_unique($data['sells'] ?? []));
            $data['message'] = trim(($sells ? 'Can sell: '.implode(', ', $sells).".\n" : '').($data['message'] ?? '')) ?: null;
        }

        if (! empty($data['about'])) {
            $data['message'] = trim('About: '.$data['about'].".\n".($data['message'] ?? ''));
        }

        if (! empty($data['result'])) {
            $data['message'] = trim(($data['message'] ?? '')."\n\nTheir result:\n".$data['result']);
        }

        $phone = Phone::international($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678. Nje ya Tanzania, anza na namba ya nchi, mfano +254.' : 'That phone number is not valid. Example: 0712 345 678. Outside Tanzania, start with the country code, for example +254.'])->withFragment('lead');
        }

        $ref = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', (string) ($data['ref'] ?? '')), 0, 16)) ?: (string) $request->cookie(GoController::COOKIE) ?: null;
        $lead = Lead::create([
            'source' => $data['source'] ?? 'blog',
            'name' => $data['name'] ?? null,
            'business' => $data['business'] ?? null,
            'phone' => $phone,
            'product' => $data['product'] ?? null,
            'message' => $data['message'] ?? null,
            'ref' => $ref,
            'lang' => $sw ? 'sw' : 'en',
            // Came through an agent's link (/a/CODE): the client is theirs.
            'hub_agent_id' => ($data['source'] ?? null) !== 'agent' && Setting::enabled('agents') ? HubAgent::active($request->cookie(HubAgent::COOKIE))?->id : null,
        ]);

        if (Setting::enabled('leads_sms')) {
            $line = "New lead ({$lead->source}".($ref ? " $ref" : '')."): ".trim(($lead->name ?? '').' '.($lead->business ?? ''))." $phone".($lead->product ? " - {$lead->product}" : '');
            dispatch(fn () => $sms->owner($line, 'lead-'.$lead->id))->afterResponse();
        }

        $care->plan($lead);
        dispatch(fn () => $care->reply($lead))->afterResponse();

        return $this->done($request, $sw, $lead->country !== 'TZ');
    }

    /** The stop link in follow-up SMS: a page first, so opening a preview stops nothing. */
    public function stopForm(string $code)
    {
        abort_unless((bool) $lead = Lead::byStopCode($code), 404);
        $sw = $lead->lang !== 'en';

        return response(SitePage::wrap($sw ? 'sw' : 'en', 'x', $sw ? 'Acha ujumbe | RehoSpace' : 'Stop messages | RehoSpace', '',
            view('hub.lead-stop', ['sw' => $sw, 'code' => $code, 'done' => Lead::stopped($lead->phone)])->render()))
            ->header('Content-Type', 'text/html; charset=utf-8')->header('X-Robots-Tag', 'noindex');
    }

    public function stop(string $code)
    {
        abort_unless((bool) $lead = Lead::byStopCode($code), 404);
        Lead::stopSms($lead->phone);

        return redirect('/x/'.$code);
    }

    private function done(Request $request, bool $sw, bool $abroad = false)
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => true]);
        }

        // The agents page is plain HTML: it shows its thank-you note from ?sent=1.
        if ($request->input('source') === 'agent') {
            return redirect(($sw ? '/sw/agents' : '/agents').'?sent=1#lead');
        }

        return back()->with('lead_ok', $abroad
            ? ($sw ? 'Asante! Tutakuandikia WhatsApp hivi karibuni.' : 'Thank you! We will write to you on WhatsApp soon.')
            : ($sw ? 'Asante! Tutakupigia hivi karibuni.' : 'Thank you! We will call you soon.'))->withFragment('lead');
    }
}

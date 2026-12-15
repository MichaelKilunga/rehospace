<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\ClientOrder;
use App\Models\Professional;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\Access;
use Illuminate\Http\Request;

/** Partners and talent: applications, the share (owner), the agreement text (owner), pausing, jobs and payouts. */
class PartnersAdminController extends Controller
{
    public function index(Request $request)
    {
        $kind = $request->query('kind') === 'talent' ? 'talent' : 'partner';

        return view('admin.partners', ['kind' => $kind, 'people' => Professional::where('kind', $kind)->orderByRaw("status = 'applied' desc")->latest('id')->paginate(40)->withQueryString(),
            'on' => Setting::enabled($kind === 'partner' ? 'partners' : 'talent'), 'owner' => Access::isOwner(), 'ready' => Professional::agreementReady(),
            'sw' => Professional::agreementTemplate('sw'), 'en' => Professional::agreementTemplate('en')]);
    }

    public function show(Professional $person)
    {
        return view('admin.partner', ['p' => $person->load('subscriber'), 'canEdit' => Access::can('partners', 'edit'), 'owner' => Access::isOwner(),
            'earnings' => $person->earnings()->with('order')->latest('id')->limit(100)->get(), 'owed' => (int) $person->earnings()->where('status', 'owed')->sum('amount_tzs'),
            'jobs' => $person->kind === 'partner' ? ClientOrder::where('partner_id', $person->id)->latest('id')->limit(50)->get() : collect()]);
    }

    /** approve | decline | pause | resume. Approving a partner sets their share, so only the owner does it. */
    public function act(Request $request, Professional $person, Sms $sms)
    {
        $data = $request->validate(['do' => 'required|in:approve,decline,pause,resume', 'share' => 'nullable|numeric|min:1|max:100', 'note' => 'nullable|string|max:500']);
        $partner = $person->kind === 'partner';
        $en = $person->subscriber->lang === 'en';
        $site = rtrim((string) config('site.url'), '/').($en ? '' : '/sw');
        $text = null;
        switch ($data['do']) {
            case 'approve':
                abort_if($partner && ! Access::isOwner(), 403);
                if ($partner && empty($data['share'])) {
                    return back()->with('error', 'Set the share this partner gets from each job.');
                }
                // A new share needs a new signature; what was signed before stays in the audit log.
                if ($partner && $person->agreed_at) {
                    AuditLog::record('partner.agreement_replaced', 'professional '.$person->id, ['agreed_at' => $person->agreed_at->toIso8601String(), 'sha256' => $person->agreement_hash, 'text' => $person->agreement_text]);
                }
                $person->update($partner ? ['status' => 'approved', 'share_percent' => $data['share'], 'agreed_at' => null] : ['status' => 'active']);
                $text = $partner
                    ? ($en ? "RehoSpace: {$person->name}, you are approved as a partner. Read the agreement and accept it here: $site/partners/me" : "RehoSpace: hongera {$person->name}, umekubaliwa kuwa mshirika. Soma makubaliano na uyakubali hapa: $site/partners/me")
                    : ($en ? "RehoSpace: {$person->name}, your talent profile is approved. See or change it here: $site/talent/me" : "RehoSpace: {$person->name}, wasifu wako umekubaliwa. Uone au uubadilishe hapa: $site/talent/me");
                break;
            case 'decline':
                abort_unless(in_array($person->status, ['applied', 'approved'], true), 422);
                $person->update(['status' => 'declined']);
                $text = $en ? "RehoSpace: thank you {$person->name} for applying. We cannot take you on this time." : "RehoSpace: asante {$person->name} kwa kuomba. Kwa sasa hatukuweza kukuchukua.";
                break;
            case 'pause':
                abort_unless($person->status === 'active', 422);
                $person->update(['status' => 'paused']);
                break;
            case 'resume':
                abort_unless($person->status === 'paused', 422);
                $person->update(['status' => $partner && ! $person->agreed_at ? 'approved' : 'active']);
                break;
        }
        if (array_key_exists('note', $data) && $data['note'] !== null) {
            $person->update(['note' => $data['note']]);
        }
        AuditLog::record($person->kind.'.'.$data['do'], 'professional '.$person->id, $partner && $data['do'] === 'approve' ? ['share' => $data['share']] : []);
        $sent = $text ? $sms->send($person->subscriber->phone, $text, 'prof-'.$data['do'].'-'.$person->id.'-'.now()->timestamp) : null;

        return back()->with('status', ['approve' => 'Approved.', 'decline' => 'Declined.', 'pause' => 'Paused: hidden from the website, no new jobs.', 'resume' => 'Active again.'][$data['do']]
            .($sent === null ? '' : ($sent ? ' They got an SMS.' : ' The SMS did not go out: tell them yourself.')));
    }

    public function agreement(Request $request)
    {
        $data = $request->validate(['sw' => 'required|string|max:30000', 'en' => 'required|string|max:30000']);
        foreach (['sw', 'en'] as $l) {
            foreach (['{NAME}', '{PHONE}', '{SHARE}'] as $word) {
                if (! str_contains($data[$l], $word)) {
                    return back()->withInput()->with('error', "The $l text must keep $word: it is filled in for each partner.");
                }
            }
            Setting::put('partners.agreement_'.$l, str_replace("\r\n", "\n", $data[$l]));
        }
        Setting::put('partners.agreement_ready', $request->boolean('ready') ? '1' : '0');
        AuditLog::record('partner.agreement_saved', null, ['ready' => $request->boolean('ready')]);

        return back()->with('status', $request->boolean('ready') ? 'Saved. Approved partners can sign it now.' : 'Saved as a draft. Partners cannot sign until you tick the approval box.');
    }

    public function signed(Professional $person)
    {
        abort_unless($person->agreement_text !== null, 404);

        return response()->view('hub.agreement', ['p' => $person]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Professional;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\Member;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * RehoSpace Partners and talent (switches "partners" and "talent"): public lists and profiles, the person's
 * own profile, and the partner agreement accepted with a code sent to their phone.
 */
class ProfessionalController extends Controller
{
    public function index(string $lang, string $kind)
    {
        $this->guard($kind);
        $sw = $lang === 'sw';
        $partner = $kind === 'partner';
        $people = Professional::shown($kind)->latest('id')->limit(100)->get();

        return $this->page($lang, $this->path($kind), match (true) {
            $partner => $sw ? 'Washirika wa RehoSpace | Wataalamu Waliothibitishwa' : 'RehoSpace Partners | Verified Professionals',
            default => $sw ? 'Ajiri Vijana Wenye Ujuzi wa Teknolojia | RehoSpace' : 'Hire Young Tech Talent | RehoSpace',
        }, match (true) {
            $partner => $sw ? 'Wataalamu wa software wanaofanya kazi chini ya jina la RehoSpace. Kazi inakaguliwa na mteja anailipa RehoSpace.' : 'Software professionals working under the RehoSpace name. We review the work and the client pays RehoSpace.',
            default => $sw ? 'Vijana waliojifunza programming na mifumo kwa vitendo. Tuambie unamtafuta nani, tutakuunganisha.' : 'Young people trained in programming and systems by doing real work. Tell us who you need and we will connect you.',
        }, view('hub.professionals', ['sw' => $sw, 'kind' => $kind, 'people' => $people])->render());
    }

    public function show(string $lang, string $slug)
    {
        $this->guard('partner');
        $p = Professional::shown('partner')->where('slug', $slug)->firstOrFail();
        $sw = $lang === 'sw';

        return $this->page($lang, 'partners/'.$p->slug, $p->name.' | '.($sw ? 'Mshirika wa RehoSpace' : 'RehoSpace Partner'), $p->headline, view('hub.professional', ['sw' => $sw, 'p' => $p])->render());
    }

    /** The person's own page: apply, change the profile, show or hide it, sign the agreement. */
    public function mine(Request $request, string $lang, string $kind)
    {
        $this->guard($kind);
        $sw = $lang === 'sw';
        $m = Member::current($request);
        if (! $m) {
            $request->session()->put('member_intended', $this->base($lang).'/'.$this->path($kind).'/me');

            return redirect($this->base($lang).'/familia');
        }
        $p = Professional::where('subscriber_id', $m->id)->where('kind', $kind)->first();
        $sign = $p && $kind === 'partner' && $p->status === 'approved' && Professional::agreementReady();

        return $this->page($lang, $this->path($kind).'/me', $sw ? 'Wasifu wangu | RehoSpace' : 'My profile | RehoSpace', '', view('hub.professional-me', [
            'sw' => $sw, 'kind' => $kind, 'p' => $p, 'm' => $m, 'byOwner' => Member::viewedByOwner($request), 'url' => $this->base($lang).'/'.$this->path($kind).'/me',
            'agreement' => $sign ? $p->agreement($lang) : null, 'codeSent' => $sign && Cache::has($this->codeKey($p)),
            'earnings' => $p && $kind === 'partner' ? $p->earnings()->with('order')->latest('id')->limit(50)->get() : collect(),
        ])->render())->header('X-Robots-Tag', 'noindex');
    }

    public function save(Request $request, string $lang, string $kind, Sms $sms)
    {
        [$m, $p] = $this->self($request, $kind);
        abort_if($p && $p->status === 'declined', 403);
        $data = $request->validate(['name' => 'required|string|max:80', 'headline' => 'required|string|max:120', 'skills' => 'required|string|max:300', 'city' => 'nullable|string|max:60',
            'about' => 'nullable|string|max:2000', 'portfolio_url' => 'nullable|url:http,https|max:300', 'references' => 'nullable|string|max:1000']);
        $ok = $request->boolean('public_ok');
        $new = ! $p;
        $p ??= new Professional(['subscriber_id' => $m->id, 'kind' => $kind, 'status' => 'applied', 'slug' => (Str::limit(Str::slug($data['name']) ?: 'reho', 60, '')).'-'.Str::lower(Str::random(5))]);
        // The signed name stays as it was signed.
        $p->fill($p->agreed_at ? collect($data)->except('name')->all() : $data);
        $p->fill(['public_ok' => $ok, 'consent_at' => $ok ? ($p->consent_at ?? now()) : null])->save();
        AuditLog::record($kind.($new ? '.applied' : '.profile_saved'), 'professional '.$p->id);
        if ($new) {
            $sms->owner("RehoSpace: new $kind application from {$p->name} ({$p->headline}). See /admin/partners/{$p->id}", 'prof-'.$p->id);
        }
        $sw = $lang === 'sw';

        return redirect($this->base($lang).'/'.$this->path($kind).'/me')->with('status', $new
            ? ($sw ? 'Asante! Tumepokea ombi lako. Tutalipitia na kukupigia.' : 'Thank you! We have your application. We will review it and call you.')
            : ($sw ? 'Imehifadhiwa.' : 'Saved.'));
    }

    /** Sends the signing code to the partner's own number. */
    public function code(Request $request, string $lang, Sms $sms)
    {
        [, $p] = $this->self($request, 'partner');
        abort_unless($p && $p->status === 'approved' && Professional::agreementReady(), 403);
        $sw = $lang === 'sw';
        $back = redirect($this->base($lang).'/partners/me#sign');
        if (RateLimiter::tooManyAttempts('partner-code:'.$p->id, 3)) {
            return $back->with('error', $sw ? 'Umeomba code mara nyingi. Subiri saa moja.' : 'Too many codes. Wait an hour.');
        }
        RateLimiter::hit('partner-code:'.$p->id, 3600);
        $code = (string) random_int(100000, 999999);
        // The code only fits the exact text they were shown.
        Cache::put($this->codeKey($p), ['hash' => $this->hash($code), 'text' => hash('sha256', $p->agreement($lang)), 'lang' => $lang], now()->addMinutes(15));
        $ok = $sms->send($p->subscriber->phone, $sw ? "RehoSpace: code ya kukubali makubaliano ya ushirika ni $code. Inatumika dakika 15. Usimpe mtu yeyote."
            : "RehoSpace: your code to accept the partnership agreement is $code. Valid for 15 minutes. Do not share it.", 'partner-code-'.$p->id.'-'.now()->timestamp);

        return $ok ? $back->with('status', $sw ? 'Tumekutumia code kwa SMS.' : 'We sent you a code by SMS.') : $back->with('error', $sw ? 'SMS haikutumwa. Jaribu tena.' : 'The SMS was not sent. Try again.');
    }

    public function sign(Request $request, string $lang, Sms $sms)
    {
        [, $p] = $this->self($request, 'partner');
        abort_unless($p && $p->status === 'approved' && Professional::agreementReady(), 403);
        $sw = $lang === 'sw';
        $back = redirect($this->base($lang).'/partners/me#sign');
        $request->validate(['code' => 'required|string|max:12', 'accept' => 'accepted'], $sw ? ['accept.accepted' => 'Weka tiki kuthibitisha kuwa umesoma na kukubali.'] : []);
        $tries = 'partner-sign:'.$p->id;
        if (RateLimiter::tooManyAttempts($tries, 5)) {
            return $back->with('error', $sw ? 'Umekosea mara nyingi. Subiri dakika 15.' : 'Too many wrong tries. Wait 15 minutes.');
        }
        $entry = Cache::get($this->codeKey($p));
        if (! $entry || ! hash_equals($entry['hash'], $this->hash(preg_replace('/\D+/', '', (string) $request->input('code'))))) {
            RateLimiter::hit($tries, 900);

            return $back->with('error', $sw ? 'Code si sahihi au muda wake umeisha.' : 'The code is wrong or has expired.');
        }
        $text = $p->agreement($lang);
        Cache::forget($this->codeKey($p));
        if (! hash_equals($entry['text'], hash('sha256', $text))) {
            return $back->with('error', $sw ? 'Makubaliano yamebadilika tangu upate code. Yasome tena, kisha uombe code mpya.' : 'The agreement changed after you got the code. Read it again, then ask for a new code.');
        }
        $p->update(['status' => 'active', 'agreement_text' => $text, 'agreement_lang' => $lang, 'agreement_hash' => hash('sha256', $text), 'agreed_at' => now()]);
        AuditLog::record('partner.agreed', 'professional '.$p->id, ['sha256' => $p->agreement_hash, 'share' => $p->share_percent]);
        $sms->owner("RehoSpace: {$p->name} accepted the partner agreement ({$p->share_percent}%). See /admin/partners/{$p->id}", 'partner-agreed-'.$p->id.'-'.now()->timestamp);

        return redirect($this->base($lang).'/partners/me')->with('status', $sw ? 'Karibu! Sasa wewe ni mshirika wa RehoSpace.' : 'Welcome! You are now a RehoSpace Partner.');
    }

    /** Their signed copy, to read, print or save. */
    public function signed(Request $request)
    {
        $m = Member::current($request);
        abort_unless(Setting::enabled('partners') && $m, 404);
        $p = Professional::where('subscriber_id', $m->id)->where('kind', 'partner')->whereNotNull('agreed_at')->firstOrFail();

        return response()->view('hub.agreement', ['p' => $p])->header('X-Robots-Tag', 'noindex')->header('Cache-Control', 'no-store');
    }

    private function self(Request $request, string $kind): array
    {
        $this->guard($kind);
        $m = Member::current($request);
        abort_if(! $m || Member::viewedByOwner($request), 403);

        return [$m, Professional::where('subscriber_id', $m->id)->where('kind', $kind)->first()];
    }

    private function guard(string $kind): void
    {
        abort_unless(Setting::enabled($kind === 'partner' ? 'partners' : 'talent'), 404);
    }

    private function path(string $kind): string
    {
        return $kind === 'partner' ? 'partners' : 'talent';
    }

    private function base(string $lang): string
    {
        return $lang === 'sw' ? '/sw' : '';
    }

    private function codeKey(Professional $p): string
    {
        return 'partner-sign-code:'.$p->id;
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body))->header('Content-Type', 'text/html; charset=utf-8');
    }
}

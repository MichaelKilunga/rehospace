<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Services\FamiliaMail;
use App\Services\Sms;
use App\Support\Member;
use App\Support\OneSignIn;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;

/**
 * Familia ya RehoSpace, public side: join (with a learner variant for the Careers page) and stop.
 * Both are confirmed by a 6-digit SMS code; nothing is saved until the code is right, so a
 * stranger cannot sign up or change someone else's number. Only a keyed hash of each code is kept.
 * Limits: per IP (route throttle), per phone (3 codes an hour) and for everyone together (hub.subscribers.codes_per_hour).
 */
class JoinController extends Controller
{
    private const MINUTES = 10;

    private const MAX_TRIES = 5;

    /** The header's "Ingia / Sign in" button: a signed-in member sees their library; others can sign in, join, or stop. */
    public function familia(Request $request, string $lang)
    {
        $this->guard('signin');
        $sw = $lang === 'sw';
        if ($member = Member::current($request)) {
            return $this->page($lang, 'familia', $sw ? 'Akaunti yangu | RehoSpace' : 'My account | RehoSpace', $sw ? 'Maktaba na malipo yako.' : 'Your library and payments.',
                view('hub.member', ['sw' => $sw, 'm' => $member, 'library' => \App\Http\Controllers\StoreController::library($member),
                    'orders' => $member->orders()->with('product')->latest('id')->limit(20)->get(), 'byOwner' => Member::viewedByOwner($request)])->render());
        }

        return $this->page($lang, 'familia', $sw ? 'Ingia au Jiunge | Familia ya RehoSpace' : 'Sign In or Join | The RehoSpace Family',
            $sw ? 'Jiunge na Familia ya RehoSpace upate habari, ofa na mafunzo kwa SMS, au acha kupokea ujumbe.' : 'Join the RehoSpace Family for news, offers and learning by SMS, or stop your messages.',
            view('hub.familia', ['sw' => $sw, 'joinOn' => Setting::enabled('subscribers')])->render());
    }

    public function signin(Request $request, string $lang, Sms $sms)
    {
        $this->guard('signin');
        $sw = $lang === 'sw';
        $data = $request->validate(['phone' => 'required|string|max:20'], $sw ? ['phone.required' => 'Andika namba yako ya simu.'] : []);
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        if ($error = $this->sendCode($sms, 'signin', $phone, $lang)) {
            return back()->withInput()->withErrors(['phone' => $error]);
        }
        $request->session()->put('familia', ['purpose' => 'signin', 'phone' => $phone, 'lang' => $lang, 'until' => now()->addMinutes(self::MINUTES)->timestamp, 'tries' => 0]);

        return redirect($this->base($lang).'/familia/signin/confirm');
    }

    public function signinConfirmForm(Request $request, string $lang)
    {
        return $this->codePage($request, $lang, 'signin');
    }

    /** The phone is the account: the first sign-in makes one (not on the SMS list unless they join). */
    public function signinConfirm(Request $request, string $lang)
    {
        $this->guard('signin');
        $flow = $this->flow($request, 'signin');
        if (! $flow) {
            return redirect($this->base($lang).'/familia');
        }
        if ($fail = $this->checkCode($request, $flow)) {
            return $fail;
        }
        $member = Subscriber::firstOrCreate(['phone' => $flow['phone']], [
            'lang' => $lang, 'topics' => [], 'sms_ok' => false, 'source' => 'store',
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);
        $member->confirmed_at ??= now();
        $member->last_login_at = now();
        $member->save();
        $request->session()->forget('familia');
        Member::signIn($request, $member);
        OneSignIn::alsoAccount($request, $member, $lang);
        AuditLog::record('member.signed_in', 'subscriber '.$member->id);

        return redirect($request->session()->pull('member_intended', $this->base($lang).'/familia'));
    }

    public function signout(Request $request, string $lang)
    {
        $byOwner = Member::viewedByOwner($request);
        Member::forget($request);
        if ($byOwner) {
            AuditLog::record('member.view_as_stopped');

            return redirect('/admin/subscribers?status=all');
        }
        OneSignIn::signOutBoth($request); // one sign-in for Familia and the RehoSpace account
        $request->session()->regenerate();

        return redirect($this->base($lang).'/familia');
    }

    public function form(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $learner = $request->boolean('learner');
        $ref = $this->ref($request->query('ref'));
        $body = view('hub.join', compact('sw', 'learner', 'ref', 'lang'))->render();

        return $this->page($lang, 'join',
            $learner ? ($sw ? 'Jifunze na RehoSpace | Jiunge kama Mwanafunzi' : 'Learn with RehoSpace | Join as a Learner')
                : ($sw ? 'Jiunge na Familia ya RehoSpace' : 'Join the RehoSpace Family'),
            $sw ? 'Pata habari, ofa na mafunzo ya RehoSpace kwa SMS. Chagua unachotaka kusikia, na uache wakati wowote.'
                : 'Get RehoSpace news, offers and learning by SMS. Choose what you want to hear about, and stop any time.',
            $body);
    }

    public function store(Request $request, string $lang, Sms $sms)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $base = $this->base($lang);
        if ($request->filled('website')) {
            return redirect("$base/join/confirm"); // bots: looks like it worked, nothing is sent
        }

        $learner = $request->boolean('learner');
        $p = Subscriber::PROFILE;
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'phone' => ['required', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:190'],
            'topics' => [$learner ? 'nullable' : 'required', 'array'],
            'topics.*' => [Rule::in(array_keys(Subscriber::TOPICS))],
            'ref' => ['nullable', 'string', 'max:16'],
            'level' => [$learner ? 'required' : 'nullable', Rule::in(array_keys($p['level']))],
            'interests' => ['nullable', 'array'],
            'interests.*' => [Rule::in(array_keys($p['interests']))],
            'situation' => [$learner ? 'required' : 'nullable', Rule::in(array_keys($p['situation']))],
            'mode' => ['nullable', Rule::in(array_keys($p['mode']))],
            'school' => ['nullable', 'string', 'max:120'],
        ], $sw ? [
            'name.required' => 'Andika jina lako.',
            'phone.required' => 'Andika namba yako ya simu.',
            'topics.required' => 'Chagua angalau jambo moja unalotaka kusikia.',
            'email.email' => 'Barua pepe si sahihi.',
            'level.required' => 'Chagua kiwango chako.',
            'situation.required' => 'Chagua hali yako kwa sasa.',
        ] : [
            'topics.required' => 'Choose at least one thing you want to hear about.',
        ]);

        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }

        $topics = array_values(array_unique($data['topics'] ?? []));
        if ($learner && ! in_array('training', $topics, true)) {
            $topics[] = 'training';
        }
        $profile = $learner ? array_filter([
            'level' => $data['level'] ?? null,
            'interests' => array_values(array_unique($data['interests'] ?? [])) ?: null,
            'situation' => $data['situation'] ?? null,
            'mode' => $data['mode'] ?? null,
            'school' => trim((string) ($data['school'] ?? '')) ?: null,
        ]) : null;

        $payload = [
            'name' => trim($data['name']), 'email' => ! empty($data['email']) ? mb_strtolower(trim($data['email'])) : null,
            'topics' => $topics, 'profile' => $profile, 'learner' => $learner, 'ref' => $this->ref($data['ref'] ?? null),
        ];

        if ($error = $this->sendCode($sms, 'join', $phone, $lang)) {
            return back()->withInput()->withErrors(['phone' => $error]);
        }
        $request->session()->put('familia', ['purpose' => 'join', 'phone' => $phone, 'lang' => $lang, 'data' => $payload, 'until' => now()->addMinutes(self::MINUTES)->timestamp, 'tries' => 0]);

        return redirect("$base/join/confirm");
    }

    public function confirmForm(Request $request, string $lang)
    {
        return $this->codePage($request, $lang, 'join');
    }

    public function confirm(Request $request, string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $flow = $this->flow($request, 'join');
        if (! $flow) {
            return redirect($this->base($lang).'/join');
        }
        if ($fail = $this->checkCode($request, $flow)) {
            return $fail;
        }

        $d = $flow['data'];
        $sub = Subscriber::firstOrNew(['phone' => $flow['phone']]);
        $wasActive = $sub->exists && $sub->isActive();
        // A new or unconfirmed address gets a confirm link (hub:send-messages); one already confirmed stays on.
        $askEmail = $d['email'] && (! $sub->email_ok || $d['email'] !== $sub->email);
        if ($askEmail) {
            $sub->fill(['email_ok' => false, 'email_confirmed_at' => null, 'email_confirm_sent_at' => null, 'email_bounced_at' => null]);
        }
        $sub->fill([
            'name' => $d['name'],
            'email' => $d['email'] ?? $sub->email,
            'lang' => $flow['lang'],
            // Learners add training to what they already get; a full sign-up replaces the choice.
            'topics' => $d['learner'] && $sub->exists ? array_values(array_unique(array_merge($sub->topics ?? [], $d['topics']))) : $d['topics'],
            'sms_ok' => true,
            'unsubscribed_at' => null,
            'ip_hash' => hash('sha256', $request->ip().config('app.key')),
        ]);
        if ($d['learner']) {
            $sub->source = 'learner';
            $sub->profile = $d['profile'];
        }
        $sub->ref ??= $d['ref'];
        $sub->confirmed_at ??= now();
        $sub->save();
        $request->session()->forget('familia');
        AuditLog::record($wasActive ? 'subscriber.updated' : 'subscriber.joined', 'subscriber '.$sub->id, ['source' => $sub->source, 'ref' => $sub->ref]);

        $mailNote = ! $askEmail || ! FamiliaMail::enabled() ? '' : ($sw
            ? ' Pia tunakutumia kiungo kwenye barua pepe yako. Kifungue uanze kupokea habari kwa barua pepe; usipokiona, angalia kwenye Spam.'
            : ' We are also sending a link to your email. Open it to start getting news by email; if you do not see it, check your Spam folder.');

        return $this->done($lang, $sw ? 'Karibu kwenye Familia ya RehoSpace!' : 'Welcome to the RehoSpace Family!',
            ($sw ? 'Umethibitishwa. Utapokea SMS kuhusu mambo uliyochagua tu. Kuacha wakati wowote: rehospace.com/acha.'
                : 'You are confirmed. You will only get SMS about the things you chose. To stop at any time: rehospace.com/stop.').$mailNote);
    }

    public function resend(Request $request, string $lang, Sms $sms)
    {
        $flow = $request->session()->get('familia');
        $this->guard(is_array($flow) ? (string) ($flow['purpose'] ?? 'join') : 'join');
        if (! is_array($flow) || ! in_array($flow['purpose'] ?? null, ['join', 'stop', 'signin'], true)) {
            return redirect($this->base($lang).'/join');
        }
        $path = $this->base($lang).'/'.$this->purposePath($flow['purpose']).'/confirm';
        $known = $flow['purpose'] !== 'stop' || Subscriber::active()->where('phone', $flow['phone'])->exists();
        if ($known && ($error = $this->sendCode($sms, $flow['purpose'], $flow['phone'], $lang))) {
            return redirect($path)->with('error', $error);
        }
        $flow['until'] = now()->addMinutes(self::MINUTES)->timestamp;
        $flow['tries'] = 0;
        $request->session()->put('familia', $flow);

        return redirect($path)->with('status', $lang === 'sw' ? 'Tumetuma code mpya.' : 'We sent a new code.');
    }

    public function stopForm(string $lang)
    {
        $this->guardStop();
        $sw = $lang === 'sw';
        $body = view('hub.join-stop', compact('sw', 'lang'))->render();

        return $this->page($lang, 'stop', $sw ? 'Acha kupokea ujumbe wa RehoSpace' : 'Stop RehoSpace messages',
            $sw ? 'Acha kupokea SMS za Familia ya RehoSpace.' : 'Stop getting SMS from the RehoSpace Family.', $body);
    }

    public function stop(Request $request, string $lang, Sms $sms)
    {
        $this->guardStop();
        $sw = $lang === 'sw';
        $data = $request->validate(['phone' => 'required|string|max:20'], $sw ? ['phone.required' => 'Andika namba yako ya simu.'] : []);
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        // Same answer whether or not the number is a member; only members get an SMS.
        if (Subscriber::active()->where('phone', $phone)->exists() && ($error = $this->sendCode($sms, 'stop', $phone, $lang))) {
            return back()->withInput()->withErrors(['phone' => $error]);
        }
        $request->session()->put('familia', ['purpose' => 'stop', 'phone' => $phone, 'lang' => $lang, 'until' => now()->addMinutes(self::MINUTES)->timestamp, 'tries' => 0]);

        return redirect($this->base($lang).'/stop/confirm');
    }

    public function stopConfirmForm(Request $request, string $lang)
    {
        $this->guardStop();

        return $this->codePage($request, $lang, 'stop');
    }

    public function stopConfirm(Request $request, string $lang)
    {
        $this->guardStop();
        $sw = $lang === 'sw';
        $flow = $this->flow($request, 'stop');
        if (! $flow) {
            return redirect($this->base($lang).'/stop');
        }
        if ($fail = $this->checkCode($request, $flow)) {
            return $fail;
        }
        $sub = Subscriber::where('phone', $flow['phone'])->first();
        $sub?->update(['unsubscribed_at' => now(), 'email_ok' => false, 'email_confirm_sent_at' => $sub->email_confirm_sent_at ?? now()]);
        $request->session()->forget('familia');
        AuditLog::record('subscriber.stopped', $sub ? 'subscriber '.$sub->id : null, ['by' => 'sms_code']);

        return $this->done($lang, $sw ? 'Umeondolewa' : 'You are unsubscribed',
            $sw ? 'Hutapokea tena SMS wala barua pepe za Familia ya RehoSpace. Ukitaka kurudi, jiunge tena wakati wowote.'
                : 'You will not get RehoSpace Family SMS or emails again. You are welcome to join again at any time.');
    }

    /** Sends a code; returns an error message for the visitor, or null when it went out (or was skipped quietly). */
    private function sendCode(Sms $sms, string $purpose, string $phone, string $lang): ?string
    {
        $sw = $lang === 'sw';
        $perPhone = 'familia-phone:'.$phone;
        if (RateLimiter::tooManyAttempts($perPhone, 3)) {
            return $sw ? 'Umeomba code mara nyingi. Subiri saa moja kisha ujaribu tena.' : 'Too many codes for this number. Wait an hour and try again.';
        }
        if (RateLimiter::tooManyAttempts('familia-sms-all', (int) config('hub.subscribers.codes_per_hour', 60))) {
            AuditLog::record('subscriber.code_capped');

            return $sw ? 'Tumepokea maombi mengi kwa sasa. Jaribu tena baadaye kidogo.' : 'We are getting many requests right now. Please try again a little later.';
        }
        RateLimiter::hit($perPhone, 3600);
        RateLimiter::hit('familia-sms-all', 3600);

        $code = (string) random_int(100000, 999999);
        Cache::put($this->codeKey($purpose, $phone), ['hash' => $this->hash($code)], now()->addMinutes(self::MINUTES));
        $text = $sw
            ? "RehoSpace: code yako ni $code. Inatumika dakika ".self::MINUTES.'. Usimpe mtu yeyote.'
            : "RehoSpace: your code is $code. Valid for ".self::MINUTES.' minutes. Do not share it.';
        $sms->send($phone, $text, "familia-$purpose-".substr(hash('sha256', $phone), 0, 10).'-'.now()->timestamp);

        return null;
    }

    private function checkCode(Request $request, array $flow)
    {
        $sw = $flow['lang'] === 'sw';
        $data = $request->validate(['code' => 'required|string|max:12'], $sw ? ['code.required' => 'Andika code uliyotumiwa kwa SMS.'] : []);
        $entry = Cache::get($this->codeKey($flow['purpose'], $flow['phone']));
        if ($entry && hash_equals($entry['hash'], $this->hash(preg_replace('/\D+/', '', $data['code'])))) {
            Cache::forget($this->codeKey($flow['purpose'], $flow['phone']));

            return null;
        }

        $flow['tries']++;
        if ($flow['tries'] >= self::MAX_TRIES) {
            Cache::forget($this->codeKey($flow['purpose'], $flow['phone']));
            $request->session()->forget('familia');

            return redirect($this->base($flow['lang']).'/'.$this->purposePath($flow['purpose']))
                ->with('error', $sw ? 'Umekosea mara nyingi. Anza upya.' : 'Too many wrong tries. Please start again.');
        }
        $request->session()->put('familia', $flow);

        return back()->with('error', $sw ? 'Code si sahihi. Jaribu tena.' : 'Wrong code. Try again.');
    }

    private function codePage(Request $request, string $lang, string $purpose)
    {
        $this->guard($purpose);
        $sw = $lang === 'sw';
        $flow = $this->flow($request, $purpose);
        if (! $flow) {
            return redirect($this->base($lang).'/'.$this->purposePath($purpose));
        }
        $phone = substr(Phone::pretty($flow['phone']), 0, 8).' *** '.substr($flow['phone'], -3);
        $body = view('hub.join-code', ['sw' => $sw, 'purpose' => $purpose, 'phone' => $phone, 'path' => $this->purposePath($purpose)])->render();

        return $this->page($lang, $this->purposePath($purpose).'/confirm', $sw ? 'Andika code' : 'Enter the code', $sw ? 'Thibitisha kwa code ya SMS.' : 'Confirm with the SMS code.', $body);
    }

    private function done(string $lang, string $title, string $text): Response
    {
        $sw = $lang === 'sw';
        $body = view('hub.join-done', compact('sw', 'title', 'text'))->render();

        return $this->page($lang, 'join/done', $title, $text, $body);
    }

    private function flow(Request $request, string $purpose): ?array
    {
        $f = $request->session()->get('familia');

        return is_array($f) && ($f['purpose'] ?? null) === $purpose && ($f['until'] ?? 0) > now()->timestamp ? $f : null;
    }

    private function guard(string $purpose = 'join'): void
    {
        if ($purpose === 'stop') {
            $this->guardStop();

            return;
        }
        if ($purpose === 'signin') {
            abort_unless(SitePage::signinOn(), 404);

            return;
        }
        abort_unless(Setting::enabled('subscribers'), 404);
    }

    /** Stopping always works while anyone is subscribed, even with the sign-up switch off. */
    private function guardStop(): void
    {
        abort_unless(Setting::enabled('subscribers') || Subscriber::active()->exists(), 404);
    }

    private function purposePath(string $purpose): string
    {
        return $purpose === 'signin' ? 'familia/signin' : $purpose;
    }

    private function codeKey(string $purpose, string $phone): string
    {
        return "familia-code:$purpose:".hash('sha256', $phone);
    }

    private function hash(string $code): string
    {
        return hash_hmac('sha256', $code, (string) config('app.key'));
    }

    private function base(string $lang): string
    {
        return $lang === 'sw' ? '/sw' : '';
    }

    private function ref(?string $ref): ?string
    {
        $ref = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $ref));

        return $ref !== '' ? substr($ref, 0, 16) : null;
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body))->header('Content-Type', 'text/html; charset=utf-8');
    }
}

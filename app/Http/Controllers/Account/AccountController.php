<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Controller;
use App\Http\Middleware\ConfirmSignIn;
use App\Models\AuditLog;
use App\Models\Customer;
use App\Models\CustomerProduct;
use App\Models\Post;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\OneSignIn;
use App\Support\Phone;
use App\Support\SitePage;
use App\Support\SmsCode;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

/**
 * The RehoSpace account on rehospace.com/account (Swahili at /sw/account).
 * Sign in by email + password or by SMS code (two equal tabs, email first). The first SMS sign-in
 * with a new number opens an account. Apps that "Sign in with RehoSpace" send people here first.
 */
class AccountController extends Controller
{
    private const FLOW = 'account_flow';

    public function show(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $customer = $this->customer();
        if (! $customer && Setting::enabled('account_referrals') && preg_match('/^[A-Z0-9]{6}$/', strtoupper((string) $request->query('ref')))) {
            $request->session()->put('ref_code', strtoupper((string) $request->query('ref')));
        }
        if (! $customer) {
            $app = $this->app($request);
            // Someone opening an account has no password yet: straight to the phone number.
            $way = $request->query('way') === 'sms' || session('way') === 'sms' || ($app['new'] && $request->query('way') !== 'email') ? 'sms' : 'email';

            return $this->page($lang, $sw ? 'Ingia kwenye akaunti yako' : 'Sign in to your account',
                $sw ? 'Akaunti moja ya RehoSpace kwa mifumo yako yote.' : 'One RehoSpace account for all your systems.',
                view('hub.account-signin', ['sw' => $sw, 'way' => $way, 'b' => $this->base($lang), 'fromApp' => $this->fromApp($request), 'app' => $app])->render());
        }
        $products = $customer->products()->orderBy('product_key')->orderBy('label')->get();
        $have = $products->pluck('product_key')->all();
        $offers = \App\Models\Offer::forCustomer($customer, $products);
        $more = $customer->hide_more ? [] : array_filter(CustomerProduct::MORE, fn ($m, $k) => ($k !== 'pango' || Setting::enabled('pango')) && ! array_intersect($m[0], $have) && ! $offers->contains('product_key', $k), ARRAY_FILTER_USE_BOTH);
        $bundles = Setting::enabled('bundles') ? \App\Models\Bundle::where('active', true)->get()->filter(fn ($x) => array_diff($x->products, $have))->values() : collect();
        $invite = Setting::enabled('account_referrals') ? ['code' => $customer->refCode(), 'credits' => (int) Setting::get('referrals.credits', 0)] : null;
        $news = rescue(fn () => Setting::enabled('blog')
            ? Post::live()->where('type', 'article')->where('lang', $lang)->orderByDesc('publish_at')->limit(3)->get() : collect(), collect(), false);

        return $this->page($lang, $sw ? 'Akaunti yangu' : 'My account', $sw ? 'Mifumo yako ya RehoSpace.' : 'Your RehoSpace systems.',
            view('hub.account', ['sw' => $sw, 'b' => $this->base($lang), 'customer' => $customer, 'products' => $products, 'more' => $more, 'news' => $news, 'offers' => $offers, 'bundles' => $bundles, 'invite' => $invite])->render());
    }

    /** "More from RehoSpace": the customer can hide it, and bring it back from "My details". */
    public function more(Request $request, string $lang)
    {
        $customer = $this->customer();
        if ($customer) {
            $customer->update(['hide_more' => ! $request->boolean('show')]);
        }

        return redirect($this->base($lang).($request->boolean('show') ? '/account/details' : '/account'));
    }

    public function password(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $data = $request->validate(['email' => 'required|email|max:190', 'password' => 'required|string|max:200'],
            $sw ? ['email.required' => 'Andika barua pepe yako.', 'email.email' => 'Barua pepe si sahihi.', 'password.required' => 'Andika nenosiri lako.'] : []);

        $ok = Auth::guard('customer')->attempt(['email' => mb_strtolower(trim($data['email'])), 'password' => $data['password'], 'blocked' => false], true);
        if (! $ok) {
            return back()->withInput($request->only('email'))->withErrors(['email' => $sw
                ? 'Barua pepe au nenosiri si sahihi. Huna nenosiri? Ingia kwa code ya SMS.'
                : 'Wrong email or password. No password yet? Sign in with an SMS code.']);
        }

        return $this->signedIn($request, $lang, Auth::guard('customer')->user());
    }

    public function sendCode(Request $request, string $lang, Sms $sms)
    {
        $sw = $lang === 'sw';
        $data = $request->validate(['phone' => 'required|string|max:20'], $sw ? ['phone.required' => 'Andika namba yako ya simu.'] : []);
        $phone = Phone::normalise($data['phone']);
        if (! $phone) {
            return back()->withInput()->with('way', 'sms')->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        if (Customer::where('phone', $phone)->where('blocked', true)->exists()) {
            return back()->withInput()->with('way', 'sms')->withErrors(['phone' => $sw ? 'Akaunti hii imesimamishwa. Wasiliana na RehoSpace.' : 'This account is on hold. Please contact RehoSpace.']);
        }
        if ($error = SmsCode::send($sms, 'signin', $phone, $sw)) {
            return back()->withInput()->with('way', 'sms')->withErrors(['phone' => $error]);
        }
        $request->session()->put(self::FLOW, ['phone' => $phone, 'until' => now()->addMinutes(SmsCode::MINUTES)->timestamp]);

        return redirect($this->base($lang).'/account/code');
    }

    public function codeForm(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $flow = $this->flow($request);
        if (! $flow) {
            return redirect($this->base($lang).'/account?way=sms');
        }
        $phone = substr(Phone::pretty($flow['phone']), 0, 8).' *** '.substr($flow['phone'], -3);

        return $this->page($lang, $sw ? 'Andika code' : 'Enter the code', $sw ? 'Ingia kwa code ya SMS.' : 'Sign in with the SMS code.',
            view('hub.account-code', ['sw' => $sw, 'b' => $this->base($lang), 'phone' => $phone])->render());
    }

    public function confirm(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $flow = $this->flow($request);
        if (! $flow) {
            return redirect($this->base($lang).'/account?way=sms');
        }
        $data = $request->validate(['code' => 'required|string|max:12'], $sw ? ['code.required' => 'Andika code uliyotumiwa kwa SMS.'] : []);

        $result = SmsCode::check('signin', $flow['phone'], $data['code']);
        if ($result === 'wrong') {
            return back()->with('error', $sw ? 'Code si sahihi. Jaribu tena.' : 'Wrong code. Try again.');
        }
        if ($result === 'dead') {
            $request->session()->forget(self::FLOW);

            return redirect($this->base($lang).'/account?way=sms')->with('error', $sw ? 'Code imeisha muda au umekosea mara nyingi. Omba code mpya.' : 'The code has expired or there were too many wrong tries. Ask for a new code.');
        }

        $request->session()->forget(self::FLOW);
        $customer = Customer::firstOrCreate(['phone' => $flow['phone']], ['lang' => $lang, 'source' => 'signup']);
        if ($customer->blocked) {
            return redirect($this->base($lang).'/account')->with('error', $sw ? 'Akaunti hii imesimamishwa. Wasiliana na RehoSpace.' : 'This account is on hold. Please contact RehoSpace.');
        }
        if ($customer->wasRecentlyCreated) {
            AuditLog::record('account.opened', 'customer '.$customer->id);
        }
        Auth::guard('customer')->login($customer, true);

        return $this->signedIn($request, $lang, $customer);
    }

    /** First sign-in: the name (and business) we greet them with and the apps receive. */
    public function welcome(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $customer = $this->customer();
        if (! $customer) {
            return redirect($this->base($lang).'/account');
        }

        return $this->page($lang, $sw ? 'Karibu RehoSpace' : 'Welcome to RehoSpace', $sw ? 'Tuambie jina lako.' : 'Tell us your name.',
            view('hub.account-welcome', ['sw' => $sw, 'b' => $this->base($lang), 'customer' => $customer])->render());
    }

    public function saveWelcome(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $customer = $this->customer();
        if (! $customer) {
            return redirect($this->base($lang).'/account');
        }
        $data = $request->validate([
            'name' => 'required|string|max:120',
            'business_name' => 'nullable|string|max:160',
        ], $sw ? ['name.required' => 'Andika jina lako.'] : []);
        $customer->update(['name' => trim($data['name']), 'business_name' => isset($data['business_name']) ? trim($data['business_name']) ?: null : null]);

        return redirect()->intended($this->base($lang).'/account');
    }

    public function details(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $customer = $this->customer();
        if (! $customer) {
            return redirect($this->base($lang).'/account');
        }

        return $this->page($lang, $sw ? 'Taarifa zangu' : 'My details', $sw ? 'Jina, biashara, barua pepe na nenosiri.' : 'Name, business, email and password.',
            view('hub.account-details', ['sw' => $sw, 'b' => $this->base($lang), 'customer' => $customer])->render());
    }

    public function saveDetails(Request $request, string $lang)
    {
        $sw = $lang === 'sw';
        $customer = $this->customer();
        if (! $customer) {
            return redirect($this->base($lang).'/account');
        }
        $request->merge(['email' => $request->filled('email') ? mb_strtolower(trim((string) $request->input('email'))) : null]);
        $data = $request->validate([
            'name' => 'nullable|string|max:120',
            'business_name' => 'nullable|string|max:160',
            'email' => ['nullable', 'email', 'max:190', Rule::unique('customers', 'email')->ignore($customer->id)],
            'lang' => 'required|in:sw,en',
            'password' => ['nullable', 'confirmed', Password::min(8)],
        ], $sw ? [
            'name.required' => 'Andika jina lako.',
            'email.email' => 'Barua pepe si sahihi.',
            'email.unique' => 'Barua pepe hii inatumika kwenye akaunti nyingine.',
            'password.confirmed' => 'Manenosiri mawili hayafanani.',
            'password.min' => 'Nenosiri liwe na herufi 8 au zaidi.',
        ] : []);

        $customer->fill([
            'name' => isset($data['name']) ? (trim($data['name']) ?: null) : null,
            'business_name' => isset($data['business_name']) ? trim($data['business_name']) ?: null : null,
            'email' => $data['email'],
            'lang' => $data['lang'],
            'reminders_off' => $request->has('reminders') ? ! $request->boolean('reminders') : (bool) $customer->reminders_off,
            'offers_sms_off' => $request->has('offers_sms') ? ! $request->boolean('offers_sms') : (bool) $customer->offers_sms_off,
            'whatsapp_ok' => $request->has('whatsapp') ? $request->boolean('whatsapp') : (bool) $customer->whatsapp_ok,
        ]);
        if (! empty($data['password'])) {
            $customer->password = $data['password'];
            AuditLog::record('account.password_set', 'customer '.$customer->id);
        }
        $customer->save();

        return redirect($this->base($lang).'/account/details')->with('status', $sw ? 'Taarifa zimehifadhiwa.' : 'Saved.');
    }

    public function signout(Request $request, string $lang)
    {
        OneSignIn::signOutBoth($request);
        $request->session()->regenerate();
        $request->session()->regenerateToken();

        return redirect($this->base($lang).'/account');
    }

    private function signedIn(Request $request, string $lang, Customer $customer)
    {
        $request->session()->regenerate();
        if ($this->fromApp($request)) {
            $request->session()->put(ConfirmSignIn::DONE, true); // they have just signed in: no second question
        }
        $customer->forceFill(['last_login_at' => now()])->save();
        AuditLog::record('account.signed_in', 'customer '.$customer->id);
        OneSignIn::alsoFamilia($request, $customer);
        \App\Support\CrossSell::noteReferral($customer, $request->session()->pull('ref_code'));

        return redirect()->intended($this->base($lang).'/account');
    }

    private function customer(): ?Customer
    {
        $c = Auth::guard('customer')->user();
        if ($c instanceof Customer && $c->blocked) {
            Auth::guard('customer')->logout();

            return null;
        }

        return $c instanceof Customer ? $c : null;
    }

    private function flow(Request $request): ?array
    {
        $flow = $request->session()->get(self::FLOW);

        return is_array($flow) && ($flow['until'] ?? 0) >= now()->timestamp ? $flow : null;
    }

    /** The person came from one of our apps ("Sign in with RehoSpace"): say so on the sign-in page. */
    private function fromApp(Request $request): bool
    {
        return str_contains((string) $request->session()->get('url.intended'), '/oauth/authorize');
    }

    /** The app someone is signing in to, by the name we gave it, and whether they came to open an account. */
    private function app(Request $request): array
    {
        if (! $this->fromApp($request)) {
            return ['name' => null, 'new' => false];
        }
        parse_str((string) parse_url((string) $request->session()->get('url.intended'), PHP_URL_QUERY), $q);
        $id = is_string($q['client_id'] ?? null) ? $q['client_id'] : '';

        return ['name' => rescue(fn () => app(\Laravel\Passport\ClientRepository::class)->findActive($id)?->name, null, false), 'new' => ($q['new'] ?? '') === '1'];
    }

    /** Already signed in here, and an app asked us to make sure who it is. */
    public function continueForm(Request $request, string $lang)
    {
        $c = $this->customer();
        if (! $c || ! $this->fromApp($request)) {
            return redirect($this->base($lang).'/account');
        }
        $sw = $lang === 'sw';
        $app = $this->app($request);
        $title = $app['new'] ? ($sw ? 'Fungua akaunti' : 'Open an account') : ($sw ? 'Ingia' : 'Sign in');

        return $this->page($lang, $title, $title, view('hub.account-continue', ['sw' => $sw, 'b' => $this->base($lang), 'app' => $app, 'c' => $c])->render());
    }

    public function continueAs(Request $request, string $lang)
    {
        if (! $this->customer() || ! $this->fromApp($request)) {
            return redirect($this->base($lang).'/account');
        }
        if ($request->input('as') === 'other') {
            OneSignIn::signOutBoth($request);
            $request->session()->regenerate();

            return redirect($this->base($lang).'/account?way=sms'); // url.intended stays: back to the app after signing in
        }
        $request->session()->put(ConfirmSignIn::DONE, true);

        return redirect()->intended($this->base($lang).'/account');
    }

    private function base(string $lang): string
    {
        return $lang === 'sw' ? '/sw' : '';
    }

    private function page(string $lang, string $title, string $desc, string $body)
    {
        return SitePage::response($lang, 'account', $title, $desc, $body)->header('X-Robots-Tag', 'noindex');
    }
}

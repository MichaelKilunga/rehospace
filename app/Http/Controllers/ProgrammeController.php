<?php

namespace App\Http\Controllers;

use App\Models\Programme;
use App\Models\ProgrammeApplication;
use App\Models\ProgrammePayment;
use App\Models\Setting;
use App\Services\Programmes;
use App\Services\Snippe;
use App\Support\Phone;
use App\Support\SitePage;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use RuntimeException;

/**
 * Programmes (switch "programmes"): the list of intakes, the RehoForms webhook that brings applications in,
 * and the personal payment page an accepted applicant gets by SMS.
 */
class ProgrammeController extends Controller
{
    public function index(string $lang)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $list = Programme::whereIn('status', ['open', 'closed'])->orderByRaw("status = 'open' desc")->orderBy('starts_on')->get()
            ->filter(fn ($p) => $p->status === 'open' || ! $p->ends_on || $p->ends_on->isFuture())->values();
        $body = view('hub.programmes', ['sw' => $sw, 'programmes' => $list])->render();

        return $this->page($lang, 'programmes', $sw ? 'Mafunzo kwa Vitendo, IPT na Internship | RehoSpace Morogoro' : 'IPT, Internships and Short Courses | RehoSpace Morogoro',
            $sw ? 'Omba nafasi ya mafunzo kwa vitendo (IPT / field), internship au kozi fupi za programming na mifumo RehoSpace.'
                : 'Apply for industrial practical training (IPT / field), internships or short programming courses at RehoSpace.', $body);
    }

    /** RehoForms (PushSMS) sends each registration here, signed with the secret shown in the admin. */
    public function webhook(Request $request, Programmes $programmes)
    {
        $secret = (string) Setting::get('programmes.webhook_secret', '');
        $ts = (string) $request->header('X-RehoForms-Timestamp');
        $sig = (string) $request->header('X-RehoForms-Signature');
        $raw = $request->getContent();
        if ($secret === '' || ! ctype_digit($ts) || abs(time() - (int) $ts) > 600
            || ! hash_equals('sha256='.hash_hmac('sha256', $ts.'.'.$raw, $secret), $sig)) {
            return response()->json(['ok' => false], 401);
        }
        $payload = json_decode($raw, true);
        if (! is_array($payload) || ($payload['event'] ?? '') !== 'registration.created') {
            return response()->json(['ok' => true, 'ignored' => true]);
        }
        $app = $programmes->receive($payload);
        if (! $app) {
            Log::info('Programme webhook: no programme for form '.data_get($payload, 'form.slug'));
        }

        return response()->json(['ok' => true, 'application' => $app?->id]);
    }

    public function payPage(Request $request, string $lang, string $token)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $app = ProgrammeApplication::with('programme')->where('pay_token', $token)->firstOrFail();
        $pending = $app->payments()->where('status', 'pending')->latest('id')->first();
        $body = view('hub.programme-pay', ['sw' => $sw, 'a' => $app, 'p' => $app->programme, 'payment' => $pending,
            'payReady' => app(Snippe::class)->configured()])->render();

        return $this->page($lang, 'programmes/pay', $sw ? 'Lipia nafasi | RehoSpace' : 'Pay for your place | RehoSpace', '', $body)->header('X-Robots-Tag', 'noindex');
    }

    public function pay(Request $request, string $lang, string $token, Programmes $programmes)
    {
        $this->guard();
        $sw = $lang === 'sw';
        $app = ProgrammeApplication::where('pay_token', $token)->firstOrFail();
        if ($app->status !== 'accepted' || ($app->pay_until && $app->pay_until->isPast())) {
            return back()->with('error', $sw ? 'Link hii haitumiki tena. Tuandikie WhatsApp.' : 'This link can no longer be used. Message us on WhatsApp.');
        }
        $phone = Phone::normalise((string) $request->input('phone'));
        if (! $phone) {
            return back()->withInput()->withErrors(['phone' => $sw ? 'Namba ya simu si sahihi. Mfano: 0712 345 678.' : 'That phone number is not valid. Example: 0712 345 678.']);
        }
        if (RateLimiter::tooManyAttempts('prog-pay:'.$app->id, 6)) {
            return back()->with('error', $sw ? 'Umejaribu mara nyingi. Subiri dakika chache.' : 'Too many tries. Wait a few minutes.');
        }
        RateLimiter::hit('prog-pay:'.$app->id, 900);
        try {
            $programmes->checkout($app, $phone);
        } catch (RuntimeException) {
            return back()->withInput()->with('error', $sw ? 'Malipo hayakuanza. Hakikisha namba ni sahihi na ujaribu tena.' : 'The payment did not start. Check the number and try again.');
        }

        return redirect(($sw ? '/sw' : '').'/programmes/pay/'.$token);
    }

    public function status(string $token, Programmes $programmes)
    {
        $app = ProgrammeApplication::where('pay_token', $token)->firstOrFail();
        $pay = $app->payments()->latest('id')->first();
        $status = $pay ? $programmes->sync($pay) : 'none';

        return response()->json(['status' => $status, 'admitted' => $app->fresh()->status === 'admitted']);
    }

    private function guard(): void
    {
        abort_unless(Setting::enabled('programmes'), 404);
    }

    private function page(string $lang, string $path, string $title, string $desc, string $body): Response
    {
        return response(SitePage::wrap($lang, $path, $title, $desc, $body))->header('Content-Type', 'text/html; charset=utf-8');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\HubPayment;
use App\Models\Setting;
use App\Services\Sms;
use App\Services\Snippe;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

/** Owner only: RehoSpace's own Snippe key for the store, Academy and Programmes. Saved encrypted, never shown again. */
class PaymentsController extends Controller
{
    public function index(Snippe $snippe)
    {
        $key = $snippe->key();

        return view('admin.payments', [
            'source' => $snippe->source(),
            'ending' => $key !== '' ? substr($key, -4) : null,
            'webhook' => rtrim((string) config('site.url'), '/').'/webhooks/snippe',
            'changed' => AuditLog::whereIn('action', ['payments.snippe_saved', 'payments.snippe_removed'])->latest('id')->first(),
            'central' => Setting::enabled('central_payments'),
            'appPayments' => HubPayment::when(in_array(request('app'), array_keys(HubPayment::APPS), true), fn ($q) => $q->where('app', request('app')))
                ->latest('id')->limit(100)->get(),
            'monthTotals' => HubPayment::where('status', 'completed')->where('completed_at', '>=', now()->timezone('Africa/Dar_es_Salaam')->startOfMonth()->utc())
                ->selectRaw('app, count(*) n, sum(amount_tzs) total')->groupBy('app')->get()->keyBy('app'),
            'stuck' => HubPayment::where('status', '!=', 'pending')->whereNull('notified_at')->count(),
        ]);
    }

    public function save(Request $request, Snippe $snippe, Sms $sms)
    {
        $data = $request->validate(['api_key' => ['required', 'string', 'min:16', 'max:300', 'regex:/^\S+$/']],
            ['api_key.regex' => 'The key has no spaces. Copy it again from the Snippe dashboard.']);
        $key = trim($data['api_key']);
        $result = $snippe->test($key);
        if ($result === 'refused') {
            return back()->withErrors(['api_key' => 'Snippe refused this key. Check you copied the whole key from your Snippe dashboard (API keys).']);
        }
        Setting::put(Snippe::KEY_SETTING, Crypt::encryptString($key));
        AuditLog::record('payments.snippe_saved', 'key ending '.substr($key, -4));
        $sms->owner('RehoSpace: the Snippe payment key was changed in the admin (ending '.substr($key, -4).'). If this was not you, sign out everywhere at /admin/security.', 'snippe-key-'.time());

        return back()->with('status', $result === 'ok'
            ? 'Saved. Snippe accepted the key: payments are ready.'
            : 'Saved, but Snippe could not be reached to test it. Press "Test the key" in a few minutes.');
    }

    public function test(Snippe $snippe)
    {
        if (! $snippe->configured()) {
            return back()->with('error', 'There is no key to test yet.');
        }

        return match ($snippe->test()) {
            'ok' => back()->with('status', 'Snippe accepted the key. Payments are ready.'),
            'refused' => back()->with('error', 'Snippe refused the key. Paste a new one from your Snippe dashboard.'),
            default => back()->with('error', 'Snippe could not be reached right now. Try again in a few minutes.'),
        };
    }

    public function remove()
    {
        Setting::put(Snippe::KEY_SETTING, '');
        AuditLog::record('payments.snippe_removed', 'admin key removed');

        return back()->with('status', 'The key saved here was removed.'.((string) config('services.snippe.api_key') !== '' ? ' The key in the server settings (.env) is used now.' : ' Payments are off until a key is added.'));
    }

    /** Asks Snippe again about one app payment (and tells the app when it has ended). */
    public function checkApp(HubPayment $payment, \App\Services\HubPayments $payments)
    {
        $payments->sync($payment);
        $p = $payment->fresh();
        if ($p->status !== 'pending' && ! $p->notified_at) {
            $payments->notify($p);
        }
        $p = $p->fresh();

        return back()->with('status', $p->reference.': '.$p->status.($p->notified_at ? ', the app knows.' : ($p->status === 'pending' ? '.' : ', the app has not answered yet'.($p->notify_error ? ' ('.$p->notify_error.')' : '').'.')));
    }
}

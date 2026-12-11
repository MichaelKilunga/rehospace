<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformAccount;
use App\Services\LinkedIn;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Connect the owner's LinkedIn profile. */
class LinkedInController extends Controller
{
    public function __construct(private LinkedIn $linkedin) {}

    public function connect(Request $request)
    {
        if (! $this->linkedin->configured()) {
            return redirect('/admin#accounts')->with('error', 'LINKEDIN_CLIENT_ID / LINKEDIN_CLIENT_SECRET are not set on the server.');
        }
        $state = Str::random(40);
        $request->session()->put('linkedin_state', $state);

        return redirect()->away($this->linkedin->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $expected = $request->session()->pull('linkedin_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect('/admin#accounts')->with('error', 'LinkedIn connection expired. Press Connect again.');
        }
        if (! $request->query('code')) {
            return redirect('/admin#accounts')->with('error', 'LinkedIn connection cancelled: '.($request->query('error_description') ?: $request->query('error') ?: 'no code'));
        }
        try {
            $acc = $this->linkedin->connect((string) $request->query('code'));
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', $e->getMessage());
        }
        AuditLog::record('platform.connected', 'linkedin', ['name' => $acc->name]);
        try {
            $this->linkedin->verify($acc);
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', 'LinkedIn connected as '.$acc->name.', but a test call failed: '.$e->getMessage());
        }

        return redirect('/admin#accounts')->with('status', 'LinkedIn connected: '.$acc->name.'. Posts go to this profile from now on.');
    }

    public function disconnect()
    {
        PlatformAccount::where('platform', 'linkedin')->delete();
        AuditLog::record('platform.disconnected', 'linkedin');

        return redirect('/admin#accounts')->with('status', 'LinkedIn disconnected. Its posts go to the hand-posting list.');
    }
}

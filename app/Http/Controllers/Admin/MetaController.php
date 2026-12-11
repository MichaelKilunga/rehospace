<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformAccount;
use App\Services\Meta;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Connect the RehoSpace Facebook Page and its Instagram account. */
class MetaController extends Controller
{
    public function __construct(private Meta $meta) {}

    public function connect(Request $request)
    {
        if (! $this->meta->configured()) {
            return redirect('/admin')->with('error', 'META_APP_ID / META_APP_SECRET are not set on the server.');
        }
        $state = Str::random(40);
        $request->session()->put('meta_state', $state);

        return redirect()->away($this->meta->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $expected = $request->session()->pull('meta_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect('/admin')->with('error', 'Facebook connection expired. Press Connect again.');
        }
        if (! $request->query('code')) {
            return redirect('/admin')->with('error', 'Facebook connection cancelled: '.($request->query('error_description') ?: $request->query('error') ?: 'no code'));
        }

        try {
            $user = $this->meta->connect((string) $request->query('code'));
            $pages = $this->meta->pages($user);
        } catch (Throwable $e) {
            return redirect('/admin')->with('error', $e->getMessage());
        }
        AuditLog::record('platform.connected', 'meta_user', ['name' => $user->name]);

        if (count($pages) === 0) {
            return redirect('/admin')->with('error', 'No Facebook Page came back. Connect again and tick the RehoSpace Page (and its Instagram account).');
        }
        if (count($pages) === 1) {
            return $this->save($user, $pages[0]['id']);
        }

        return redirect('/admin/connect/meta/pages');
    }

    public function pages()
    {
        $user = PlatformAccount::for('meta_user');
        abort_unless($user, 404);
        try {
            $pages = $this->meta->pages($user);
        } catch (Throwable $e) {
            return redirect('/admin')->with('error', $e->getMessage());
        }

        return view('admin.meta-pages', ['pages' => $pages]);
    }

    public function choose(Request $request)
    {
        $user = PlatformAccount::for('meta_user');
        abort_unless($user, 404);

        return $this->save($user, (string) $request->validate(['page' => 'required|string|max:40'])['page']);
    }

    public function disconnect()
    {
        PlatformAccount::whereIn('platform', ['facebook', 'instagram', 'meta_user'])->delete();
        AuditLog::record('platform.disconnected', 'meta');

        return redirect('/admin')->with('status', 'Facebook and Instagram disconnected.');
    }

    private function save(PlatformAccount $user, string $pageId)
    {
        try {
            [$fb, $ig] = $this->meta->choosePage($user, $pageId);
        } catch (Throwable $e) {
            return redirect('/admin')->with('error', $e->getMessage());
        }
        AuditLog::record('platform.connected', 'facebook', ['page' => $fb->name, 'instagram' => $ig?->name]);

        return redirect('/admin')->with('status', 'Facebook connected: '.$fb->name.'. '
            .($ig ? 'Instagram: '.$ig->name.'.' : 'No Instagram account is linked to this Page yet, so Instagram posts go to the hand-posting list.'));
    }
}

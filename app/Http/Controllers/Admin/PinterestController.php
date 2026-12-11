<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\PlatformAccount;
use App\Models\Post;
use App\Services\Pinterest;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Throwable;

/** Connect Pinterest and choose the board pins go to. */
class PinterestController extends Controller
{
    public function __construct(private Pinterest $pinterest) {}

    public function connect(Request $request)
    {
        if (! $this->pinterest->configured()) {
            return redirect('/admin#accounts')->with('error', 'PINTEREST_APP_ID / PINTEREST_APP_SECRET are not set on the server.');
        }
        $state = Str::random(40);
        $request->session()->put('pinterest_state', $state);

        return redirect()->away($this->pinterest->authorizeUrl($state));
    }

    public function callback(Request $request)
    {
        $expected = $request->session()->pull('pinterest_state');
        if (! $expected || ! hash_equals($expected, (string) $request->query('state'))) {
            return redirect('/admin#accounts')->with('error', 'Pinterest connection expired. Press Connect again.');
        }
        if (! $request->query('code')) {
            return redirect('/admin#accounts')->with('error', 'Pinterest connection cancelled: '.($request->query('error_description') ?: $request->query('error') ?: 'no code'));
        }
        try {
            $acc = $this->pinterest->connect((string) $request->query('code'));
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', $e->getMessage());
        }
        AuditLog::record('platform.connected', 'pinterest', ['name' => $acc->name, 'mode' => $acc->extra['mode'] ?? null]);

        return redirect('/admin/connect/pinterest/boards');
    }

    public function boards()
    {
        $acc = PlatformAccount::for('pinterest');
        abort_unless($acc, 404);
        try {
            $boards = $this->pinterest->boards($acc);
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', $e->getMessage());
        }

        return view('admin.pinterest-boards', ['boards' => $boards, 'current' => $acc->extra['board_id'] ?? null, 'sandbox' => $this->pinterest->sandbox()]);
    }

    public function choose(Request $request)
    {
        $acc = PlatformAccount::for('pinterest');
        abort_unless($acc, 404);
        $data = $request->validate(['board' => 'nullable|string|max:40', 'new_board' => 'nullable|string|max:50']);
        try {
            if (! empty($data['new_board'])) {
                $board = $this->pinterest->createBoard($acc, $data['new_board']);
            } else {
                $board = collect($this->pinterest->boards($acc))->firstWhere('id', $data['board'] ?? '');
            }
        } catch (Throwable $e) {
            return back()->with('error', $e->getMessage());
        }
        if (! $board) {
            return back()->with('error', 'Pick a board, or type a name for a new one.');
        }
        $acc->extra = array_merge($acc->extra ?? [], ['board_id' => $board['id'], 'board' => $board['name']]);
        $acc->save();
        AuditLog::record('platform.board_chosen', 'pinterest', ['board' => $board['name']]);

        return redirect('/admin#accounts')->with('status', 'Pinterest connected: pins go to the board "'.$board['name'].'".');
    }

    /** Pin the next scheduled post now, to prove the connection (in trial mode only the owner sees it). */
    public function test()
    {
        $acc = PlatformAccount::for('pinterest');
        abort_unless($acc, 404);
        if ($this->pinterest->sandbox()) {
            return redirect('/admin#accounts')->with('error', 'Pinterest only allows pins once the app has Standard access. Until then Pinterest posts stay on the hand-posting list.');
        }
        if (empty($acc->extra['board_id'])) {
            return redirect('/admin/connect/pinterest/boards')->with('error', 'Pick a board first.');
        }
        $post = Post::where('type', 'social')->where('status', 'scheduled')->where('publish_at', '>', now())->orderBy('publish_at')->get()
            ->first(fn ($p) => ($p->mediaFor('pinterest')['kind'] ?? null) === 'image');
        if (! $post) {
            return redirect('/admin#accounts')->with('error', 'No scheduled post with a picture to test with.');
        }
        try {
            [$id] = $this->pinterest->pin($acc, $post->title, (string) $post->caption, $post->mediaFor('pinterest')['url'], $post->goUrl('pinterest'));
        } catch (Throwable $e) {
            return redirect('/admin#accounts')->with('error', $e->getMessage());
        }
        AuditLog::record('platform.test_pin', $post->code, ['id' => $id, 'sandbox' => $this->pinterest->sandbox()]);

        return redirect('/admin#accounts')->with('status', 'Pin made from '.$post->code.' (id '.$id.')'
            .'. It is public: you can delete it on Pinterest if you like.');
    }

    public function disconnect()
    {
        PlatformAccount::where('platform', 'pinterest')->delete();
        AuditLog::record('platform.disconnected', 'pinterest');

        return redirect('/admin#accounts')->with('status', 'Pinterest disconnected. Its posts go to the hand-posting list.');
    }
}

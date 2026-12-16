<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Subscriber;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Familia ya RehoSpace members: who joined, what they want to hear about, where they came from. */
class SubscribersController extends Controller
{
    public function index(Request $request)
    {
        $active = Subscriber::active()->where('sms_ok', true); // store-only accounts (sms_ok off) are not on the list

        return view('admin.subscribers', [
            'subs' => $this->filtered($request)->latest('id')->paginate(50)->withQueryString(),
            'counts' => [
                'Members' => (clone $active)->count(),
                'Learners' => (clone $active)->where('source', 'learner')->count(),
                'Joined in 7 days' => (clone $active)->where('confirmed_at', '>=', now()->subDays(7))->count(),
                'Stopped' => Subscriber::whereNotNull('unsubscribed_at')->count(),
            ],
            'topicCounts' => collect(Subscriber::TOPICS)->map(fn ($l, $k) => (clone $active)->whereJsonContains('topics', $k)->count()),
            'refs' => (clone $active)->whereNotNull('ref')->selectRaw('ref, count(*) as n')->groupBy('ref')->orderByDesc('n')->limit(8)->pluck('n', 'ref'),
        ]);
    }

    public function export(Request $request): StreamedResponse
    {
        $rows = $this->filtered($request)->orderBy('id')->get();
        AuditLog::record('subscriber.exported', null, ['rows' => $rows->count()]);

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Name', 'Phone', 'Email', 'Language', 'Topics', 'Learner level', 'Interests', 'Situation', 'Mode', 'School', 'From post', 'Joined', 'Stopped', 'Gets email']);
            foreach ($rows as $s) {
                $p = $s->profile ?? [];
                fputcsv($out, array_map([$this, 'safe'], [$s->name, $s->phone, $s->email, $s->lang, implode(' ', $s->topics ?? []),
                    $p['level'] ?? '', implode(' ', $p['interests'] ?? []), $p['situation'] ?? '', $p['mode'] ?? '', $p['school'] ?? '',
                    $s->ref, $s->confirmed_at?->format('Y-m-d'), $s->unsubscribed_at?->format('Y-m-d'), $s->isActive() && $s->email_ok ? 'yes' : 'no']));
            }
            fclose($out);
        }, 'familia-'.now()->format('Ymd').'.csv', ['Content-Type' => 'text/csv; charset=utf-8']);
    }

    /** Addresses that came back as "could not be delivered": we stop writing to them. SMS is not affected. */
    public function bounced(Request $request)
    {
        $data = $request->validate(['emails' => 'required|string|max:20000']);
        preg_match_all('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', $data['emails'], $m);
        $list = collect($m[0])->map(fn ($e) => mb_strtolower($e))->unique()->take(500);
        $n = $list->isEmpty() ? 0 : Subscriber::whereIn('email', $list)->update(['email_ok' => false, 'email_bounced_at' => now(), 'email_confirm_sent_at' => now()]);
        AuditLog::record('subscriber.bounced', null, ['marked' => $n]);

        return back()->with($n ? 'status' : 'error', $n ? "$n address(es) marked. We will not write to them again unless the member adds a new one." : 'None of those addresses belong to a member.');
    }

    public function destroy(Subscriber $subscriber)
    {
        if ($subscriber->orders()->exists()) {
            return back()->with('error', 'This person has store orders, which must be kept for the accounts. Their messages can still be stopped.');
        }
        AuditLog::record('subscriber.removed', 'subscriber '.$subscriber->id);
        $subscriber->delete();

        return back()->with('status', 'Removed. Their details are deleted.');
    }

    private function filtered(Request $request): Builder
    {
        $q = Subscriber::query();
        match ($request->query('status', 'active')) {
            'stopped' => $q->whereNotNull('unsubscribed_at'),
            'all' => $q,
            default => $q->whereNotNull('confirmed_at')->whereNull('unsubscribed_at')->where('sms_ok', true),
        };
        if (array_key_exists((string) $request->query('topic'), Subscriber::TOPICS)) {
            $q->whereJsonContains('topics', $request->query('topic'));
        }
        if ($request->query('source') === 'learner') {
            $q->where('source', 'learner');
        }
        if (array_key_exists((string) $request->query('level'), Subscriber::PROFILE['level'])) {
            $q->where('profile->level', $request->query('level'));
        }
        if (array_key_exists((string) $request->query('interest'), Subscriber::PROFILE['interests'])) {
            $q->whereJsonContains('profile->interests', $request->query('interest'));
        }
        if ($term = trim((string) $request->query('q'))) {
            $digits = preg_replace('/\D/', '', $term);
            $q->where(fn ($w) => $w->where('name', 'like', "%$term%")->orWhere('email', 'like', "%$term%")
                ->when(strlen($digits) >= 4, fn ($w) => $w->orWhere('phone', 'like', '%'.ltrim($digits, '0').'%')));
        }

        return $q;
    }

    /** Spreadsheet programs run cells that start with = + - @ as formulas. */
    private function safe($v): string
    {
        $v = (string) $v;

        return preg_match('/^[=+\-@\t\r]/', $v) ? "'".$v : $v;
    }
}

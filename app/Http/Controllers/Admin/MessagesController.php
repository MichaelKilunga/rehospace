<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CampaignDelivery;
use App\Models\CampaignMessage;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Services\Sms;
use App\Support\Access;
use App\Support\SmsText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Messages to Familia members (SMS for now). Write a draft, see who gets it and how many SMS it costs,
 * then send. Sending goes out in batches (hub:send-messages); stopped people are skipped at send time.
 */
class MessagesController extends Controller
{
    public const DAILY_LIMIT = 'subscribers.daily_limit';

    public function index()
    {
        return view('admin.messages', [
            'messages' => CampaignMessage::with('sender')->latest('id')->paginate(30),
            'sentToday' => self::sentToday(),
            'limit' => self::dailyLimit(),
            'canEdit' => Access::can('messages', 'edit'),
        ]);
    }

    public function create()
    {
        return view('admin.message-form', ['m' => new CampaignMessage(['lang' => 'all']), 'maxParts' => (int) config('hub.subscribers.max_parts')]);
    }

    public function store(Request $request)
    {
        $m = CampaignMessage::create($this->validated($request) + ['created_by' => auth()->id()]);
        AuditLog::record('message.drafted', $m->title);

        return redirect("/admin/messages/{$m->id}");
    }

    public function show(CampaignMessage $message)
    {
        $audience = $message->audience();

        return view('admin.message', [
            'm' => $message,
            'count' => $message->status === 'draft' ? (clone $audience)->count() : $message->recipients,
            'byLang' => $message->status === 'draft' ? (clone $audience)->selectRaw('lang, count(*) as n')->groupBy('lang')->pluck('n', 'lang') : collect(),
            'parts' => $message->parts(),
            'sentToday' => self::sentToday(),
            'limit' => self::dailyLimit(),
            'canEdit' => Access::can('messages', 'edit'),
            'failed' => $message->deliveries()->with('subscriber')->where('status', 'failed')->limit(20)->get(),
        ]);
    }

    public function edit(CampaignMessage $message)
    {
        abort_unless($message->status === 'draft', 404);

        return view('admin.message-form', ['m' => $message, 'maxParts' => (int) config('hub.subscribers.max_parts')]);
    }

    public function update(Request $request, CampaignMessage $message)
    {
        abort_unless($message->status === 'draft', 422);
        $message->update($this->validated($request));
        AuditLog::record('message.edited', $message->title);

        return redirect("/admin/messages/{$message->id}")->with('status', 'Draft saved.');
    }

    public function destroy(CampaignMessage $message)
    {
        abort_unless($message->status === 'draft', 422);
        AuditLog::record('message.deleted', $message->title);
        $message->delete();

        return redirect('/admin/messages')->with('status', 'Draft deleted.');
    }

    public function send(CampaignMessage $message, Sms $sms)
    {
        abort_unless($message->status === 'draft', 422);
        if ($message->parts() > (int) config('hub.subscribers.max_parts')) {
            return back()->with('error', 'The message is too long. Make it shorter first.');
        }
        $ids = $message->audience()->pluck('id');
        if ($ids->isEmpty()) {
            return back()->with('error', 'Nobody matches this message yet.');
        }
        $smsCount = $ids->count() * $message->parts();
        if (self::sentToday() + $smsCount > self::dailyLimit()) {
            return back()->with('error', "This would send $smsCount SMS; only ".max(0, self::dailyLimit() - self::sentToday()).' are left of today\'s limit.');
        }

        DB::transaction(function () use ($message, $ids) {
            $now = now();
            foreach ($ids->chunk(500) as $chunk) {
                CampaignDelivery::insert($chunk->map(fn ($id) => [
                    'campaign_message_id' => $message->id, 'subscriber_id' => $id, 'channel' => 'sms', 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                ])->all());
            }
            $message->update(['status' => 'sending', 'recipients' => $ids->count(), 'sent_by' => auth()->id(), 'sent_at' => $now]);
        });
        AuditLog::record('message.sent', $message->title, ['people' => $ids->count(), 'sms' => $smsCount]);

        if (! Access::isOwner() && $ids->count() > (int) config('hub.subscribers.staff_alert_over')) {
            $sms->owner('RehoSpace: '.(auth()->user()?->name ?? 'Staff').' is sending "'.mb_substr($message->title, 0, 40).'" to '.$ids->count().' Familia members.', 'msg-alert-'.$message->id);
        }

        return redirect("/admin/messages/{$message->id}")->with('status', 'Sending to '.$ids->count().' people. It goes out in batches over the next few minutes.');
    }

    public function limit(Request $request)
    {
        $data = $request->validate(['limit' => 'required|integer|min:0|max:100000']);
        Setting::put(self::DAILY_LIMIT, (int) $data['limit']);
        AuditLog::record('message.daily_limit', null, ['limit' => (int) $data['limit']]);

        return back()->with('status', 'Daily limit saved.');
    }

    public static function dailyLimit(): int
    {
        return (int) Setting::get(self::DAILY_LIMIT, config('hub.subscribers.daily_limit'));
    }

    /** SMS already queued or sent today (by parts), so the daily limit counts what is still going out. */
    public static function sentToday(): int
    {
        return (int) CampaignMessage::where('sent_at', '>=', now()->timezone('Africa/Dar_es_Salaam')->startOfDay()->utc())->get()
            ->sum(fn (CampaignMessage $m) => $m->recipients * $m->parts());
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'sms_text' => ['required', 'string', 'max:1000'],
            'topics' => ['nullable', 'array'],
            'topics.*' => [Rule::in(array_keys(Subscriber::TOPICS))],
            'lang' => ['required', Rule::in(['all', 'sw', 'en'])],
        ]);
        $data['topics'] = array_values(array_unique($data['topics'] ?? [])) ?: null;
        $data['learners_only'] = $request->boolean('learners_only');
        $max = (int) config('hub.subscribers.max_parts');
        $longest = max(SmsText::parts(rtrim($data['sms_text'])."\n".SmsText::stopLine('sw')), SmsText::parts(rtrim($data['sms_text'])."\n".SmsText::stopLine('en')));
        if ($longest > $max) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sms_text' => "With the stop line this is $longest SMS long. The most is $max: make it shorter."]);
        }

        return $data;
    }
}

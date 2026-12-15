<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\CampaignDelivery;
use App\Models\CampaignMessage;
use App\Models\Setting;
use App\Models\Subscriber;
use App\Services\FamiliaMail;
use App\Services\Sms;
use App\Support\Access;
use App\Support\SmsText;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Messages to Familia members, by SMS, email or both. Write a draft, see who gets it and how many SMS it costs,
 * then send. Sending goes out in batches (hub:send-messages); stopped people are skipped at send time.
 */
class MessagesController extends Controller
{
    public const DAILY_LIMIT = 'subscribers.daily_limit';

    public const EMAIL_LIMIT = 'subscribers.email_daily_limit';

    public function index()
    {
        return view('admin.messages', [
            'messages' => CampaignMessage::with('sender')->latest('id')->paginate(30),
            'sentToday' => self::sentToday(),
            'limit' => self::dailyLimit(),
            'emailOn' => FamiliaMail::enabled(),
            'emailsToday' => self::emailsToday(),
            'emailLimit' => self::emailLimit(),
            'canEdit' => Access::can('messages', 'edit'),
        ]);
    }

    public function create()
    {
        return view('admin.message-form', ['m' => new CampaignMessage(['lang' => 'all']), 'emailOn' => FamiliaMail::enabled(), 'maxParts' => (int) config('hub.subscribers.max_parts')]);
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
        $draft = $message->status === 'draft';

        return view('admin.message', [
            'm' => $message,
            'count' => $draft ? ($message->hasSms() ? (clone $audience)->count() : 0) : $message->sms_people,
            'emailCount' => $draft ? ($message->hasEmail() ? $message->audience('email')->distinct()->count('email') : 0) : $message->email_people,
            'emailOn' => FamiliaMail::enabled(),
            'emailsToday' => self::emailsToday(),
            'emailLimit' => self::emailLimit(),
            'emailHtml' => $message->hasEmail() ? FamiliaMail::html($message->email_body) : null,
            'testTo' => self::myEmail(),
            'byChannel' => $message->deliveries()->selectRaw('channel, status, count(*) as n')->groupBy('channel', 'status')->get()
                ->groupBy('channel')->map(fn ($rows) => $rows->pluck('n', 'status')),
            'byLang' => $draft && $message->hasSms() ? (clone $audience)->selectRaw('lang, count(*) as n')->groupBy('lang')->pluck('n', 'lang') : collect(),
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

        return view('admin.message-form', ['m' => $message, 'emailOn' => FamiliaMail::enabled(), 'maxParts' => (int) config('hub.subscribers.max_parts')]);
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
        if ($message->hasEmail() && ! FamiliaMail::enabled()) {
            return back()->with('error', 'This message has an email, but sending by email is switched off. Switch it on, or remove the email from the message.');
        }
        $ids = $message->hasSms() ? $message->audience()->pluck('id') : collect();
        // Two phone numbers can share an email address: it gets one copy.
        $emailIds = $message->hasEmail() ? $message->audience('email')->selectRaw('min(id) as id')->groupBy('email')->pluck('id') : collect();
        $people = $ids->concat($emailIds)->unique()->count();
        if ($people === 0) {
            return back()->with('error', 'Nobody matches this message yet.');
        }
        $smsCount = $ids->count() * $message->parts();
        if (self::sentToday() + $smsCount > self::dailyLimit()) {
            return back()->with('error', "This would send $smsCount SMS; only ".max(0, self::dailyLimit() - self::sentToday()).' are left of today\'s limit.');
        }

        if ($emailIds->isNotEmpty() && self::emailsToday() + $emailIds->count() > self::emailLimit()) {
            return back()->with('error', 'This would send '.$emailIds->count().' emails; only '.max(0, self::emailLimit() - self::emailsToday()).' are left of today\'s limit.');
        }

        DB::transaction(function () use ($message, $ids, $emailIds, $people) {
            $now = now();
            foreach (['sms' => $ids, 'email' => $emailIds] as $channel => $list) {
                foreach ($list->chunk(500) as $chunk) {
                    CampaignDelivery::insert($chunk->map(fn ($id) => [
                        'campaign_message_id' => $message->id, 'subscriber_id' => $id, 'channel' => $channel, 'status' => 'pending', 'created_at' => $now, 'updated_at' => $now,
                    ])->values()->all());
                }
            }
            $message->update(['status' => 'sending', 'recipients' => $people, 'sms_people' => $ids->count(), 'email_people' => $emailIds->count(), 'sent_by' => auth()->id(), 'sent_at' => $now]);
        });
        AuditLog::record('message.sent', $message->title, ['people' => $people, 'sms' => $smsCount, 'emails' => $emailIds->count()]);

        if (! Access::isOwner() && $people > (int) config('hub.subscribers.staff_alert_over')) {
            $sms->owner('RehoSpace: '.(auth()->user()?->name ?? 'Staff').' is sending "'.mb_substr($message->title, 0, 40).'" to '.$people.' Familia members.', 'msg-alert-'.$message->id);
        }

        return redirect("/admin/messages/{$message->id}")->with('status', 'Sending to '.$people.' people. It goes out in batches over the next few minutes.');
    }

    public function limit(Request $request)
    {
        $data = $request->validate(['limit' => 'required|integer|min:0|max:100000', 'email_limit' => 'nullable|integer|min:0|max:100000']);
        Setting::put(self::DAILY_LIMIT, (int) $data['limit']);
        if (isset($data['email_limit'])) {
            Setting::put(self::EMAIL_LIMIT, (int) $data['email_limit']);
        }
        AuditLog::record('message.daily_limit', null, ['limit' => (int) $data['limit'], 'emails' => self::emailLimit()]);

        return back()->with('status', 'Daily limit saved.');
    }

    /** One copy of the email to the person writing it, never to a member. */
    public function testEmail(CampaignMessage $message, FamiliaMail $mail)
    {
        abort_unless($message->hasEmail() && FamiliaMail::enabled(), 422);
        $to = self::myEmail();
        if (! $to) {
            return back()->with('error', 'Your account has no email address.');
        }

        return $mail->sendTest($message, $to)
            ? back()->with('status', "Test email sent to $to. If it is not in the inbox, look in Spam.")
            : back()->with('error', 'The mail server did not accept the test email.');
    }

    private static function myEmail(): ?string
    {
        return Access::isOwner() ? (config('hub.owner_email') ?: null) : auth()->user()?->email;
    }

    public static function emailLimit(): int
    {
        return (int) Setting::get(self::EMAIL_LIMIT, config('hub.mail.daily_limit'));
    }

    public static function emailsToday(): int
    {
        return (int) CampaignMessage::where('sent_at', '>=', now()->timezone('Africa/Dar_es_Salaam')->startOfDay()->utc())->sum('email_people');
    }

    public static function dailyLimit(): int
    {
        return (int) Setting::get(self::DAILY_LIMIT, config('hub.subscribers.daily_limit'));
    }

    /** SMS already queued or sent today (by parts), so the daily limit counts what is still going out. */
    public static function sentToday(): int
    {
        return (int) CampaignMessage::where('sent_at', '>=', now()->timezone('Africa/Dar_es_Salaam')->startOfDay()->utc())->get()
            ->sum(fn (CampaignMessage $m) => $m->sms_people * $m->parts());
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'sms_text' => ['nullable', 'required_without:email_body', 'string', 'max:1000'],
            'email_subject' => ['nullable', 'required_with:email_body', 'string', 'max:150'],
            'email_body' => ['nullable', 'required_with:email_subject', 'string', 'max:20000'],
            'topics' => ['nullable', 'array'],
            'topics.*' => [Rule::in(array_keys(Subscriber::TOPICS))],
            'lang' => ['required', Rule::in(['all', 'sw', 'en'])],
        ], [
            'sms_text.required_without' => 'Write an SMS, an email, or both.',
            'email_subject.required_with' => 'Give the email a subject.',
            'email_body.required_with' => 'Write the email text.',
        ]);
        $data['sms_text'] ??= null;
        $data['email_body'] ??= null;
        $data['email_subject'] = isset($data['email_subject']) ? trim(preg_replace('/\s+/', ' ', $data['email_subject'])) : null;
        $data['topics'] = array_values(array_unique($data['topics'] ?? [])) ?: null;
        $data['learners_only'] = $request->boolean('learners_only');
        if ($data['sms_text'] === null) {
            return $data;
        }
        $max = (int) config('hub.subscribers.max_parts');
        $longest = max(SmsText::parts(rtrim($data['sms_text'])."\n".SmsText::stopLine('sw')), SmsText::parts(rtrim($data['sms_text'])."\n".SmsText::stopLine('en')));
        if ($longest > $max) {
            throw \Illuminate\Validation\ValidationException::withMessages(['sms_text' => "With the stop line this is $longest SMS long. The most is $max: make it shorter."]);
        }

        return $data;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\CampaignDelivery;
use App\Models\CampaignMessage;
use App\Services\FamiliaMail;
use App\Services\Sms;
use Illuminate\Console\Command;

/** Sends waiting Familia messages (SMS and email) and email confirm links in small batches; stopped or unconfirmed people are skipped at send time. */
class SendMessages extends Command
{
    protected $signature = 'hub:send-messages';

    protected $description = 'Send waiting messages to Familia members, a batch at a time';

    public function handle(Sms $sms, FamiliaMail $mail): int
    {
        $waiting = fn (string $channel, int $limit) => CampaignDelivery::with(['message', 'subscriber'])
            ->where('status', 'pending')->where('channel', $channel)->orderBy('id')->limit($limit)->get();
        $batch = $waiting('sms', (int) config('hub.subscribers.send_per_minute'));
        if (FamiliaMail::enabled()) {   // switched off: waiting emails stay put until it is on again
            $mail->sendWaitingConfirms();
            $batch = $batch->concat($waiting('email', (int) config('hub.mail.send_per_minute')));
        }

        foreach ($batch as $d) {
            // Claim it first, so two runs never send the same SMS.
            if (CampaignDelivery::where('id', $d->id)->where('status', 'pending')->update(['status' => 'sending']) === 0) {
                continue;
            }
            $s = $d->subscriber;
            $email = $d->channel === 'email';
            if (! $s || ! $s->isActive() || ! $d->message || ! ($email ? $s->email_ok && $s->email : $s->sms_ok)) {
                $d->update(['status' => 'skipped']);

                continue;
            }
            $ok = $email ? $mail->sendCampaign($d->message, $s) : $sms->send($s->phone, $d->message->smsFor($s->lang), 'familia-msg-'.$d->campaign_message_id.'-'.$s->id);
            $d->update(['status' => $ok ? 'sent' : 'failed', 'error' => $ok ? null : ($email ? 'Email not accepted' : 'SMS not accepted'), 'sent_at' => $ok ? now() : null]);
        }

        CampaignMessage::where('status', 'sending')->get()->each(function (CampaignMessage $m) {
            $c = $m->deliveries()->selectRaw('status, count(*) as n')->groupBy('status')->pluck('n', 'status');
            $m->update([
                'sent_count' => (int) ($c['sent'] ?? 0), 'failed_count' => (int) ($c['failed'] ?? 0), 'skipped_count' => (int) ($c['skipped'] ?? 0),
                'status' => ($c['pending'] ?? 0) + ($c['sending'] ?? 0) === 0 ? 'sent' : 'sending',
            ]);
        });

        return self::SUCCESS;
    }
}

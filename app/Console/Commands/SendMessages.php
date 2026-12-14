<?php

namespace App\Console\Commands;

use App\Models\CampaignDelivery;
use App\Models\CampaignMessage;
use App\Services\Sms;
use Illuminate\Console\Command;

/** Sends waiting Familia message SMS in small batches; stopped or unconfirmed people are skipped at send time. */
class SendMessages extends Command
{
    protected $signature = 'hub:send-messages';

    protected $description = 'Send waiting messages to Familia members, a batch at a time';

    public function handle(Sms $sms): int
    {
        $batch = CampaignDelivery::with(['message', 'subscriber'])->where('status', 'pending')->orderBy('id')
            ->limit((int) config('hub.subscribers.send_per_minute'))->get();

        foreach ($batch as $d) {
            // Claim it first, so two runs never send the same SMS.
            if (CampaignDelivery::where('id', $d->id)->where('status', 'pending')->update(['status' => 'sending']) === 0) {
                continue;
            }
            $s = $d->subscriber;
            if (! $s || ! $s->isActive() || ! $s->sms_ok || ! $d->message) {
                $d->update(['status' => 'skipped']);

                continue;
            }
            $ok = $sms->send($s->phone, $d->message->smsFor($s->lang), 'familia-msg-'.$d->campaign_message_id.'-'.$s->id);
            $d->update(['status' => $ok ? 'sent' : 'failed', 'error' => $ok ? null : 'SMS not accepted', 'sent_at' => $ok ? now() : null]);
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

<?php

namespace App\Services;

use App\Models\Lead;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;

/** SMS to people who left their number: "we got it" at once, then at most three follow-ups. Nothing they typed is ever put in an SMS. */
class LeadCare
{
    /** At most this many "we got it" SMS a day, so a script filling the form cannot empty our SMS credit. */
    public const REPLIES_A_DAY = 150;

    public function __construct(private Sms $sms) {}

    public function reply(Lead $l): bool
    {
        // The form must never become a way to send many SMS to somebody.
        if (! Setting::enabled('lead_reply') || $l->country !== 'TZ' || Lead::stopped($l->phone) || ! Cache::add('lead-reply:'.$l->phone, 1, now()->addDay())) {
            return false;
        }
        $day = 'lead-replies:'.now()->format('Ymd');
        Cache::add($day, 0, now()->addDays(2));
        if (Cache::increment($day) > self::REPLIES_A_DAY) {
            return false;
        }

        return $this->sms->send($l->phone, $l->lang === 'en'
            ? 'RehoSpace: thank you, we got your request and will call you in office hours (Monday to Saturday). In a hurry? WhatsApp 0745 814 072.'
            : 'RehoSpace: Asante, tumepata ombi lako. Tutakupigia saa za kazi (Jumatatu hadi Jumamosi). Una haraka? WhatsApp 0745 814 072.', 'lead-reply-'.$l->id);
    }

    /** Start the day 1, 3 and 7 follow-ups for this request. Only Tanzanian numbers get SMS. */
    public function plan(Lead $l): void
    {
        if (Setting::enabled('lead_followups') && $l->country === 'TZ' && $l->source !== 'agent' && ! Lead::stopped($l->phone)) {
            // One series per number: a new request starts again, the old one ends.
            Lead::where('phone', $l->phone)->where('id', '!=', $l->id)->update(['followup_at' => null]);
            $l->update(['followup_at' => $this->at($l, 0)]);
        }
    }

    public function sendDue(): int
    {
        if (! Setting::enabled('lead_followups')) {
            return 0;
        }
        $n = 0;
        foreach (Lead::where('status', 'new')->whereNotNull('followup_at')->where('followup_at', '<=', now())->orderBy('followup_at')->limit(50)->get() as $l) {
            $step = (int) $l->followups_sent;
            $next = isset(Lead::FOLLOWUP_DAYS[$step + 1]) ? $this->at($l, $step + 1) : null;
            // Claim it first, so two runs never send the same SMS.
            if (Lead::whereKey($l->id)->where('status', 'new')->where('followups_sent', $step)->whereNotNull('followup_at')
                ->update(['followups_sent' => $step + 1, 'followup_at' => $next]) === 0) {
                continue;
            }
            if (Lead::stopped($l->phone) || $this->answered($l)) {
                Lead::whereKey($l->id)->update(['followup_at' => null]);

                continue;
            }
            $n += $this->sms->send($l->phone, $this->text($l, $step), 'lead-'.$l->id.'-f'.($step + 1)) ? 1 : 0;
        }

        return $n;
    }

    /** They bought, or we already spoke to them about another request. */
    private function answered(Lead $l): bool
    {
        return Lead::where('phone', $l->phone)->where('id', '!=', $l->id)->whereIn('status', ['won', 'contacted'])->where('updated_at', '>=', $l->created_at)->exists();
    }

    private function at(Lead $l, int $step): \Illuminate\Support\Carbon
    {
        return $l->created_at->copy()->timezone('Africa/Dar_es_Salaam')->addDays(Lead::FOLLOWUP_DAYS[$step])->setTime(10, 0)->utc();
    }

    public function text(Lead $l, int $step): string
    {
        $sw = $l->lang !== 'en';
        $site = preg_replace('#^https?://#', '', rtrim((string) config('site.url'), '/'));
        $app = in_array($l->product, ['rehopos', 'pillpointone'], true);
        $start = match (true) {
            $app => "$site".($sw ? '/sw' : '').'/download/'.$l->product,
            $l->product === 'daycare' => 'daycare.rehospace.com',
            $l->product === 'pushsms' => 'pushsms.rehospace.com',
            default => $site.($sw ? '/sw/suluhisho' : '/solutions'),
        };
        $name = Lead::PRODUCT_NAMES[$l->product] ?? null;
        $help = $l->source === 'download';
        $msg = match ($step) {
            0 => $help
                ? ($sw ? "Umeshafungua $name? Ukikwama popote, WhatsApp 0745 814 072 tukusaidie kuanza." : "Have you opened $name yet? If you are stuck, WhatsApp 0745 814 072 and we will help you start.")
                : ($sw ? 'Bado unahitaji msaada? Tuandikie muda mzuri wa kukupigia: WhatsApp 0745 814 072.' : 'Do you still need help? Tell us a good time to call: WhatsApp 0745 814 072.'),
            1 => $sw ? 'Jaribu bila malipo, uone kama '.($name ?: 'mfumo').' unakufaa: '.$start : 'Try it free and see if '.($name ?: 'the system').' suits you: '.$start,
            default => $sw ? 'Huu ni ujumbe wetu wa mwisho kuhusu ombi lako. Ukiwa tayari, tupo: WhatsApp 0745 814 072.' : 'This is our last message about your request. When you are ready, we are here: WhatsApp 0745 814 072.',
        };
        if ($step === 1 && ! $name) {
            $msg = $sw ? 'Ona mfumo unaofaa biashara yako hapa: '.$start : 'See the system that suits your business: '.$start;
        }

        return "RehoSpace: $msg ".($sw ? 'Acha: ' : 'Stop: ')."$site/x/".$l->stopCode();
    }
}

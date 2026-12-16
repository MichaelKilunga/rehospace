<?php

namespace App\Console\Commands;

use App\Models\Lead;
use App\Models\Setting;
use App\Services\LeadCare;
use App\Services\Sms;
use Illuminate\Console\Command;

/** Hourly: tell the owner about people nobody called for a day, and send due follow-up SMS (switch "lead_followups"). */
class LeadWatch extends Command
{
    protected $signature = 'hub:lead-watch';

    protected $description = 'Remind the owner about unanswered leads and send due follow-up SMS';

    public function handle(LeadCare $care, Sms $sms): int
    {
        $hour = (int) now()->timezone('Africa/Dar_es_Salaam')->format('G');
        if ($hour < 9 || $hour >= 18) {
            return self::SUCCESS;
        }

        if (Setting::enabled('leads_sms')) {
            $late = Lead::toCall()->whereNull('reminded_at')->where('created_at', '<=', now()->subDay())->limit(50)->get();
            if ($late->isNotEmpty()) {
                $who = $late->take(3)->map(fn ($l) => trim(mb_substr((string) ($l->business ?: $l->name), 0, 20).' +'.$l->phone))->implode(', ');
                $text = 'RehoSpace: '.$late->count().' '.($late->count() === 1 ? 'person has' : 'people have').' waited more than a day for a call: '.$who.($late->count() > 3 ? '...' : '').'. rehospace.com/admin';
                if ($sms->owner($text, 'lead-late-'.now()->format('YmdH'))) {
                    Lead::whereIn('id', $late->pluck('id'))->update(['reminded_at' => now()]);
                }
            }
        }

        $this->info($care->sendDue().' follow-up(s) sent');

        return self::SUCCESS;
    }
}

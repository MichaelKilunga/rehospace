<?php

namespace App\Console\Commands;

use App\Models\AcademyLearner;
use App\Models\AcademyTrack;
use App\Models\Setting;
use App\Services\Sms;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

/**
 * Reho Academy SMS reminders: the weekly live class about an hour before (to the parent for children,
 * one SMS per phone per class), and renewals 3 days before and on the day access ends (09:00).
 */
class AcademyRemind extends Command
{
    protected $signature = 'hub:academy-remind {--renewals : Send renewal reminders instead of class reminders}';

    protected $description = 'Send Reho Academy class and renewal reminders by SMS';

    public function handle(Sms $sms): int
    {
        if (! Setting::enabled('academy')) {
            return self::SUCCESS;
        }

        return $this->option('renewals') ? $this->renewals($sms) : $this->classes($sms);
    }

    private function classes(Sms $sms): int
    {
        $now = CarbonImmutable::now(AcademyTrack::TZ);
        foreach (AcademyTrack::where('active', true)->whereNotNull('live_day')->get() as $t) {
            $at = $t->nextLive($now);
            // From 65 to 45 minutes before the class.
            if (! $at || $at->lessThan($now->addMinutes(45)) || $at->greaterThan($now->addMinutes(65))) {
                continue;
            }
            $learners = AcademyLearner::with('owner')->where('academy_track_id', $t->id)->where('active', true)->where('paid_until', '>', now())->get();
            foreach ($learners->groupBy(fn ($l) => $l->owner->phone) as $phone => $group) {
                if (! Cache::add('academy-live:'.$t->id.':'.$at->format('YmdHi').':'.$phone, 1, now()->addDays(2))) {
                    continue;
                }
                $sw = $group->first()->owner->lang !== 'en';
                $who = $group->first()->is_child ? $group->pluck('first_name')->implode(', ').': ' : '';
                $msg = $sw
                    ? "Reho Academy: {$who}darasa la {$t->name_sw} linaanza leo saa ".$at->format('H:i').'.'.($t->meet_url ? ' Ingia: '.$t->meet_url : '')
                    : "Reho Academy: {$who}the {$t->name_en} class starts today at ".$at->format('H:i').'.'.($t->meet_url ? ' Join: '.$t->meet_url : '');
                $sms->send($phone, $msg, 'academy-live-'.$t->id.'-'.$at->format('YmdHi'));
            }
        }

        return self::SUCCESS;
    }

    private function renewals(Sms $sms): int
    {
        $today = CarbonImmutable::now(AcademyTrack::TZ)->startOfDay();
        foreach ([3, 0] as $days) {
            $from = $today->addDays($days);
            $learners = AcademyLearner::with(['owner', 'track'])->where('active', true)
                ->whereBetween('paid_until', [$from->utc(), $from->endOfDay()->utc()])->get();
            foreach ($learners->groupBy('subscriber_id') as $group) {
                $owner = $group->first()->owner;
                if (! Cache::add('academy-renew:'.$owner->id.':'.$from->format('Ymd'), 1, now()->addDays(5))) {
                    continue;
                }
                $sw = $owner->lang !== 'en';
                $names = $group->map(fn ($l) => $l->is_child ? $l->first_name : ($sw ? 'wewe' : 'you'))->implode(', ');
                $when = $days === 0 ? ($sw ? 'leo' : 'today') : ($sw ? 'tarehe '.$from->format('d/m') : 'on '.$from->format('d/m'));
                $sms->send($owner->phone, $sw
                    ? "Reho Academy: masomo ya {$names} yanaisha {$when}. Lipia hapa ili yaendelee: rehospace.com/sw/academy/account"
                    : "Reho Academy: lessons for {$names} end {$when}. Renew here to keep learning: rehospace.com/academy/account",
                    'academy-renew-'.$owner->id.'-'.$from->format('Ymd'));
            }
        }

        return self::SUCCESS;
    }
}

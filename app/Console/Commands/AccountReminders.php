<?php

namespace App\Console\Commands;

use App\Models\CustomerProduct;
use App\Models\Setting;
use App\Services\Sms;
use App\Support\Phone;
use Illuminate\Console\Command;

/**
 * "Kifurushi chako kinaisha": an SMS 7 days and 1 day before a product in a RehoSpace account ends.
 * Switch "account_reminders" (off). Once per product, per day count, per expiry date; never to an account on hold
 * or a customer who turned reminders off. The apps' own reminders keep working: this one points to the account.
 */
class AccountReminders extends Command
{
    protected $signature = 'hub:account-reminders';

    protected $description = 'SMS customers whose RehoSpace products end in 7 days or 1 day';

    public const DAYS = [7, 1];

    public function handle(Sms $sms): int
    {
        if (! Setting::enabled('accounts') || ! Setting::enabled('account_reminders')) {
            return self::SUCCESS;
        }
        $sent = 0;
        foreach (self::DAYS as $days) {
            $day = now('Africa/Dar_es_Salaam')->addDays($days);
            CustomerProduct::with('customer')
                ->whereIn('status', ['active', 'trial'])
                ->whereBetween('expires_at', [$day->copy()->startOfDay()->utc(), $day->copy()->endOfDay()->utc()])
                ->whereHas('customer', fn ($c) => $c->where('blocked', false)->where('reminders_off', false))
                ->each(function (CustomerProduct $p) use ($sms, $days, &$sent) {
                    $key = $days.':'.$p->expires_at->timezone('Africa/Dar_es_Salaam')->format('Y-m-d');
                    if ($p->reminded_key === $key) {
                        return;
                    }
                    $sw = $p->customer->lang !== 'en';
                    $name = $p->productName().($p->label ? ' ('.mb_strimwidth($p->label, 0, 30, '…').')' : '');
                    $date = $p->expires_at->timezone('Africa/Dar_es_Salaam')->format('d/m/Y');
                    $link = rtrim((string) config('site.url', 'https://rehospace.com'), '/').($sw ? '/sw' : '').'/account';
                    $text = $sw
                        ? ($days === 1 ? "RehoSpace: $name kinaisha kesho $date. Lipia leo usikatiwe huduma: $link" : "RehoSpace: $name kinaisha $date (siku $days). Lipia mapema: $link")
                        : ($days === 1 ? "RehoSpace: $name ends tomorrow, $date. Renew today to keep it running: $link" : "RehoSpace: $name ends on $date ($days days). Renew early: $link");
                    if ($sms->send($p->customer->phone, $text, "acct-remind-{$p->id}-$key")) {
                        $p->forceFill(['reminded_key' => $key])->save();
                        $sent++;
                    }
                });
        }
        $this->info("Sent $sent reminders.");

        return self::SUCCESS;
    }
}

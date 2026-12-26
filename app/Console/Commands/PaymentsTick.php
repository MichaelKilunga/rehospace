<?php

namespace App\Console\Commands;

use App\Services\HubPayments;
use Illuminate\Console\Command;

/** Central payments: follow app payments whose Snippe webhook was missed, and retell apps that did not answer. */
class PaymentsTick extends Command
{
    protected $signature = 'hub:payments-tick';

    protected $description = 'Follow central (app) payments and tell the apps when they end';

    public function handle(HubPayments $payments): int
    {
        $r = $payments->tick();
        if ($r['synced'] || $r['told']) {
            $this->info("followed {$r['synced']}, told {$r['told']}");
        }

        return self::SUCCESS;
    }
}

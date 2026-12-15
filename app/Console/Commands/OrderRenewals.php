<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\ClientOrders;
use Illuminate\Console\Command;

/** Support contracts: two weeks before one ends, the client gets the next payment link by SMS. */
class OrderRenewals extends Command
{
    protected $signature = 'hub:order-renewals';

    protected $description = 'Send payment links for support contracts that end within 14 days';

    public function handle(ClientOrders $orders): int
    {
        if (Setting::enabled('client_orders')) {
            $this->info($orders->renewals().' renewal(s) sent');
        }

        return self::SUCCESS;
    }
}

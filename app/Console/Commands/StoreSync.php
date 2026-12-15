<?php

namespace App\Console\Commands;

use App\Models\StoreOrder;
use App\Services\Store;
use Illuminate\Console\Command;

/** Store payments: asks Snippe about recent pending orders (in case a webhook was missed) and closes old ones. */
class StoreSync extends Command
{
    protected $signature = 'hub:store-sync';

    protected $description = 'Check pending learning-store payments with Snippe';

    public function handle(Store $store): int
    {
        StoreOrder::where('status', 'pending')->where('created_at', '>=', now()->subHours(2))
            ->where('created_at', '<=', now()->subMinute())->orderBy('id')->limit(50)->get()
            ->each(fn (StoreOrder $o) => $store->sync($o));

        // Over two hours and still not paid: the phone prompt is long gone.
        StoreOrder::where('status', 'pending')->where('created_at', '<', now()->subHours(2))->update(['status' => 'expired']);

        // Reho Academy payments: the same rules.
        $billing = app(\App\Services\AcademyBilling::class);
        \App\Models\AcademyOrder::where('status', 'pending')->where('created_at', '>=', now()->subHours(2))
            ->where('created_at', '<=', now()->subMinute())->orderBy('id')->limit(50)->get()
            ->each(fn ($o) => $billing->sync($o));
        \App\Models\AcademyOrder::where('status', 'pending')->where('created_at', '<', now()->subHours(2))->update(['status' => 'expired']);

        // Programme payments.
        $programmes = app(\App\Services\Programmes::class);
        \App\Models\ProgrammePayment::where('status', 'pending')->where('created_at', '>=', now()->subHours(2))
            ->where('created_at', '<=', now()->subMinute())->orderBy('id')->limit(50)->get()
            ->each(fn ($p) => $programmes->sync($p));
        \App\Models\ProgrammePayment::where('status', 'pending')->where('created_at', '<', now()->subHours(2))->update(['status' => 'expired']);

        // Client orders.
        $clients = app(\App\Services\ClientOrders::class);
        \App\Models\ClientPayment::where('status', 'pending')->where('created_at', '>=', now()->subHours(2))
            ->where('created_at', '<=', now()->subMinute())->orderBy('id')->limit(50)->get()
            ->each(fn ($p) => $clients->sync($p));
        \App\Models\ClientPayment::where('status', 'pending')->where('created_at', '<', now()->subHours(2))->update(['status' => 'expired']);

        return self::SUCCESS;
    }
}

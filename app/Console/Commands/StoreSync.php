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

        return self::SUCCESS;
    }
}

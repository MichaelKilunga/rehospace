<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Programmes;
use Illuminate\Console\Command;

/** Programmes: payment reminders 2 days before the deadline, and releasing places not paid in time. */
class ProgrammesTick extends Command
{
    protected $signature = 'hub:programmes-tick';

    protected $description = 'Remind accepted applicants to pay and release unpaid places';

    public function handle(Programmes $programmes): int
    {
        if (Setting::enabled('programmes')) {
            $programmes->tick();
        }

        return self::SUCCESS;
    }
}

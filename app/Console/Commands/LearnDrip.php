<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Learning;
use Illuminate\Console\Command;

/** Free courses by SMS: sends each learner's next lesson when it is due (daytime only). */
class LearnDrip extends Command
{
    protected $signature = 'hub:learn-drip';

    protected $description = 'Send due lessons to learners taking free courses by SMS';

    public function handle(Learning $learning): int
    {
        if (Setting::enabled('learning')) {
            $this->info($learning->drip().' lesson(s) sent');
        }

        return self::SUCCESS;
    }
}

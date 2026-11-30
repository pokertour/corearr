<?php

namespace App\Jobs;

use App\Services\Notifications\StackMonitor;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class MonitorMediaStack implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $uniqueFor = 120;

    public function handle(StackMonitor $monitor): void
    {
        $monitor->run();
    }
}

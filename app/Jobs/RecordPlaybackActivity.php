<?php

namespace App\Jobs;

use App\Models\PlaybackSession;
use App\Services\MediaStack\PlaybackRecorder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class RecordPlaybackActivity implements ShouldQueue
{
    use Queueable;

    public function handle(PlaybackRecorder $recorder): void
    {
        $recorder->record();

        PlaybackSession::where('started_at', '<', now()->subDays((int) config('corearr.playback_retention_days', 365)))->delete();
    }
}

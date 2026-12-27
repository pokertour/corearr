<?php

use App\Jobs\MonitorMediaStack;
use App\Jobs\RecordPlaybackActivity;
use App\Jobs\RecordQbittorrentSpeedSample;
use App\Jobs\SendReleaseDayNotifications;
use Illuminate\Foundation\Inspiring;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

$qbitSampleEvery = max(1, min(60, (int) config('corearr.qbittorrent_speed_sample_interval_minutes', 5)));
$qbitSampleCron = $qbitSampleEvery === 60 ? '0 * * * *' : '*/'.$qbitSampleEvery.' * * * *';

Schedule::call(static function (): void {
    dispatch_sync(new RecordQbittorrentSpeedSample);
})
    ->name('record-qbittorrent-speed-sample')
    ->cron($qbitSampleCron)
    ->withoutOverlapping(15);

Schedule::call(static function (): void {
    dispatch_sync(new MonitorMediaStack);
})
    ->name('monitor-media-stack')
    ->everyTwoMinutes()
    ->withoutOverlapping(10);

Schedule::call(static function (): void {
    DatabaseNotification::query()->where('created_at', '<', now()->subDays(30))->delete();
})
    ->name('prune-old-notifications')
    ->daily();

Schedule::call(static function (): void {
    dispatch_sync(new RecordPlaybackActivity);
})
    ->name('record-playback-activity')
    ->everyMinute()
    ->withoutOverlapping(5);

Schedule::call(static function (): void {
    dispatch_sync(new SendReleaseDayNotifications);
})
    ->name('release-day-notifications')
    ->dailyAt((string) config('corearr.release_notification_time', '09:00'))
    ->timezone((string) config('app.timezone'))
    ->withoutOverlapping(30);

// Retry Logivelle deliveries that failed during an outage (only when LOGIVELLE_BUFFER is set).
Schedule::command('logivelle:flush --limit=20')
    ->everyMinute()
    ->withoutOverlapping()
    ->when(static fn (): bool => (bool) config('logivelle.enabled') && filled(config('logivelle.buffer')));

<?php

use App\Enums\NotificationCategory;
use App\Models\ServiceSetting;
use App\Models\User;
use App\Services\MediaStack\MediaStackService;
use App\Services\Notifications\StackMonitor;

function torrents(array $completed, array $downloading = []): array
{
    $torrents = [];
    foreach ($completed as $hash => $name) {
        $torrents[$hash] = ['name' => $name, 'progress' => 1];
    }
    foreach ($downloading as $hash => $name) {
        $torrents[$hash] = ['name' => $name, 'progress' => 0.4];
    }

    return ['torrents' => $torrents];
}

beforeEach(function () {
    ServiceSetting::create(['service_name' => 'qbittorrent', 'base_url' => 'http://qbit.local', 'is_active' => true]);
    $this->user = User::factory()->create();
});

test('the first run only records a baseline', function () {
    $this->mock(MediaStackService::class)
        ->shouldReceive('getQbitData')->once()->andReturn(torrents(['a' => 'Old Movie']));

    app(StackMonitor::class)->run();

    expect($this->user->notifications()->count())->toBe(0);
});

test('a torrent reaching 100% triggers a download notification', function () {
    $this->mock(MediaStackService::class)
        ->shouldReceive('getQbitData')->twice()->andReturn(
            torrents(['a' => 'Old Movie'], ['b' => 'New Episode']),
            torrents(['a' => 'Old Movie', 'b' => 'New Episode']),
        );

    app(StackMonitor::class)->run();
    app(StackMonitor::class)->run();

    $notifications = $this->user->notifications()->get();

    expect($notifications)->toHaveCount(1)
        ->and($notifications->first()->data['category'])->toBe(NotificationCategory::DownloadCompleted->value)
        ->and($notifications->first()->data['body'])->toBe('New Episode');
});

test('an unreachable qbittorrent keeps the previous baseline', function () {
    $this->mock(MediaStackService::class)
        ->shouldReceive('getQbitData')->times(3)->andReturn(
            torrents(['a' => 'Old Movie']),
            [],
            torrents(['a' => 'Old Movie']),
        );

    app(StackMonitor::class)->run();
    app(StackMonitor::class)->run();
    app(StackMonitor::class)->run();

    expect($this->user->notifications()->count())->toBe(0);
});

test('low disk space is notified once when crossing the threshold', function () {
    ServiceSetting::where('service_name', 'qbittorrent')->delete();
    ServiceSetting::create(['service_name' => 'radarr', 'base_url' => 'http://radarr.local', 'api_key' => 'k', 'is_active' => true]);
    config(['corearr.disk_space_alert_percent' => 10]);

    $disk = fn (int $free) => ['radarr' => ['disk' => ['free' => $free, 'total' => 100, 'path' => '/movies']]];

    $this->mock(MediaStackService::class)
        ->shouldReceive('getArrStats')->times(3)->andReturn($disk(50), $disk(5), $disk(4));

    app(StackMonitor::class)->run();
    app(StackMonitor::class)->run();
    app(StackMonitor::class)->run();

    $notifications = $this->user->notifications()->get();

    expect($notifications)->toHaveCount(1)
        ->and($notifications->first()->data['category'])->toBe(NotificationCategory::DiskSpaceLow->value)
        ->and($notifications->first()->data['body'])->toContain('/movies');
});

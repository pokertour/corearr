<?php

use App\Models\ServiceSetting;
use App\Models\User;
use App\Services\MediaStack\MediaStackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('guests are redirected to the login page', function () {
    $response = $this->get(route('dashboard'));
    $response->assertRedirect(route('login'));
});

test('authenticated users can visit the dashboard', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $response = $this->get(route('dashboard'));
    $response->assertOk();
});

test('authenticated users can persist dashboard widget preferences', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    $component = Livewire::test('dashboard')
        ->call('toggleWidget', 'qbit_downloads_count');

    $user->refresh();
    expect(data_get($user->dashboard_preferences, 'widgets.qbit_downloads_count'))->toBeFalse();

    $component->call('resetDashboardPreferences');

    $user->refresh();
    expect(data_get($user->dashboard_preferences, 'widgets'))->toBe([])
        ->and(data_get($user->dashboard_preferences, 'order'))->toBeArray();
});

test('authenticated users can persist dashboard widget order', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('dashboard')->call('moveWidgetDown', 'qbit_downloads_count');

    $user->refresh();
    $order = data_get($user->dashboard_preferences, 'order', []);

    expect($order[0] ?? null)->toBe('qbit_download_speed')
        ->and($order[1] ?? null)->toBe('qbit_downloads_count');
});

test('dashboard shows an alert when an indexer is unavailable', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    ServiceSetting::create([
        'service_name' => 'prowlarr',
        'base_url' => 'http://prowlarr.local',
        'api_key' => 'test-key',
        'is_active' => true,
    ]);

    $this->mock(MediaStackService::class, function ($mock): void {
        $mock->shouldReceive('getArrStats')->once()->andReturn([]);
        $mock->shouldReceive('getIndexers')->once()->andReturn([
            [
                'id' => 1,
                'name' => 'Indexer HS',
                'enable' => true,
                'message' => 'Connection timed out',
            ],
            [
                'id' => 2,
                'name' => 'Indexer OK',
                'enable' => true,
            ],
            [
                'id' => 3,
                'name' => 'Indexer Failing',
                'enable' => true,
            ],
        ]);
        $mock->shouldReceive('getIndexersStatus')->once()->andReturn([
            [
                'indexerId' => 3,
                'disabledTill' => '2026-06-12T08:52:52Z',
                'mostRecentFailure' => '2026-06-11T08:52:52Z',
                'initialFailure' => '2026-05-19T06:30:58Z',
            ],
        ]);
    });

    Livewire::test('dashboard')
        ->assertSee(__('messages.indexer_unavailable_alert_title'))
        ->assertSee('Indexer HS')
        ->assertSee('Indexer Failing')
        ->assertDontSee('Indexer OK');
});

test('dashboard live stats refresh updates qbittorrent figures', function () {
    $this->actingAs(User::factory()->create());
    ServiceSetting::create(['service_name' => 'qbittorrent', 'base_url' => 'http://qbit.local', 'is_active' => true]);

    $this->mock(MediaStackService::class, function ($mock): void {
        $mock->shouldReceive('getArrStats')->andReturn([]);
        $mock->shouldReceive('getQbitData')->andReturn(
            ['server_state' => ['dl_info_speed' => 1000], 'torrents' => ['a' => ['size' => 10, 'state' => 'downloading']]],
            ['server_state' => ['dl_info_speed' => 5000], 'torrents' => ['a' => ['size' => 10, 'state' => 'downloading'], 'b' => ['size' => 20, 'state' => 'uploading']]],
        );
    });

    Livewire::test('dashboard')
        ->assertSet('stats.dl_speed', 1000)
        ->assertSeeHtml('wire:poll.10s.visible="refreshLiveStats"')
        ->call('refreshLiveStats')
        ->assertSet('stats.dl_speed', 5000)
        ->assertSet('stats.count', 2);
});

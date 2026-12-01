<?php

use App\Enums\StackAction;
use App\Models\ServiceSetting;
use App\Models\User;
use App\Services\MediaStack\StackActionService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());

    ServiceSetting::create(['service_name' => 'sonarr', 'base_url' => 'http://sonarr.local', 'api_key' => 'sonarr-key', 'is_active' => true]);
    ServiceSetting::create(['service_name' => 'jellyfin', 'base_url' => 'http://jellyfin.local', 'api_key' => 'jf-key', 'is_active' => true]);
});

test('arr actions send the matching command', function () {
    Http::fake(['sonarr.local/*' => Http::response(['id' => 1], 201)]);

    $result = app(StackActionService::class)->run(StackAction::SonarrRefresh);

    expect($result['success'])->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://sonarr.local/api/v3/command'
        && $request->method() === 'POST'
        && $request['name'] === 'RefreshSeries'
        && $request->hasHeader('X-Api-Key', 'sonarr-key'));
});

test('the media server library scan hits the refresh endpoint', function () {
    Http::fake(['jellyfin.local/*' => Http::response(null, 204)]);

    expect(app(StackActionService::class)->run(StackAction::MediaServerLibraryScan)['success'])->toBeTrue();

    Http::assertSent(fn (Request $request) => $request->url() === 'http://jellyfin.local/Library/Refresh'
        && str_contains($request->header('Authorization')[0] ?? '', 'Token="jf-key"'));
});

test('actions for unconfigured services are refused without any request', function () {
    Http::fake();

    $result = app(StackActionService::class)->run(StackAction::RadarrRssSync);

    expect($result['success'])->toBeFalse();
    Http::assertNothingSent();
});

test('the actions page only lists actions of configured services', function () {
    Http::fake(['*' => Http::response([], 200)]);

    $this->get(route('actions'))
        ->assertOk()
        ->assertSee(StackAction::SonarrRssSync->label())
        ->assertSee(StackAction::MediaServerLibraryScan->label())
        ->assertDontSee(StackAction::QbitPauseAll->label());
});

test('actions can be run from the page and unknown actions are rejected', function () {
    Http::fake(['*' => Http::response([], 201)]);

    Livewire::test('actions')
        ->call('run', StackAction::SonarrRssSync->value)
        ->assertDispatched('notify');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v3/command') && $request['name'] === 'RssSync');

    Livewire::test('actions')->call('run', 'sonarr.drop_database')->assertNotFound();
});

test('the command palette runner executes actions', function () {
    Http::fake(['*' => Http::response([], 201)]);

    Livewire::test('components.action-runner')
        ->dispatch('run-stack-action', action: StackAction::SonarrBackup->value)
        ->assertDispatched('notify');

    Http::assertSent(fn (Request $request) => $request['name'] === 'Backup');
});

test('recent arr commands are listed in the task queue', function () {
    Http::fake([
        'sonarr.local/api/v3/command' => Http::response([
            ['commandName' => 'Refresh Series', 'status' => 'started', 'started' => now()->toIso8601String()],
        ]),
        '*' => Http::response([], 200),
    ]);

    expect(app(StackActionService::class)->recentCommands())
        ->toHaveCount(1)
        ->sequence(fn ($command) => $command->service->toBe('sonarr')->status->toBe('started'));
});

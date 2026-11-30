<?php

use App\Enums\NotificationCategory;
use App\Http\Controllers\ArrWebhookController;
use App\Models\ServiceSetting;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    ServiceSetting::create(['service_name' => 'jellyseerr', 'base_url' => 'http://seerr.local', 'api_key' => 'seerr-key', 'is_active' => true]);
});

function seerrResults(): array
{
    return [
        'page' => 1,
        'totalPages' => 3,
        'results' => [
            ['id' => 693134, 'mediaType' => 'movie', 'title' => 'Dune: Part Two', 'releaseDate' => '2024-02-27', 'posterPath' => '/dune.jpg', 'voteAverage' => 8.2],
            ['id' => 95396, 'mediaType' => 'tv', 'name' => 'Severance', 'firstAirDate' => '2022-02-17', 'mediaInfo' => ['status' => 5]],
            ['id' => 1, 'mediaType' => 'person', 'name' => 'Someone'],
        ],
    ];
}

test('the requests page shows trending titles without people', function () {
    Http::fake(['seerr.local/api/v1/discover/trending*' => Http::response(seerrResults()), '*' => Http::response([])]);

    Livewire::test('requests')
        ->assertSet('totalPages', 3)
        ->assertSee('Dune: Part Two')
        ->assertSee('Severance')
        ->assertDontSee('Someone');
});

test('searching queries jellyseerr with an encoded term', function () {
    Http::fake(['seerr.local/*' => Http::response(seerrResults())]);

    Livewire::test('requests')->set('query', 'dune & co');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/api/v1/search?query=dune%20%26%20co')
        && $request->hasHeader('X-Api-Key', 'seerr-key'));
});

test('a movie can be requested', function () {
    Http::fake([
        'seerr.local/api/v1/request' => Http::response(['id' => 10], 201),
        'seerr.local/*' => Http::response(seerrResults()),
    ]);

    Livewire::test('requests')
        ->call('select', 0)
        ->assertSet('selected.title', 'Dune: Part Two')
        ->call('submitRequest')
        ->assertSet('selected', null)
        ->assertSet('results.0.status', 2);

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && $request->url() === 'http://seerr.local/api/v1/request'
        && $request['mediaType'] === 'movie'
        && $request['mediaId'] === 693134);
});

test('series requests send the chosen seasons', function () {
    Http::fake([
        'seerr.local/api/v1/request' => Http::response(['id' => 11], 201),
        'seerr.local/api/v1/tv/95396*' => Http::response(['seasons' => [['seasonNumber' => 0, 'name' => 'Specials'], ['seasonNumber' => 1, 'name' => 'Season 1', 'episodeCount' => 9], ['seasonNumber' => 2, 'name' => 'Season 2', 'episodeCount' => 10]]]),
        'seerr.local/*' => Http::response(seerrResults()),
    ]);

    Livewire::test('requests')
        ->call('select', 1)
        ->assertCount('seasons', 2)
        ->set('selectedSeasons', [2])
        ->call('submitRequest');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST'
        && str_ends_with($request->url(), '/api/v1/request')
        && $request['mediaType'] === 'tv'
        && $request['seasons'] === [2]);
});

test('pending requests can be approved', function () {
    Http::fake([
        'seerr.local/api/v1/request/42/approve' => Http::response(['id' => 42]),
        'seerr.local/api/v1/request?*' => Http::response(['pageInfo' => ['results' => 1], 'results' => [
            ['id' => 42, 'status' => 1, 'media' => ['mediaType' => 'movie', 'tmdbId' => 693134, 'status' => 2], 'requestedBy' => ['displayName' => 'Alice'], 'createdAt' => now()->toIso8601String()],
        ]]),
        'seerr.local/api/v1/movie/693134' => Http::response(['title' => 'Dune: Part Two', 'releaseDate' => '2024-02-27']),
        'seerr.local/*' => Http::response(['pending' => 1]),
    ]);

    Livewire::test('requests')
        ->set('tab', 'requests')
        ->assertSee('Dune: Part Two')
        ->assertSee('Alice')
        ->call('moderate', 42, 'approve')
        ->assertDispatched('notify');

    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_ends_with($request->url(), '/api/v1/request/42/approve'));
});

test('unknown moderation decisions are rejected', function () {
    Http::fake(['*' => Http::response([])]);

    Livewire::test('requests')->call('moderate', 42, 'delete-everything')->assertNotFound();
});

test('a jellyseerr pending request webhook notifies users', function () {
    $token = ArrWebhookController::token();

    $this->postJson("/webhooks/jellyseerr/$token", [
        'notification_type' => 'MEDIA_PENDING',
        'subject' => 'Dune: Part Two (2024)',
        'request' => ['requestedBy_username' => 'alice'],
    ])->assertOk();

    $notification = $this->user->notifications()->first();

    expect($notification->data['category'])->toBe(NotificationCategory::MediaRequested->value)
        ->and($notification->data['body'])->toContain('Dune: Part Two (2024)')
        ->and($notification->data['body'])->toContain('alice');
});

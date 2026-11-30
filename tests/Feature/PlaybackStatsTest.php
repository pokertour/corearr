<?php

use App\Enums\PlayMethod;
use App\Models\PlaybackSession;
use App\Models\ServiceSetting;
use App\Models\User;
use App\Services\MediaStack\PlaybackRecorder;
use App\Services\MediaStack\PlaybackStats;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

function jellyfinSession(bool $paused = false, string $method = 'DirectPlay'): array
{
    return [[
        'Id' => 'session-1',
        'UserName' => 'alice',
        'Client' => 'Jellyfin Web',
        'DeviceName' => 'Chrome',
        'PlayState' => ['PositionTicks' => 600 * 10_000_000, 'IsPaused' => $paused, 'PlayMethod' => $method],
        'NowPlayingItem' => ['Id' => 'item-1', 'Name' => 'Hello, Ms. Cobel', 'Type' => 'Episode', 'SeriesName' => 'Severance', 'ParentIndexNumber' => 1, 'IndexNumber' => 2, 'RunTimeTicks' => 3000 * 10_000_000],
    ]];
}

beforeEach(function () {
    ServiceSetting::create(['service_name' => 'jellyfin', 'base_url' => 'http://jellyfin.local', 'api_key' => 'jf', 'is_active' => true]);
});

test('live sessions are recorded and watch time accumulates while playing', function () {
    Http::fake(['jellyfin.local/Sessions' => Http::sequence()
        ->push(jellyfinSession())
        ->push(jellyfinSession(method: 'Transcode'))
        ->push(jellyfinSession(paused: true))
        ->push(jellyfinSession(paused: true)),
    ]);

    $this->travelTo(now()->startOfMinute());
    app(PlaybackRecorder::class)->record();
    $this->travel(60)->seconds();
    app(PlaybackRecorder::class)->record();
    $this->travel(60)->seconds();
    app(PlaybackRecorder::class)->record();
    $this->travel(60)->seconds();
    app(PlaybackRecorder::class)->record();

    $session = PlaybackSession::sole();

    expect($session->user_name)->toBe('alice')
        ->and($session->series_name)->toBe('Severance')
        ->and($session->episodeLabel())->toBe('S01E02')
        ->and($session->watched_seconds)->toBe(120)
        ->and($session->play_method)->toBe(PlayMethod::Transcode)
        ->and($session->is_paused)->toBeTrue();
});

test('a session seen again after a long gap starts a new play', function () {
    Http::fake(['jellyfin.local/Sessions' => Http::response(jellyfinSession())]);

    app(PlaybackRecorder::class)->record();
    $this->travel(2)->hours();
    app(PlaybackRecorder::class)->record();

    expect(PlaybackSession::count())->toBe(2);
});

test('history is imported from playback reporting without duplicates', function () {
    Http::fake(['jellyfin.local/user_usage_stats/submit_custom_query' => Http::response([
        'colums' => ['DateCreated', 'UserId', 'ItemId', 'ItemType', 'ItemName', 'PlaybackMethod', 'ClientName', 'DeviceName', 'PlayDuration'],
        'results' => [
            [now()->subDays(2)->format('Y-m-d H:i:s'), 'bob', 'i1', 'Episode', 'Severance - s02e03 - Who Is Alive?', 'Transcode (v:h264 a:aac)', 'Android TV', 'Shield', '2700'],
            [now()->subDay()->format('Y-m-d H:i:s'), 'alice', 'i2', 'Movie', 'Dune: Part Two', 'DirectPlay', 'Infuse', 'Apple TV', '9000'],
        ],
    ])]);

    expect(app(PlaybackRecorder::class)->importFromPlaybackReporting())->toBe(2)
        ->and(app(PlaybackRecorder::class)->importFromPlaybackReporting())->toBe(0);

    $episode = PlaybackSession::where('item_id', 'i1')->first();

    expect($episode->series_name)->toBe('Severance')
        ->and($episode->episodeLabel())->toBe('S02E03')
        ->and($episode->play_method)->toBe(PlayMethod::Transcode);
});

test('import reports when the plugin is missing', function () {
    Http::fake(['*' => Http::response('Not found', 404)]);

    expect(app(PlaybackRecorder::class)->importFromPlaybackReporting())->toBeNull();
});

test('statistics aggregate counted plays only', function () {
    PlaybackSession::factory()->create(['user_name' => 'alice', 'item_name' => 'Dune', 'watched_seconds' => 3600, 'started_at' => now()->subDay(), 'play_method' => PlayMethod::DirectPlay]);
    PlaybackSession::factory()->episode('Severance', 1, 1)->create(['user_name' => 'alice', 'watched_seconds' => 1800, 'started_at' => now()->subDays(2), 'play_method' => PlayMethod::Transcode]);
    PlaybackSession::factory()->episode('Severance', 1, 2)->create(['user_name' => 'bob', 'watched_seconds' => 1800, 'started_at' => now()->subDays(3), 'play_method' => PlayMethod::DirectPlay]);
    PlaybackSession::factory()->create(['user_name' => 'zapper', 'watched_seconds' => 20, 'started_at' => now()->subDay()]);
    PlaybackSession::factory()->create(['user_name' => 'old', 'watched_seconds' => 3600, 'started_at' => now()->subDays(60)]);

    $stats = new PlaybackStats(30);

    expect($stats->totals())->toBe(['plays' => 3, 'hours' => 2.0, 'users' => 2, 'titles' => 2])
        ->and($stats->topUsers()[0])->toMatchArray(['name' => 'alice', 'plays' => 2])
        ->and($stats->topTitles()[0])->toMatchArray(['name' => 'Severance', 'plays' => 2])
        ->and(collect($stats->playMethods())->firstWhere('method', PlayMethod::Transcode)['percent'])->toBe(33)
        ->and($stats->mediaTypes())->toBe(['movies' => 1, 'episodes' => 2, 'other' => 0])
        ->and(array_sum(array_column($stats->daily(), 'plays')))->toBe(3)
        ->and($stats->daily())->toHaveCount(30);
});

test('the playback page renders live streams and history', function () {
    $this->actingAs(User::factory()->create());
    Http::fake(['jellyfin.local/Sessions' => Http::response(jellyfinSession())]);
    PlaybackSession::factory()->create(['user_name' => 'carol', 'item_name' => 'Arrival', 'started_at' => now()->subHour()]);

    $this->get(route('playback'))
        ->assertOk()
        ->assertSee('Severance')
        ->assertSee('alice')
        ->assertSee('Arrival')
        ->assertSee('carol');

    Livewire::test('playback')->set('days', 9999)->assertSet('days', 30);
});

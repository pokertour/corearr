<?php

use App\Enums\NotificationCategory;
use App\Jobs\SendReleaseDayNotifications;
use App\Models\ServiceSetting;
use App\Models\User;
use App\Services\MediaStack\ReleaseCalendar;
use App\Services\Notifications\StackNotifier;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(now()->setDate(2026, 12, 10)->setTime(8, 0));
    $this->user = User::factory()->create();

    foreach (['sonarr' => 'sonarr.local', 'radarr' => 'radarr.local', 'jellyseerr' => 'seerr.local'] as $name => $host) {
        ServiceSetting::create(['service_name' => $name, 'base_url' => "http://$host", 'api_key' => 'k', 'is_active' => true]);
    }

    Http::fake([
        'radarr.local/api/v3/calendar*' => Http::response([
            ['id' => 7, 'title' => 'Dune: Part Three', 'tmdbId' => 1001, 'digitalRelease' => '2026-12-10T00:00:00Z', 'inCinemas' => '2026-11-18T00:00:00Z', 'hasFile' => false, 'images' => []],
            ['id' => 8, 'title' => 'Library Movie', 'tmdbId' => 2002, 'physicalRelease' => '2026-12-12T00:00:00Z', 'hasFile' => true, 'images' => []],
        ]),
        'sonarr.local/api/v3/calendar*' => Http::response([
            ['id' => 501, 'seriesId' => 3, 'seasonNumber' => 2, 'episodeNumber' => 5, 'title' => 'Chapter Five', 'airDateUtc' => '2026-12-10T02:00:00Z', 'hasFile' => false, 'series' => ['title' => 'Severance', 'tvdbId' => 371980, 'images' => []]],
            ['id' => 502, 'seriesId' => 3, 'seasonNumber' => 2, 'episodeNumber' => 6, 'title' => 'Chapter Six', 'airDateUtc' => '2026-12-10T03:00:00Z', 'hasFile' => false, 'series' => ['title' => 'Severance', 'tvdbId' => 371980, 'images' => []]],
            ['id' => 600, 'seriesId' => 9, 'seasonNumber' => 1, 'episodeNumber' => 1, 'title' => 'Pilot', 'airDateUtc' => '2026-12-11T20:00:00Z', 'hasFile' => false, 'series' => ['title' => 'Not Requested', 'tvdbId' => 1, 'images' => []]],
        ]),
        'seerr.local/api/v1/request?*' => Http::response(['results' => [
            ['id' => 1, 'status' => 2, 'media' => ['mediaType' => 'movie', 'tmdbId' => 1001, 'status' => 3], 'requestedBy' => ['displayName' => 'Alice']],
            ['id' => 2, 'status' => 2, 'media' => ['mediaType' => 'tv', 'tmdbId' => 95396, 'tvdbId' => 371980, 'status' => 4], 'requestedBy' => ['displayName' => 'Bob']],
            ['id' => 3, 'status' => 1, 'media' => ['mediaType' => 'movie', 'tmdbId' => 3003, 'status' => 2], 'requestedBy' => ['displayName' => 'Carol']],
            ['id' => 4, 'status' => 3, 'media' => ['mediaType' => 'movie', 'tmdbId' => 4004, 'status' => 2], 'requestedBy' => ['displayName' => 'Declined']],
        ]]),
        'seerr.local/api/v1/movie/1001*' => Http::response(['title' => 'Dune: Part Three']),
        'seerr.local/api/v1/tv/95396*' => Http::response(['name' => 'Severance', 'nextEpisodeToAir' => ['airDate' => '2026-12-10', 'seasonNumber' => 2, 'episodeNumber' => 5]]),
        'seerr.local/api/v1/movie/3003*' => Http::response(['title' => 'Pending Movie', 'posterPath' => '/p.jpg', 'releases' => ['results' => [['release_dates' => [['type' => 4, 'release_date' => '2026-12-20T00:00:00.000Z'], ['type' => 3, 'release_date' => '2026-10-01T00:00:00.000Z']]]]]]),
        '*' => Http::response([]),
    ]);
});

test('library releases and requests are merged without duplicates', function () {
    $events = collect(app(ReleaseCalendar::class)->events(now()->startOfMonth(), now()->endOfMonth()));

    $dune = $events->firstWhere('id', 'radarr-7-digital');
    expect($dune['requested'])->toBeTrue()
        ->and($dune['requestedBy'])->toBe('Alice')
        ->and($events->where('title', 'Dune: Part Three')->where('date', '2026-12-10'))->toHaveCount(1);

    $episode = $events->firstWhere('id', 'sonarr-501');
    expect($episode['requested'])->toBeTrue()
        ->and($episode['requestedBy'])->toBe('Bob')
        ->and($events->where('source', 'jellyseerr')->where('title', 'Severance'))->toHaveCount(0);

    expect($events->firstWhere('id', 'sonarr-600')['requested'])->toBeFalse()
        ->and($events->firstWhere('id', 'radarr-8-physical')['available'])->toBeTrue();

    $pending = $events->firstWhere('title', 'Pending Movie');
    expect($pending)->toMatchArray(['source' => 'jellyseerr', 'date' => '2026-12-20', 'release' => 'digital', 'requested' => true, 'requestedBy' => 'Carol'])
        ->and($pending['poster'])->toBe('https://image.tmdb.org/t/p/w185/p.jpg');

    expect($events->where('title', 'Dune: Part Three')->where('release', 'cinema'))->toHaveCount(0)
        ->and($events->pluck('requestedBy'))->not->toContain('Declined');
});

test('release-day notifications are sent once per requested title', function () {
    app(SendReleaseDayNotifications::class)->handle(app(ReleaseCalendar::class), app(StackNotifier::class));
    app(SendReleaseDayNotifications::class)->handle(app(ReleaseCalendar::class), app(StackNotifier::class));

    $notifications = $this->user->notifications()->get();

    expect($notifications)->toHaveCount(2)
        ->and($notifications->pluck('data.category')->unique()->all())->toBe([NotificationCategory::ReleaseDay->value])
        ->and($notifications->pluck('data.title')->all())->toContain(__('messages.release_day_title', ['title' => 'Severance']))
        ->and($notifications->firstWhere('data.title', __('messages.release_day_title', ['title' => 'Severance']))->data['body'])->toContain('Bob');
});

test('users who opted out do not get release-day notifications', function () {
    $this->user->update(['notification_preferences' => [NotificationCategory::ReleaseDay->value => false]]);

    dispatch_sync(new SendReleaseDayNotifications);

    expect($this->user->notifications()->count())->toBe(0);
});

test('the calendar page renders the month and filters requests', function () {
    $this->actingAs($this->user);

    $this->get(route('calendar'))->assertOk()->assertSee('Dune: Part Three')->assertSee('Not Requested');

    Livewire::test('calendar')
        ->set('filter', 'requests')
        ->assertSee('Severance')
        ->assertDontSee('Not Requested')
        ->call('nextMonth')
        ->assertSet('month', '2027-01')
        ->call('goToToday')
        ->assertSet('month', '2026-12')
        ->assertSet('selectedDay', '2026-12-10');
});

test('calendar events open the media details panel', function () {
    $this->actingAs($this->user);

    Livewire::test('calendar')
        ->call('openDetails', 'radarr', 7, 'Dune: Part Three')
        ->assertDispatched('openMediaDetails', media: ['id' => 7, 'title' => 'Dune: Part Three'], service: 'radarr');
});

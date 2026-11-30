<?php

use App\Models\ServiceSetting;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
    ServiceSetting::create(['service_name' => 'radarr', 'base_url' => 'http://radarr.local', 'api_key' => 'k', 'is_active' => true]);

    $this->movie = [
        'id' => 42, 'title' => 'Dune: Part Two', 'year' => 2024, 'runtime' => 166, 'studio' => 'Legendary',
        'monitored' => true, 'hasFile' => true, 'qualityProfileId' => 1, 'sizeOnDisk' => 15 * 1024 ** 3,
        'genres' => ['Science Fiction', 'Adventure'], 'imdbId' => 'tt15239678', 'tmdbId' => 693134, 'youTubeTrailerId' => 'Way9Dexny3w',
        'overview' => 'Paul Atreides unites with Chani.', 'images' => [],
    ];

    Http::fake([
        'radarr.local/api/v3/movie/42' => Http::response($this->movie),
        'radarr.local/api/v3/qualityprofile' => Http::response([['id' => 1, 'name' => 'HD-1080p'], ['id' => 4, 'name' => 'Ultra-HD']]),
        'radarr.local/api/v3/moviefile*' => Http::response([]),
        'radarr.local/api/v3/history/movie*' => Http::response([
            ['eventType' => 'grabbed', 'date' => now()->subDay()->toIso8601String(), 'sourceTitle' => 'Dune.Part.Two.2160p'],
            ['eventType' => 'downloadFolderImported', 'date' => now()->toIso8601String(), 'sourceTitle' => 'Dune.Part.Two.2160p'],
        ]),
        'radarr.local/*' => Http::response(['id' => 42], 200),
    ]);
});

test('opening a movie shows its key information', function () {
    Livewire::test('components.media-details')
        ->call('open', ['id' => 42, 'title' => 'Dune: Part Two'], 'radarr')
        ->assertSet('isOpen', true)
        ->assertSet('selectedProfileId', 1)
        ->assertSee('Dune: Part Two')
        ->assertSee('2 h 46')
        ->assertSee('Legendary')
        ->assertSee('Science Fiction')
        ->assertSee('HD-1080p')
        ->assertSee('15 GB')
        ->assertSeeHtml('https://www.imdb.com/title/tt15239678/')
        ->assertSeeHtml('https://www.youtube.com/watch?v=Way9Dexny3w');
});

test('only arr services can be opened', function () {
    Livewire::test('components.media-details')->call('open', ['id' => 1], 'qbittorrent')->assertNotFound();
});

test('the history tab shows translated events', function () {
    Livewire::test('components.media-details')
        ->call('open', ['id' => 42, 'title' => 'Dune: Part Two'], 'radarr')
        ->call('setTab', 'history')
        ->assertSee(__('messages.history_grabbed'))
        ->assertSee(__('messages.history_imported'))
        ->assertSee('Dune.Part.Two.2160p');
});

test('saving changes updates the quality profile instead of toggling monitoring', function () {
    Livewire::test('components.media-details')
        ->call('open', ['id' => 42, 'title' => 'Dune: Part Two'], 'radarr')
        ->call('setTab', 'manage')
        ->set('selectedProfileId', 4)
        ->call('saveChanges')
        ->assertHasNoErrors()
        ->assertSet('media.qualityProfileId', 4)
        ->assertSet('media.monitored', true);

    Http::assertSent(fn (Request $request) => $request->method() === 'PUT'
        && $request->url() === 'http://radarr.local/api/v3/movie/42'
        && $request['qualityProfileId'] === 4
        && $request['monitored'] === true);
});

test('unknown quality profiles are rejected', function () {
    Livewire::test('components.media-details')
        ->call('open', ['id' => 42, 'title' => 'Dune: Part Two'], 'radarr')
        ->set('selectedProfileId', 999)
        ->call('saveChanges')
        ->assertHasErrors(['selectedProfileId']);
});

test('deleting asks for confirmation and can remove files', function () {
    Livewire::test('components.media-details')
        ->call('open', ['id' => 42, 'title' => 'Dune: Part Two'], 'radarr')
        ->call('setTab', 'manage')
        ->set('confirmingDelete', true)
        ->set('deleteFiles', true)
        ->assertSee(__('messages.media_delete_files_too'))
        ->call('deleteMedia')
        ->assertSet('isOpen', false)
        ->assertDispatched('media-deleted');

    Http::assertSent(fn (Request $request) => $request->method() === 'DELETE'
        && str_starts_with($request->url(), 'http://radarr.local/api/v3/movie/42')
        && str_contains($request->url(), 'deleteFiles=true'));
});

<?php

use App\Models\ServiceSetting;
use App\Models\User;
use App\Services\MediaStack\MediaServerService;
use App\Services\MediaStack\MediaStackService;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

test('jellyfin uses the MediaBrowser authorization scheme required by 10.11+', function () {
    Http::fake(['jellyfin.local/*' => Http::response(['Version' => '10.11.2', 'ServerName' => 'Home'])]);

    $result = app(MediaStackService::class)->testConnection('jellyfin', ['base_url' => 'http://jellyfin.local', 'api_key' => 'abc123']);

    expect($result['success'])->toBeTrue()
        ->and($result['message'])->toContain('Home')
        ->and($result['message'])->toContain('v10.11.2');

    Http::assertSent(fn (Request $request) => $request->url() === 'http://jellyfin.local/System/Info'
        && str_contains($request->header('Authorization')[0] ?? '', 'MediaBrowser')
        && str_contains($request->header('Authorization')[0] ?? '', 'Token="abc123"')
        && ! $request->hasHeader('X-Emby-Token'));
});

test('emby keeps using the X-Emby-Token header', function () {
    expect(MediaServerService::authHeaders('emby', 'k'))->toMatchArray(['X-Emby-Token' => 'k'])
        ->and(MediaServerService::authHeaders('jellyfin', 'k'))->not->toHaveKey('X-Emby-Token');
});

test('an invalid key gives a clear message', function () {
    Http::fake(['*' => Http::response('Unauthorized', 401)]);

    $result = app(MediaStackService::class)->testConnection('jellyfin', ['base_url' => 'http://jellyfin.local', 'api_key' => 'bad']);

    expect($result)->toBe(['success' => false, 'message' => __('messages.connection_error_401')]);
});

test('every jellyfin call made by the media server service is authenticated with the new scheme', function () {
    ServiceSetting::create(['service_name' => 'jellyfin', 'base_url' => 'http://jellyfin.local', 'api_key' => 'secret', 'is_active' => true]);
    Http::fake(['*' => Http::response([])]);

    (new MediaServerService)->getActiveSessions();

    Http::assertSent(fn (Request $request) => str_contains($request->header('Authorization')[0] ?? '', 'Token="secret"'));
});

test('the media library is not stored in the livewire snapshot', function () {
    $this->actingAs(User::factory()->create());
    ServiceSetting::create(['service_name' => 'radarr', 'base_url' => 'http://radarr.local', 'api_key' => 'k', 'is_active' => true]);

    $movies = collect(range(1, 2500))->map(fn ($i) => [
        'id' => $i, 'title' => "Movie $i", 'year' => 2020, 'monitored' => true, 'hasFile' => true, 'qualityProfileId' => 1,
        'overview' => str_repeat('Long synopsis. ', 40), 'genres' => ['Drama'], 'added' => now()->toIso8601String(),
        'images' => [
            ['coverType' => 'poster', 'url' => "/MediaCover/$i/poster.jpg", 'remoteUrl' => 'https://image.tmdb.org/x.jpg'],
            ['coverType' => 'fanart', 'url' => "/MediaCover/$i/fanart.jpg", 'remoteUrl' => 'https://image.tmdb.org/y.jpg'],
        ],
    ])->all();

    Http::fake(['radarr.local/api/v3/movie' => Http::response($movies), '*' => Http::response([])]);

    $component = Livewire::test('media');

    expect($component->instance()->movies)->toHaveCount(2500)
        ->and($component->instance()->movies[0]['images'])->toHaveCount(1)
        ->and(strlen(json_encode($component->snapshot)))->toBeLessThan(50_000);
});

test('jellyfin library mapping uses the /Items?userId= endpoint with a fallback for older servers', function () {
    ServiceSetting::create(['service_name' => 'jellyfin', 'base_url' => 'http://jellyfin.local', 'api_key' => 'secret', 'is_active' => true]);

    Http::fake([
        'jellyfin.local/Items*' => Http::response(['Items' => [['Id' => 'a', 'ProviderIds' => ['Tmdb' => '42'], 'UserData' => ['Played' => true]]]]),
        '*' => Http::response([], 404),
    ]);

    $mapping = (new MediaServerService)->getLibraryMapping('user-1');

    expect($mapping['42']['isWatched'])->toBeTrue();
    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://jellyfin.local/Items?') && str_contains($request->url(), 'userId=user-1'));
});

test('jellyfin library mapping falls back to the user route when /Items is unknown', function () {
    ServiceSetting::create(['service_name' => 'jellyfin', 'base_url' => 'http://jellyfin.local', 'api_key' => 'secret', 'is_active' => true]);

    Http::fake([
        'jellyfin.local/Users/user-1/Items*' => Http::response(['Items' => [['Id' => 'b', 'ProviderIds' => ['Tmdb' => '7']]]]),
        '*' => Http::response('Not found', 404),
    ]);

    expect((new MediaServerService)->getLibraryMapping('user-1'))->toHaveKey('7');
});

test('emby keeps the per-user items route', function () {
    ServiceSetting::create(['service_name' => 'emby', 'base_url' => 'http://emby.local', 'api_key' => 'secret', 'is_active' => true]);
    Http::fake(['*' => Http::response(['Items' => []])]);

    (new MediaServerService)->getLibraryMapping('u');

    Http::assertSent(fn (Request $request) => str_contains($request->url(), '/Users/u/Items') && $request->hasHeader('X-Emby-Token', 'secret'));
});

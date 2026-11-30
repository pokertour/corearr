<?php

use App\Models\ServiceSetting;
use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

beforeEach(function () {
    ServiceSetting::create([
        'service_name' => 'radarr',
        'base_url' => 'http://radarr.local',
        'api_key' => 'secret-key',
        'is_active' => true,
    ]);
});

test('guests without a signature cannot use the media proxy', function () {
    Http::fake();

    $this->get('/media-proxy/radarr/MediaCover/1/poster.jpg')->assertForbidden();

    Http::assertNothingSent();
});

test('authenticated users get artwork streamed with the api key kept server side', function () {
    Http::fake(['radarr.local/*' => Http::response('img-bytes', 200, ['Content-Type' => 'image/jpeg'])]);

    $this->actingAs(User::factory()->create())
        ->get('/media-proxy/radarr/MediaCover/1/poster.jpg?lastWrite=123&apikey=leak')
        ->assertOk()
        ->assertHeader('Content-Type', 'image/jpeg');

    Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://radarr.local/api/v3/MediaCover/1/poster.jpg')
        && str_contains($request->url(), 'lastWrite=123')
        && ! str_contains($request->url(), 'apikey')
        && $request->hasHeader('X-Api-Key', 'secret-key'));
});

test('the media proxy refuses arbitrary api endpoints', function (string $path) {
    Http::fake();

    $this->actingAs(User::factory()->create())
        ->get('/media-proxy/radarr/'.$path)
        ->assertNotFound();

    Http::assertNothingSent();
})->with([
    'system status' => 'system/status',
    'config with api prefix' => 'api/v3/config/host',
    'traversal' => 'MediaCover/../config/host',
    'non image' => 'MediaCover/1/poster.json',
]);

test('the media proxy only serves image responses', function () {
    Http::fake(['radarr.local/*' => Http::response('<script>alert(1)</script>', 200, ['Content-Type' => 'text/html'])]);

    $this->actingAs(User::factory()->create())
        ->get('/media-proxy/radarr/MediaCover/1/poster.jpg')
        ->assertStatus(502);
});

test('the media proxy only accepts arr services', function () {
    $this->actingAs(User::factory()->create())
        ->get('/media-proxy/qbittorrent/MediaCover/1/poster.jpg')
        ->assertNotFound();
});

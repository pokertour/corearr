<?php

use App\Models\ServiceSetting;
use App\Models\User;
use App\Services\MediaStack\MediaStackService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

uses(RefreshDatabase::class);

test('torrents component can sort by status eta and tracker', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    ServiceSetting::create(['service_name' => 'qbittorrent', 'base_url' => 'http://qbit.local', 'is_active' => true]);

    $torrents = [
        [
            'name' => 'Torrent C',
            'state' => 'uploading',
            'eta' => 300,
            'tracker' => 'https://ztracker.example/announce',
            'category' => '',
            'size' => 0,
            'progress' => 0,
            'dlspeed' => 0,
            'upspeed' => 0,
            'ratio' => 0,
            'added_on' => 0,
            'hash' => 'hash-c',
        ],
        [
            'name' => 'Torrent A',
            'state' => 'pausedDL',
            'eta' => 120,
            'tracker' => 'https://atracker.example/announce',
            'category' => '',
            'size' => 0,
            'progress' => 0,
            'dlspeed' => 0,
            'upspeed' => 0,
            'ratio' => 0,
            'added_on' => 0,
            'hash' => 'hash-a',
        ],
        [
            'name' => 'Torrent B',
            'state' => 'downloading',
            'eta' => 240,
            'tracker' => 'https://mtracker.example/announce',
            'category' => '',
            'size' => 0,
            'progress' => 0,
            'dlspeed' => 0,
            'upspeed' => 0,
            'ratio' => 0,
            'added_on' => 0,
            'hash' => 'hash-b',
        ],
    ];

    $this->mock(MediaStackService::class)
        ->shouldReceive('getQbitData')
        ->andReturn(['torrents' => collect($torrents)->keyBy('hash')->map(fn ($torrent) => Arr::except($torrent, 'hash'))->all()]);

    $component = Livewire::test('torrents');

    $component->set('sortBy', 'state')->set('sortDir', 'asc');
    $sortedByState = collect($component->get('filteredTorrents')->items())->pluck('name')->all();
    expect($sortedByState)->toBe(['Torrent B', 'Torrent A', 'Torrent C']);

    $component->set('sortBy', 'eta')->set('sortDir', 'asc');
    $sortedByEta = collect($component->get('filteredTorrents')->items())->pluck('name')->all();
    expect($sortedByEta)->toBe(['Torrent A', 'Torrent B', 'Torrent C']);

    $component->set('sortBy', 'tracker')->set('sortDir', 'asc');
    $sortedByTracker = collect($component->get('filteredTorrents')->items())->pluck('name')->all();
    expect($sortedByTracker)->toBe(['Torrent A', 'Torrent B', 'Torrent C']);
});

test('the torrents page refreshes itself automatically', function () {
    ServiceSetting::create(['service_name' => 'qbittorrent', 'base_url' => 'http://qbit.local', 'is_active' => true]);
    Http::fake(['*' => Http::response([])]);
    $this->actingAs(User::factory()->create());

    Livewire::test('torrents')->assertSeeHtml('wire:poll.5s.visible="refreshTorrents"');
});

test('the torrent list is never stored in the livewire snapshot', function () {
    $this->actingAs(User::factory()->create());
    ServiceSetting::create(['service_name' => 'qbittorrent', 'base_url' => 'http://qbit.local', 'is_active' => true]);

    $torrents = collect(range(1, 3000))->mapWithKeys(fn ($i) => [
        str_pad((string) $i, 40, '0', STR_PAD_LEFT) => [
            'name' => "Some.Very.Long.Release.Name.$i.2160p.WEB-DL.DDP5.1.Atmos.DV.HDR.H.265-GROUP",
            'state' => 'uploading', 'progress' => 1, 'size' => 1e10, 'tracker' => 'https://tracker.example/announce',
            'save_path' => '/data/torrents/movies', 'content_path' => '/data/torrents/movies/x', 'magnet_uri' => str_repeat('m', 300),
        ],
    ])->all();

    $this->mock(MediaStackService::class)->shouldReceive('getQbitData')->andReturn(['torrents' => $torrents]);

    $component = Livewire::test('torrents')
        ->assertSee('Some.Very.Long.Release.Name.1.')
        ->call('refreshTorrents')
        ->assertOk();

    expect(strlen(json_encode($component->snapshot)))->toBeLessThan(20_000);
});

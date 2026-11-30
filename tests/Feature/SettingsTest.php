<?php

use App\Models\ServiceSetting;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->actingAs(User::factory()->create());
});

test('stored secrets are never sent to the browser', function () {
    ServiceSetting::create(['service_name' => 'sonarr', 'base_url' => 'http://sonarr.local', 'api_key' => 'super-secret-key', 'is_active' => true]);
    ServiceSetting::create(['service_name' => 'qbittorrent', 'base_url' => 'http://qbit.local', 'username' => 'admin', 'password' => 'qbit-password', 'is_active' => true]);

    Livewire::test('settings')
        ->assertSet('services.sonarr.api_key', '')
        ->assertSet('services.qbittorrent.password', '')
        ->assertSet('hasSecret.sonarr', true)
        ->assertDontSee('super-secret-key')
        ->assertDontSee('qbit-password');
});

test('saving with an empty secret keeps the stored one', function () {
    ServiceSetting::create(['service_name' => 'radarr', 'base_url' => 'http://radarr.local', 'api_key' => 'keep-me', 'is_active' => true]);

    Livewire::test('settings')
        ->set('services.radarr.base_url', 'http://radarr.lan:7878/')
        ->call('save', 'radarr')
        ->assertHasNoErrors();

    $setting = ServiceSetting::where('service_name', 'radarr')->first();

    expect($setting->api_key)->toBe('keep-me')
        ->and($setting->base_url)->toBe('http://radarr.lan:7878');
});

test('a new secret replaces the stored one', function () {
    ServiceSetting::create(['service_name' => 'radarr', 'base_url' => 'http://radarr.local', 'api_key' => 'old', 'is_active' => true]);

    Livewire::test('settings')
        ->set('services.radarr.api_key', 'new-key')
        ->call('save', 'radarr');

    expect(ServiceSetting::where('service_name', 'radarr')->first()->api_key)->toBe('new-key');
});

test('unknown services cannot be saved', function () {
    Livewire::test('settings')->call('save', 'evil')->assertNotFound();

    expect(ServiceSetting::where('service_name', 'evil')->exists())->toBeFalse();
});

test('base urls must be http or https', function () {
    Livewire::test('settings')
        ->set('services.sonarr.base_url', 'file:///etc/passwd')
        ->call('save', 'sonarr')
        ->assertHasErrors(['services.sonarr.base_url']);
});

test('a service can be disconnected', function () {
    ServiceSetting::create(['service_name' => 'prowlarr', 'base_url' => 'http://prowlarr.local', 'api_key' => 'x', 'is_active' => true]);

    Livewire::test('settings')->call('disconnect', 'prowlarr');

    expect(ServiceSetting::where('service_name', 'prowlarr')->exists())->toBeFalse();
});

test('webhook urls stay masked until revealed', function () {
    Livewire::test('settings')
        ->assertSee('/webhooks/sonarr/xxxxxxxx')
        ->set('showWebhookToken', true)
        ->assertDontSee('/webhooks/sonarr/xxxxxxxx');
});

test('service cards show the bundled logos', function () {
    Livewire::test('settings')
        ->assertSee('/assets/services/sonarr.svg')
        ->assertSee('/assets/services/qbittorrent.svg')
        ->assertSee('/assets/services/jellyseerr.svg');
});

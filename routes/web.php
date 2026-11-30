<?php

use App\Http\Controllers\ArrWebhookController;
use App\Http\Controllers\MediaProxyController;
use App\Http\Controllers\PushSubscriptionController;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard')->name('home');

Route::view('/offline', 'offline')->name('offline');

Route::middleware(['auth', 'verified'])->group(function () {
    Route::livewire('/dashboard', 'dashboard')->name('dashboard');
    Route::livewire('/torrents', 'torrents')->name('torrents');
    Route::livewire('/media', 'media')->name('media');
    Route::livewire('/settings', 'settings')->name('settings');
    Route::livewire('/profile', 'profile')->name('profile');
    Route::livewire('/prowlarr', 'prowlarr')->name('prowlarr');
    Route::livewire('/cleanup', 'cleanup')->name('cleanup');
    Route::livewire('/activity', 'activity')->name('activity');
    Route::livewire('/actions', 'actions')->name('actions');
    Route::livewire('/requests', 'requests')->name('requests');
    Route::livewire('/calendar', 'calendar')->name('calendar');
    Route::livewire('/playback', 'playback')->name('playback');
    Route::livewire('/about', 'about')->name('about');

    Route::controller(PushSubscriptionController::class)
        ->prefix('push')
        ->name('push.')
        ->middleware('throttle:30,1')
        ->group(function () {
            Route::get('/subscription', 'show')->name('show');
            Route::post('/subscription', 'store')->name('store');
            Route::delete('/subscription', 'destroy')->name('destroy');
            Route::post('/test', 'test')->name('test');
        });
});

Route::get('/media-proxy/{service}/{path}', MediaProxyController::class)
    ->whereIn('service', MediaProxyController::SERVICES)
    ->where('path', '.*')
    ->middleware('throttle:600,1')
    ->name('media.proxy');

Route::post('/webhooks/{service}/{token}', ArrWebhookController::class)
    ->whereIn('service', ['sonarr', 'radarr', 'jellyseerr'])
    ->middleware('throttle:120,1')
    ->name('webhooks.arr');

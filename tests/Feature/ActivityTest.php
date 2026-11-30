<?php

use App\Enums\NotificationCategory;
use App\Models\User;
use App\Notifications\StackAlert;
use Livewire\Livewire;

beforeEach(function () {
    $this->user = User::factory()->create();
    $this->actingAs($this->user);

    $this->user->notifyNow(new StackAlert(NotificationCategory::DownloadCompleted, 'Download done', 'Movie A', '/torrents'));
    $this->user->notifyNow(new StackAlert(NotificationCategory::IndexerDown, 'Indexer down', 'Indexer B', '/prowlarr'));
});

test('the activity page lists notifications', function () {
    $this->get(route('activity'))
        ->assertOk()
        ->assertSee('Movie A')
        ->assertSee('Indexer B');
});

test('notifications can be filtered by category', function () {
    Livewire::test('activity')
        ->set('category', NotificationCategory::IndexerDown->value)
        ->assertSee('Indexer B')
        ->assertDontSee('Movie A');
});

test('notifications can be marked as read and read ones cleared', function () {
    Livewire::test('activity')->call('markAllAsRead');

    expect($this->user->unreadNotifications()->count())->toBe(0);

    Livewire::test('activity')->call('clearRead');

    expect($this->user->notifications()->count())->toBe(0);
});

test('users cannot touch notifications of another account', function () {
    $other = User::factory()->create();
    $other->notifyNow(new StackAlert(NotificationCategory::System, 'Private', 'Other user', '/dashboard'));
    $foreignId = $other->notifications()->first()->id;

    Livewire::test('activity')->call('delete', $foreignId);
    Livewire::test('components.notification-center')->call('open', $foreignId)->assertNotFound();

    expect($other->notifications()->count())->toBe(1);
});

test('opening a notification marks it as read and follows only relative links', function () {
    $notification = $this->user->notifications()->latest()->first();

    Livewire::test('components.notification-center')
        ->call('open', $notification->id)
        ->assertRedirect($notification->data['url']);

    expect($notification->fresh()->read_at)->not->toBeNull();
});

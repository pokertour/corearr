<?php

use App\Enums\NotificationCategory;
use App\Models\User;
use Livewire\Livewire;

test('profile page is displayed', function () {
    $this->actingAs(User::factory()->create());

    $this->get(route('profile'))->assertOk();
});

test('profile information can be updated', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('profile')
        ->set('name', 'Test User')
        ->set('email', 'test@example.com')
        ->set('locale', 'fr')
        ->call('updateProfile')
        ->assertHasNoErrors();

    $user->refresh();

    expect($user->name)->toBe('Test User')
        ->and($user->email)->toBe('test@example.com')
        ->and($user->locale)->toBe('fr');
});

test('profile locale must be supported', function () {
    $this->actingAs(User::factory()->create());

    Livewire::test('profile')
        ->set('locale', 'de')
        ->call('updateProfile')
        ->assertHasErrors(['locale']);
});

test('email must be unique', function () {
    User::factory()->create(['email' => 'taken@example.com']);
    $this->actingAs(User::factory()->create());

    Livewire::test('profile')
        ->set('email', 'taken@example.com')
        ->call('updateProfile')
        ->assertHasErrors(['email']);
});

test('notification preferences are persisted', function () {
    $user = User::factory()->create();
    $this->actingAs($user);

    Livewire::test('profile')
        ->set('notificationPreferences.'.NotificationCategory::DiskSpaceLow->value, false);

    $user->refresh();

    expect($user->wantsNotification(NotificationCategory::DiskSpaceLow))->toBeFalse()
        ->and($user->wantsNotification(NotificationCategory::DownloadCompleted))->toBeTrue()
        ->and($user->wantsNotification(NotificationCategory::System))->toBeTrue();
});

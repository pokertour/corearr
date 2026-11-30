<?php

use App\Enums\NotificationCategory;
use App\Http\Controllers\ArrWebhookController;
use App\Models\User;

test('webhooks with an invalid token are rejected', function () {
    ArrWebhookController::token();

    $this->postJson('/webhooks/sonarr/not-the-token', ['eventType' => 'Test'])->assertNotFound();
});

test('webhooks are rejected while no token has been generated', function () {
    $this->postJson('/webhooks/sonarr/anything', ['eventType' => 'Test'])->assertNotFound();
});

test('a sonarr import webhook notifies every user', function () {
    $users = User::factory()->count(2)->create();
    $token = ArrWebhookController::token();

    $this->postJson("/webhooks/sonarr/$token", [
        'eventType' => 'Download',
        'series' => ['title' => 'Severance'],
        'episodes' => [['seasonNumber' => 2, 'episodeNumber' => 3]],
        'episodeFile' => ['quality' => 'WEBDL-2160p'],
    ])->assertOk();

    foreach ($users as $user) {
        $notification = $user->notifications()->first();

        expect($notification)->not->toBeNull()
            ->and($notification->data['category'])->toBe(NotificationCategory::MediaImported->value)
            ->and($notification->data['body'])->toContain('Severance — S02E03')
            ->and($notification->data['body'])->toContain('WEBDL-2160p');
    }
});

test('users who opted out of a category do not receive it', function () {
    $user = User::factory()->create([
        'notification_preferences' => [NotificationCategory::MediaGrabbed->value => false],
    ]);
    $token = ArrWebhookController::token();

    $this->postJson("/webhooks/radarr/$token", [
        'eventType' => 'Grab',
        'movie' => ['title' => 'Dune', 'year' => 2021],
    ])->assertOk();

    expect($user->notifications()->count())->toBe(0);
});

test('webhooks are not subject to csrf protection but only accept known services', function () {
    $token = ArrWebhookController::token();

    $this->post("/webhooks/lidarr/$token", ['eventType' => 'Test'])->assertNotFound();
    $this->post("/webhooks/radarr/$token", ['eventType' => 'Test'])->assertOk();
});

<?php

use App\Models\AppSetting;
use App\Models\User;
use App\Services\Notifications\VapidKeys;

test('guests cannot manage push subscriptions', function () {
    $this->getJson(route('push.show'))->assertUnauthorized();
    $this->postJson(route('push.store'), [])->assertUnauthorized();
});

test('vapid keys are generated once and persisted encrypted', function () {
    config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

    $first = app(VapidKeys::class)->publicKey();
    $second = app(VapidKeys::class)->publicKey();

    expect($first)->toBe($second)->not->toBeEmpty();

    $raw = AppSetting::where('key', VapidKeys::PRIVATE_KEY)->toBase()->value('value');
    expect($raw)->not->toBe(AppSetting::getValue(VapidKeys::PRIVATE_KEY));
});

test('users can fetch the public key and subscribe a browser', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->getJson(route('push.show'))
        ->assertOk()
        ->assertJsonStructure(['publicKey', 'subscriptions']);

    $this->actingAs($user)
        ->postJson(route('push.store'), [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/abc',
            'keys' => ['p256dh' => 'public-key', 'auth' => 'auth-token'],
            'contentEncoding' => 'aes128gcm',
        ])
        ->assertCreated();

    expect($user->pushSubscriptions()->count())->toBe(1);

    $this->actingAs($user)
        ->deleteJson(route('push.destroy'), ['endpoint' => 'https://fcm.googleapis.com/fcm/send/abc'])
        ->assertOk();

    expect($user->pushSubscriptions()->count())->toBe(0);
});

test('push endpoints must be https urls', function () {
    $this->actingAs(User::factory()->create())
        ->postJson(route('push.store'), [
            'endpoint' => 'http://internal.local/hook',
            'keys' => ['p256dh' => 'a', 'auth' => 'b'],
        ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['endpoint']);
});

test('a subscription endpoint is moved to the account that registers it', function () {
    $owner = User::factory()->create();
    $other = User::factory()->create();
    $payload = ['endpoint' => 'https://push.example.com/x', 'keys' => ['p256dh' => 'a', 'auth' => 'b']];

    $this->actingAs($owner)->postJson(route('push.store'), $payload)->assertCreated();
    $this->actingAs($other)->postJson(route('push.store'), $payload)->assertCreated();

    expect($owner->pushSubscriptions()->count())->toBe(0)
        ->and($other->pushSubscriptions()->count())->toBe(1);
});

test('the test endpoint stores a notification for the user', function () {
    $user = User::factory()->create();

    $this->actingAs($user)->postJson(route('push.test'))->assertOk();

    expect($user->notifications()->count())->toBe(1);
});

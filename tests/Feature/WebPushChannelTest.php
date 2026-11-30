<?php

use App\Services\Notifications\VapidKeys;
use NotificationChannels\WebPush\WebPushChannel;

test('the web push channel is built with the stored vapid keys', function () {
    config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

    $publicKey = app(VapidKeys::class)->publicKey();

    config(['webpush.vapid.public_key' => null, 'webpush.vapid.private_key' => null]);

    app(WebPushChannel::class);

    expect(config('webpush.vapid.public_key'))->toBe($publicKey)
        ->and(config('webpush.vapid.private_key'))->not->toBeEmpty();
});

<?php

namespace App\Services\Notifications;

use App\Models\AppSetting;
use Minishlink\WebPush\VAPID;

/**
 * Resolves the VAPID key pair used to sign Web Push requests.
 *
 * Keys defined in the environment always win; otherwise a pair is generated once
 * and persisted (encrypted) in the database so push works out of the box in Docker.
 */
class VapidKeys
{
    public const PUBLIC_KEY = 'webpush.vapid_public_key';

    public const PRIVATE_KEY = 'webpush.vapid_private_key';

    public function publicKey(): string
    {
        return $this->keys()['public_key'];
    }

    /**
     * Push the resolved keys into the runtime config read by the WebPush channel.
     */
    public function configure(): void
    {
        $keys = $this->keys();

        config([
            'webpush.vapid.public_key' => $keys['public_key'],
            'webpush.vapid.private_key' => $keys['private_key'],
            'webpush.vapid.subject' => config('webpush.vapid.subject') ?: config('app.url'),
        ]);
    }

    /**
     * @return array{public_key: string, private_key: string}
     */
    public function keys(): array
    {
        $publicKey = config('webpush.vapid.public_key');
        $privateKey = config('webpush.vapid.private_key');

        if (filled($publicKey) && filled($privateKey)) {
            return ['public_key' => $publicKey, 'private_key' => $privateKey];
        }

        $storedPublicKey = AppSetting::getValue(self::PUBLIC_KEY);
        $storedPrivateKey = AppSetting::getValue(self::PRIVATE_KEY);

        if ($storedPublicKey === null || $storedPrivateKey === null) {
            $generated = VAPID::createVapidKeys();
            $storedPublicKey = $generated['publicKey'];
            $storedPrivateKey = $generated['privateKey'];

            AppSetting::putValue(self::PUBLIC_KEY, $storedPublicKey);
            AppSetting::putValue(self::PRIVATE_KEY, $storedPrivateKey);
        }

        return ['public_key' => $storedPublicKey, 'private_key' => $storedPrivateKey];
    }
}

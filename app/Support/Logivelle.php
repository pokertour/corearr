<?php

namespace App\Support;

use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Sends one event to Logivelle (https://github.com/pokertour/Logivelle).
 *
 * Same contract as Logivelle's integrations/Logivelle.php helper (POST /api/v1/events,
 * Bearer stream key, short timeouts, no retry), on Laravel's HTTP client so it can be faked in tests.
 */
final class Logivelle
{
    public const TEST_MESSAGE = 'Logivelle connection test';

    private const MAX_MESSAGE_LENGTH = 4000;

    /**
     * Send to a configured stream alias ("app", "security"...).
     */
    public static function route(string $stream, string $message, string $level = 'info'): bool
    {
        if (! preg_match('/^[a-z][a-z0-9_]*$/D', $stream)) {
            return false;
        }

        $key = config("services.logivelle.keys.$stream");

        return is_string($key) && $key !== '' && self::send($message, $level, null, $key);
    }

    public static function send(string $message, string $level = 'info', ?string $url = null, ?string $key = null, ?string $environment = null): bool
    {
        $url ??= (string) config('services.logivelle.url');
        $key ??= (string) config('services.logivelle.keys.'.config('services.logivelle.default', 'app'));
        $environment ??= app()->environment();

        if ($url === '' || $key === '' || $message === '') {
            return false;
        }

        try {
            return Http::withToken($key)
                ->acceptJson()
                ->connectTimeout(1)
                ->timeout(2)
                ->post(rtrim($url, '/').'/api/v1/events', [
                    'level' => $level,
                    'message' => mb_substr($message, 0, self::MAX_MESSAGE_LENGTH),
                    'environment' => $environment,
                ])
                ->status() === 201;
        } catch (Throwable) {
            // Never let log shipping break the application (and never log from here: it would loop).
            return false;
        }
    }
}

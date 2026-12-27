<?php

use App\Http\Controllers\ArrWebhookController;
use App\Models\User;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;
use Logivelle\Laravel\LogivelleServiceProvider;
use Logivelle\Sdk\Client;

/*
 * logivelle/laravel sends with cURL, so these tests run a real loopback receiver
 * (tests/Support/logivelle-receiver.php) instead of faking Laravel's HTTP client.
 */

beforeAll(function () {
    $port = random_int(20000, 40000);
    $log = tempnam(sys_get_temp_dir(), 'logivelle-');

    $GLOBALS['logivelle_receiver'] = [
        'url' => "http://127.0.0.1:$port",
        'log' => $log,
        'process' => proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__.'/../Support/logivelle-receiver.php'],
            [['pipe', 'r'], ['file', '/dev/null', 'w'], ['file', '/dev/null', 'w']],
            $pipes,
            null,
            ['LOGIVELLE_RECEIVER_LOG' => $log],
        ),
    ];

    for ($attempt = 0; $attempt < 50 && ! @fsockopen('127.0.0.1', $port); $attempt++) {
        usleep(100_000);
    }
});

afterAll(function () {
    proc_terminate($GLOBALS['logivelle_receiver']['process']);
    @unlink($GLOBALS['logivelle_receiver']['log']);
});

beforeEach(function () {
    file_put_contents($GLOBALS['logivelle_receiver']['log'], '');
});

/**
 * Configure Logivelle as the environment would, then re-run the package provider.
 */
function enableLogivelle(array $keys = ['app' => 'app-key', 'security' => 'security-key']): void
{
    config(['logivelle.url' => $GLOBALS['logivelle_receiver']['url'], 'logivelle.enabled' => true]);

    foreach ($keys as $stream => $key) {
        config(["logivelle.streams.$stream.key" => $key]);
    }

    app()->forgetInstance(Client::class);
    (new LogivelleServiceProvider(app()))->register();
    Log::forgetChannel(config('logging.default'));
    Log::forgetChannel('security');
}

/**
 * @return array<int, array{authorization: string|null, body: array<string, mixed>}>
 */
function receivedEvents(): array
{
    $lines = array_filter(explode("\n", (string) file_get_contents($GLOBALS['logivelle_receiver']['log'])));

    return array_values(array_map(fn (string $line) => json_decode($line, true), $lines));
}

test('logs of the default channel are sent to the app stream', function () {
    enableLogivelle();

    Log::warning('Radarr unreachable', ['service' => 'radarr', 'api_key' => 'never-sent']);

    $events = receivedEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]['authorization'])->toBe('Bearer app-key')
        ->and($events[0]['body'])->toMatchArray(['level' => 'warning', 'message' => 'Radarr unreachable', 'environment' => 'testing'])
        ->and($events[0]['body']['context'])->toBe(['service' => 'radarr', 'api_key' => '[redacted]']);
});

test('security events are routed to the security stream and kept out of the app stream', function () {
    enableLogivelle();
    User::factory()->create(['email' => 'alice@example.com']);

    Livewire::test('auth.login')->set('email', 'alice@example.com')->set('password', 'wrong-password')->call('login');

    $security = collect(receivedEvents())->where('authorization', 'Bearer security-key');

    expect($security->pluck('body.message')->first(fn ($message) => str_starts_with($message, 'Login refused for alice@example.com')))->not->toBeNull()
        ->and(json_encode(receivedEvents()))->not->toContain('wrong-password')
        ->and(collect(receivedEvents())->where('authorization', 'Bearer app-key')->pluck('body.message')->implode(' '))->not->toContain('Login refused');
});

test('refused webhooks are reported to the security stream without the token', function () {
    enableLogivelle();
    ArrWebhookController::token();

    $this->postJson('/webhooks/sonarr/guessed-token', ['eventType' => 'Test'])->assertNotFound();

    $event = collect(receivedEvents())->firstWhere('authorization', 'Bearer security-key');

    expect($event['body']['message'])->toContain('Webhook refused')
        ->and(json_encode($event))->not->toContain('guessed-token');
});

test('deprecation notices are not shipped', function () {
    enableLogivelle();

    // Laravel ignores deprecations while running tests: force the production behaviour.
    (new class extends HandleExceptions
    {
        protected function shouldIgnoreDeprecationErrors()
        {
            return false;
        }
    })->handleDeprecationError('Since symfony/http-foundation 8.1: Directly setting property "headers" is deprecated.', __FILE__, __LINE__);

    Log::warning('A real warning');

    expect(collect(receivedEvents())->pluck('body.message')->all())->toBe(['A real warning']);
});

test('nothing is sent while Logivelle is not configured', function () {
    Log::critical('Disk failure');

    expect(receivedEvents())->toBe([]);
});

test('the logivelle:test command reaches the requested stream', function () {
    enableLogivelle();

    $this->artisan('logivelle:test', ['stream' => 'security'])->expectsOutputToContain('sent')->assertSuccessful();

    expect(receivedEvents()[0])->toMatchArray(['authorization' => 'Bearer security-key'])
        ->and(receivedEvents()[0]['body']['message'])->toBe('Logivelle connection test');
});

test('the legacy LOGIVELLE_KEY variable still configures the app stream', function () {
    $_SERVER['LOGIVELLE_KEY'] = $_ENV['LOGIVELLE_KEY'] = 'legacy-key';

    try {
        $config = require config_path('logivelle.php');
    } finally {
        unset($_SERVER['LOGIVELLE_KEY'], $_ENV['LOGIVELLE_KEY']);
    }

    expect($config['streams']['app']['key'])->toBe('legacy-key')
        ->and($config['streams']['security']['key'])->toBeNull();
});

<?php

use App\Http\Controllers\ArrWebhookController;
use App\Models\User;
use App\Support\Logivelle;
use Illuminate\Foundation\Bootstrap\HandleExceptions;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Livewire\Livewire;

beforeEach(function () {
    config([
        'services.logivelle.url' => 'https://logs.example.org/',
        'services.logivelle.keys' => ['app' => 'app-key', 'security' => 'security-key'],
    ]);

    Http::fake(['logs.example.org/*' => Http::response(['accepted' => 1], 201)]);
});

function logivelleEvents(): array
{
    return collect(Http::recorded())
        ->map(fn (array $pair) => $pair[0])
        ->filter(fn (Request $request) => str_starts_with($request->url(), 'https://logs.example.org/'))
        ->values()
        ->all();
}

test('warnings and errors are sent to the default stream with the Logivelle contract', function () {
    Log::error('Radarr unreachable', ['secret' => 'never-sent']);

    $events = logivelleEvents();

    expect($events)->toHaveCount(1);

    $request = $events[0];
    expect($request->url())->toBe('https://logs.example.org/api/v1/events')
        ->and($request->hasHeader('Authorization', 'Bearer app-key'))->toBeTrue()
        ->and($request->data())->toBe(['level' => 'error', 'message' => 'Radarr unreachable', 'environment' => 'testing']);
});

test('info and debug logs stay local unless explicitly routed', function () {
    Log::info('Routine message');
    Log::debug('Debug details');

    expect(logivelleEvents())->toHaveCount(0);
});

test('the connection test message is forwarded at info level', function () {
    Log::info(Logivelle::TEST_MESSAGE);

    expect(logivelleEvents())->toHaveCount(1);
});

test('routed events go to their stream key only', function () {
    Log::info('Login successful', ['logivelle_stream' => 'security']);

    $events = logivelleEvents();

    expect($events)->toHaveCount(1)
        ->and($events[0]->hasHeader('Authorization', 'Bearer security-key'))->toBeTrue();
});

test('an unknown or unconfigured stream sends nothing', function () {
    config(['services.logivelle.keys.security' => null]);

    Log::warning('Login refused', ['logivelle_stream' => 'security']);
    Log::warning('Other', ['logivelle_stream' => 'does-not-exist']);

    expect(logivelleEvents())->toHaveCount(0);
});

test('nothing is sent while Logivelle is not configured', function () {
    config(['services.logivelle.url' => null]);

    Log::critical('Disk failure');

    expect(logivelleEvents())->toHaveCount(0);
});

test('a Logivelle outage never breaks the application', function () {
    Http::fake(['logs.example.org/*' => fn () => throw new ConnectionException('down')]);

    Log::error('Something failed');

    expect(Logivelle::send('x', 'error'))->toBeFalse();
});

test('long messages are truncated to 4000 characters', function () {
    Log::error(str_repeat('a', 5000));

    expect(mb_strlen(logivelleEvents()[0]->data()['message']))->toBe(4000);
});

test('failed and successful logins are sent to the security stream', function () {
    $user = User::factory()->create(['email' => 'alice@example.com']);

    Livewire::test('auth.login')->set('email', 'alice@example.com')->set('password', 'wrong')->call('login');
    Livewire::test('auth.login')->set('email', 'alice@example.com')->set('password', 'password')->call('login');

    $messages = collect(logivelleEvents())
        ->filter(fn (Request $request) => $request->hasHeader('Authorization', 'Bearer security-key'))
        ->map(fn (Request $request) => $request->data()['message']);

    expect($messages->first(fn ($m) => str_starts_with($m, 'Login refused for alice@example.com')))->not->toBeNull()
        ->and($messages->first(fn ($m) => str_starts_with($m, 'Login successful for alice@example.com')))->not->toBeNull()
        ->and($messages->implode(' '))->not->toContain('wrong');
});

test('webhooks with a bad token are reported to the security stream without leaking the token', function () {
    ArrWebhookController::token();

    $this->postJson('/webhooks/sonarr/guessed-token', ['eventType' => 'Test'])->assertNotFound();

    $event = collect(logivelleEvents())->first();

    expect($event->hasHeader('Authorization', 'Bearer security-key'))->toBeTrue()
        ->and($event->data()['message'])->toContain('Webhook refused')
        ->and($event->data()['message'])->not->toContain('guessed-token');
});

test('the logivelle:test command checks every configured stream', function () {
    $this->artisan('logivelle:test')
        ->expectsOutputToContain('"app" stream')
        ->expectsOutputToContain('"security" stream')
        ->assertSuccessful();

    expect(collect(logivelleEvents())->map(fn (Request $request) => $request->data()['message'])->unique()->all())
        ->toBe([Logivelle::TEST_MESSAGE]);
});

test('the logivelle:test command fails when Logivelle is not configured', function () {
    config(['services.logivelle.url' => null]);

    $this->artisan('logivelle:test')->assertFailed();
});

test('deprecation notices are not shipped to Logivelle', function () {
    config(['logging.deprecations.channel' => 'null']);

    // Laravel ignores deprecations while running tests: force the production behaviour.
    $handler = new class extends HandleExceptions
    {
        protected function shouldIgnoreDeprecationErrors()
        {
            return false;
        }
    };
    $handler->handleDeprecationError('Since symfony/http-foundation 8.1: Directly setting property "headers" is deprecated.', __FILE__, __LINE__);

    expect(Log::channel('deprecations'))->not->toBeNull();

    Log::warning('A real warning');

    $messages = collect(logivelleEvents())->map(fn (Request $request) => $request->data()['message'])->all();

    expect($messages)->toBe(['A real warning']);
});

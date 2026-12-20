<?php

namespace App\Providers;

use App\Services\Notifications\VapidKeys;
use App\Support\Logivelle;
use Carbon\CarbonImmutable;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use NotificationChannels\WebPush\WebPushChannel;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configureDefaults();
        $this->configureWebPush();
        $this->configureLogivelle();
    }

    /**
     * Forward logs to Logivelle (see config/services.php): events explicitly routed with a
     * "logivelle_stream" context key at any level, other events to the default stream from
     * warning up, plus the connection test message. Context and stack traces are never sent.
     */
    protected function configureLogivelle(): void
    {
        Log::listen(static function (MessageLogged $event): void {
            $keys = config('services.logivelle.keys', []);

            if (! config('services.logivelle.url') || ! is_array($keys) || array_filter($keys) === []) {
                return;
            }

            $explicit = array_key_exists('logivelle_stream', $event->context);
            $stream = $explicit ? $event->context['logivelle_stream'] : config('services.logivelle.default');

            if (! is_string($stream) || empty($keys[$stream])) {
                return;
            }

            if (! $explicit && in_array($event->level, ['debug', 'info', 'notice'], true) && $event->message !== Logivelle::TEST_MESSAGE) {
                return;
            }

            Logivelle::send((string) $event->message, $event->level, key: (string) $keys[$stream]);
        });
    }

    /**
     * VAPID keys may live in the database: load them right before the push channel is built
     * (web requests and queue workers alike).
     */
    protected function configureWebPush(): void
    {
        $this->app->beforeResolving(WebPushChannel::class, fn () => $this->app->make(VapidKeys::class)->configure());
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}

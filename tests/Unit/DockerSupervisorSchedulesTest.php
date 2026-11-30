<?php

test('docker supervisord config runs laravel schedule worker', function (): void {
    $path = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'docker'.DIRECTORY_SEPARATOR.'supervisord.conf';

    expect(file_exists($path))->toBeTrue();

    $contents = file_get_contents($path);
    expect($contents)->not->toBeFalse()
        ->and($contents)->toContain('[program:schedule-worker]')
        ->and($contents)->toContain('artisan schedule:work');
});

test('octane runs on frankenphp with the custom caddyfile', function (): void {
    $docker = dirname(__DIR__, 2).DIRECTORY_SEPARATOR.'docker'.DIRECTORY_SEPARATOR;

    expect(file_get_contents($docker.'supervisord.conf'))
        ->toContain('octane:start --server=frankenphp')
        ->toContain('--caddyfile=/var/www/html/docker/Caddyfile');

    expect(file_get_contents($docker.'Caddyfile'))
        ->toContain('frankenphp-worker.php')
        ->toContain('{$CADDY_SERVER_WORKER_DIRECTIVE}')
        ->toContain('immutable');
});

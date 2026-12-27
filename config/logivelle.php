<?php

/*
|--------------------------------------------------------------------------
| Logivelle log shipping (logivelle/laravel)
|--------------------------------------------------------------------------
|
| Published from the logivelle/laravel package. Disabled until LOGIVELLE_URL and at
| least the "app" key are set. The default log channel goes to "app"; CoreArr routes
| authentication events to "security" with a `logivelle_stream` context key, so they
| are still written to the local logs. Docs: https://github.com/pokertour/Logivelle-Laravel
|
*/

$streams = [];
foreach (['app', 'security', 'schedule'] as $name) {
    $suffix = strtoupper($name);
    $streams[$name] = [
        // LOGIVELLE_KEY (CoreArr <= 0.1.5) keeps working for the app stream.
        'key' => env('LOGIVELLE_KEY_'.$suffix, $name === 'app' ? env('LOGIVELLE_KEY') : null),
        'mode' => env('LOGIVELLE_MODE_'.$suffix, 'standard'),
        'dir' => env('LOGIVELLE_DIR_'.$suffix),
    ];
}

return [
    'enabled' => env('LOGIVELLE_ENABLED', true),
    'url' => env('LOGIVELLE_URL'),
    'streams' => $streams,
    'channels' => ['security' => 'security', 'schedule' => 'schedule'],
    'default_stream' => 'app',
    'release' => env('LOGIVELLE_RELEASE', env('APP_VERSION')),
    // Extra context keys redacted before sending (common secret names are always masked).
    'mask' => ['base_url', 'cookie', 'credentials', 'webhook_token'],
    'timeout_ms' => (int) env('LOGIVELLE_TIMEOUT_MS', 1500),
    'buffer' => env('LOGIVELLE_BUFFER'),
];

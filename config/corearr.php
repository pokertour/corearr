<?php

return [
    /*
    |--------------------------------------------------------------------------
    | CoreArr Versioning
    |--------------------------------------------------------------------------
    |
    | This value determines the current version of the application.
    | It is provided as an environment variable (not from .env)
    | or defaults to 'local-dev' if not present.
    |
    */
    'version' => env('APP_VERSION', 'local-dev'),

    /*
    |--------------------------------------------------------------------------
    | qBittorrent speed graph (scheduled sampling)
    |--------------------------------------------------------------------------
    |
    | How often the scheduler records DL/UL speeds (minutes), and how long rows
    | are kept before deletion. Requires `php artisan schedule:run` (or Laravel
    | Cloud scheduler) plus a configured queue/runner when using async queues.
    |
    */
    'qbittorrent_speed_sample_interval_minutes' => max(1, min(60, (int) env('QBITTORRENT_SPEED_SAMPLE_INTERVAL_MINUTES', 5))),

    'qbittorrent_speed_sample_retention_hours' => max(1, min(168, (int) env('QBITTORRENT_SPEED_RETENTION_HOURS', 24))),

    /*
    |--------------------------------------------------------------------------
    | Notifications
    |--------------------------------------------------------------------------
    |
    | A "low disk space" alert is raised when the free space of a Sonarr or
    | Radarr root folder drops below this percentage.
    |
    */
    'disk_space_alert_percent' => max(1, min(50, (int) env('COREARR_DISK_ALERT_PERCENT', 10))),

    /*
    |--------------------------------------------------------------------------
    | Playback statistics (Emby / Jellyfin)
    |--------------------------------------------------------------------------
    |
    | Active sessions are sampled every minute to build a playback history.
    | Entries older than this number of days are deleted.
    |
    */
    'playback_retention_days' => max(7, (int) env('COREARR_PLAYBACK_RETENTION_DAYS', 365)),

    /*
    |--------------------------------------------------------------------------
    | Release-day notifications
    |--------------------------------------------------------------------------
    |
    | Time (HH:MM, app timezone) of the daily push listing requested titles
    | released today.
    |
    */
    'release_notification_time' => preg_match('/^\d{2}:\d{2}$/', (string) env('COREARR_RELEASE_NOTIFICATION_TIME', '09:00')) ? env('COREARR_RELEASE_NOTIFICATION_TIME', '09:00') : '09:00',
];

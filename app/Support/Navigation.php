<?php

namespace App\Support;

/**
 * Single source of truth for the app navigation (sidebar, tab bar, command palette).
 */
class Navigation
{
    /**
     * @return array<string, array<int, array{route: string, label: string, icon: string}>>
     */
    public static function groups(): array
    {
        return [
            'messages.nav_overview' => [
                self::item('dashboard', 'messages.dashboard', 'M4 5a1 1 0 011-1h5a1 1 0 011 1v5a1 1 0 01-1 1H5a1 1 0 01-1-1V5zm9 0a1 1 0 011-1h5a1 1 0 011 1v3a1 1 0 01-1 1h-5a1 1 0 01-1-1V5zM4 15a1 1 0 011-1h5a1 1 0 011 1v4a1 1 0 01-1 1H5a1 1 0 01-1-1v-4zm9-3a1 1 0 011-1h5a1 1 0 011 1v7a1 1 0 01-1 1h-5a1 1 0 01-1-1v-7z'),
                self::item('calendar', 'messages.calendar', 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z'),
                self::item('playback', 'messages.playback_stats', 'M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z M21 12a9 9 0 11-18 0 9 9 0 0118 0z'),
                self::item('activity', 'messages.activity', 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9'),
            ],
            'messages.nav_library' => [
                self::item('media', 'messages.media', 'M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z'),
                self::item('requests', 'messages.requests', 'M12 4v16m8-8H4'),
                self::item('torrents', 'messages.torrents', 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4'),
                self::item('prowlarr', 'messages.indexers', 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z'),
                self::item('actions', 'messages.actions_center', 'M13 10V3L4 14h7v7l9-11h-7z'),
                self::item('cleanup', 'messages.cleanup', 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16'),
            ],
            'messages.nav_system' => [
                self::item('settings', 'messages.settings', 'M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z M15 12a3 3 0 11-6 0 3 3 0 016 0z'),
                self::item('profile', 'messages.profile', 'M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z'),
                self::item('about', 'messages.about', 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z'),
            ],
        ];
    }

    /**
     * @return array<int, array{route: string, label: string, icon: string}>
     */
    public static function flat(): array
    {
        return array_merge(...array_values(self::groups()));
    }

    /**
     * @return array{route: string, label: string, icon: string}
     */
    public static function find(string $route): array
    {
        return collect(self::flat())->firstWhere('route', $route);
    }

    /**
     * @return array{route: string, label: string, icon: string}
     */
    private static function item(string $route, string $label, string $icon): array
    {
        return ['route' => $route, 'label' => $label, 'icon' => $icon];
    }
}

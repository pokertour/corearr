<?php

namespace App\Support;

/**
 * Display metadata (name, brand gradient, monogram) of the supported tools.
 */
class ServiceMeta
{
    /**
     * Logos live in public/assets/services (from homarr-labs/dashboard-icons, trademarks of their owners).
     *
     * @var array<string, array{label: string, color: string, letter: string}>
     */
    private const SERVICES = [
        'sonarr' => ['label' => 'Sonarr', 'color' => 'from-sky-500 to-blue-600', 'letter' => 'S'],
        'radarr' => ['label' => 'Radarr', 'color' => 'from-amber-400 to-orange-500', 'letter' => 'R'],
        'prowlarr' => ['label' => 'Prowlarr', 'color' => 'from-orange-400 to-rose-500', 'letter' => 'P'],
        'qbittorrent' => ['label' => 'qBittorrent', 'color' => 'from-blue-500 to-indigo-600', 'letter' => 'qB'],
        'jellyseerr' => ['label' => 'Jellyseerr', 'color' => 'from-indigo-500 to-purple-600', 'letter' => 'Js'],
        'jellyfin' => ['label' => 'Jellyfin', 'color' => 'from-violet-500 to-fuchsia-500', 'letter' => 'J'],
        'emby' => ['label' => 'Emby', 'color' => 'from-emerald-500 to-green-600', 'letter' => 'E'],
        'mediaserver' => ['label' => 'Media server', 'color' => 'from-violet-500 to-fuchsia-500', 'letter' => 'M'],
    ];

    /**
     * @return array{label: string, color: string, letter: string, logo: string|null}
     */
    public static function get(string $service): array
    {
        $meta = self::SERVICES[$service] ?? ['label' => ucfirst($service), 'color' => 'from-zinc-500 to-zinc-700', 'letter' => strtoupper(substr($service, 0, 1))];

        return $meta + ['logo' => self::logo($service)];
    }

    public static function logo(string $service): ?string
    {
        return is_file(public_path("assets/services/{$service}.svg")) ? "/assets/services/{$service}.svg" : null;
    }
}

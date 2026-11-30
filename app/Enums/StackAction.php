<?php

namespace App\Enums;

/**
 * One-click maintenance actions sent to the media stack through each tool's API.
 */
enum StackAction: string
{
    case SonarrRefresh = 'sonarr.refresh';
    case SonarrRssSync = 'sonarr.rss_sync';
    case SonarrMissingSearch = 'sonarr.missing_search';
    case SonarrCutoffSearch = 'sonarr.cutoff_search';
    case SonarrBackup = 'sonarr.backup';
    case SonarrHealthCheck = 'sonarr.health_check';
    case RadarrRefresh = 'radarr.refresh';
    case RadarrRssSync = 'radarr.rss_sync';
    case RadarrMissingSearch = 'radarr.missing_search';
    case RadarrCutoffSearch = 'radarr.cutoff_search';
    case RadarrBackup = 'radarr.backup';
    case RadarrHealthCheck = 'radarr.health_check';
    case ProwlarrAppSync = 'prowlarr.app_sync';
    case ProwlarrHealthCheck = 'prowlarr.health_check';
    case ProwlarrBackup = 'prowlarr.backup';
    case MediaServerLibraryScan = 'mediaserver.library_scan';
    case JellyseerrAvailabilitySync = 'jellyseerr.availability_sync';
    case JellyseerrDownloadSync = 'jellyseerr.download_sync';
    case QbitPauseAll = 'qbittorrent.pause_all';
    case QbitResumeAll = 'qbittorrent.resume_all';
    case QbitToggleSpeedLimit = 'qbittorrent.toggle_speed_limit';

    public function service(): string
    {
        return explode('.', $this->value)[0];
    }

    /**
     * Service settings rows that make this action available.
     *
     * @return array<int, string>
     */
    public function requiredServices(): array
    {
        return $this->service() === 'mediaserver' ? ['emby', 'jellyfin'] : [$this->service()];
    }

    /**
     * Name of the *arr command (Sonarr / Radarr / Prowlarr), or null for other tools.
     */
    public function arrCommand(): ?string
    {
        return match ($this) {
            self::SonarrRefresh => 'RefreshSeries',
            self::RadarrRefresh => 'RefreshMovie',
            self::SonarrRssSync, self::RadarrRssSync => 'RssSync',
            self::SonarrMissingSearch => 'MissingEpisodeSearch',
            self::RadarrMissingSearch => 'MissingMoviesSearch',
            self::SonarrCutoffSearch => 'CutoffUnmetEpisodeSearch',
            self::RadarrCutoffSearch => 'CutoffUnmetMoviesSearch',
            self::SonarrBackup, self::RadarrBackup, self::ProwlarrBackup => 'Backup',
            self::SonarrHealthCheck, self::RadarrHealthCheck, self::ProwlarrHealthCheck => 'CheckHealth',
            self::ProwlarrAppSync => 'ApplicationIndexerSync',
            default => null,
        };
    }

    /**
     * Heavy actions (hitting every indexer, pausing everything...) ask for confirmation.
     */
    public function needsConfirmation(): bool
    {
        return in_array($this, [
            self::SonarrMissingSearch, self::RadarrMissingSearch,
            self::SonarrCutoffSearch, self::RadarrCutoffSearch,
            self::QbitPauseAll,
        ], true);
    }

    public function label(): string
    {
        return __('messages.action_'.str_replace('.', '_', $this->value));
    }

    public function description(): string
    {
        return __('messages.action_'.str_replace('.', '_', $this->value).'_desc');
    }

    public function icon(): string
    {
        return match ($this) {
            self::SonarrRefresh, self::RadarrRefresh, self::MediaServerLibraryScan => 'M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15',
            self::SonarrRssSync, self::RadarrRssSync => 'M6 5c7.18 0 13 5.82 13 13M6 11a7 7 0 017 7m-6 0a1 1 0 11-2 0 1 1 0 012 0z',
            self::SonarrMissingSearch, self::RadarrMissingSearch => 'M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z',
            self::SonarrCutoffSearch, self::RadarrCutoffSearch => 'M5 10l7-7m0 0l7 7m-7-7v18',
            self::SonarrBackup, self::RadarrBackup, self::ProwlarrBackup => 'M8 7H5a2 2 0 00-2 2v9a2 2 0 002 2h14a2 2 0 002-2V9a2 2 0 00-2-2h-3m-1 4l-3 3m0 0l-3-3m3 3V4',
            self::SonarrHealthCheck, self::RadarrHealthCheck, self::ProwlarrHealthCheck => 'M4.318 6.318a4.5 4.5 0 000 6.364L12 20.364l7.682-7.682a4.5 4.5 0 00-6.364-6.364L12 7.636l-1.318-1.318a4.5 4.5 0 00-6.364 0z',
            self::ProwlarrAppSync, self::JellyseerrAvailabilitySync, self::JellyseerrDownloadSync => 'M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4',
            self::QbitPauseAll => 'M10 9v6m4-6v6m7-3a9 9 0 11-18 0 9 9 0 0118 0z',
            self::QbitResumeAll => 'M14.752 11.168l-3.197-2.132A1 1 0 0010 9.87v4.263a1 1 0 001.555.832l3.197-2.132a1 1 0 000-1.664z M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            self::QbitToggleSpeedLimit => 'M13 10V3L4 14h7v7l9-11h-7z',
        };
    }

    /**
     * @return array<string, array<int, self>>
     */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::cases() as $action) {
            $groups[$action->service()][] = $action;
        }

        return $groups;
    }
}

<?php

namespace App\Enums;

enum NotificationCategory: string
{
    case DownloadCompleted = 'download_completed';
    case MediaImported = 'media_imported';
    case MediaGrabbed = 'media_grabbed';
    case MediaRequested = 'media_requested';
    case ReleaseDay = 'release_day';
    case HealthIssue = 'health_issue';
    case DiskSpaceLow = 'disk_space_low';
    case IndexerDown = 'indexer_down';
    case System = 'system';

    public function label(): string
    {
        return __('messages.notif_cat_'.$this->value);
    }

    public function description(): string
    {
        return __('messages.notif_cat_'.$this->value.'_desc');
    }

    public function icon(): string
    {
        return match ($this) {
            self::DownloadCompleted => 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4',
            self::MediaImported => 'M5 13l4 4L19 7',
            self::MediaRequested => 'M12 4v16m8-8H4',
            self::ReleaseDay => 'M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z',
            self::MediaGrabbed => 'M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M9 19l3 3m0 0l3-3m-3 3V10',
            self::HealthIssue => 'M12 9v2m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z',
            self::DiskSpaceLow => 'M4 7v10c0 2.21 3.582 4 8 4s8-1.79 8-4V7M4 7c0 2.21 3.582 4 8 4s8-1.79 8-4M4 7c0-2.21 3.582-4 8-4s8 1.79 8 4',
            self::IndexerDown => 'M18.364 5.636l-12.728 12.728M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
            self::System => 'M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z',
        };
    }

    /**
     * Categories a user may opt in/out of (System messages are always delivered).
     *
     * @return array<int, self>
     */
    public static function configurable(): array
    {
        return array_values(array_filter(self::cases(), fn (self $category) => $category !== self::System));
    }
}

<?php

namespace App\Services\Notifications;

use App\Enums\NotificationCategory;
use App\Models\ServiceSetting;
use App\Services\MediaStack\MediaStackService;
use Illuminate\Support\Facades\Cache;

/**
 * Polls the media stack and raises notifications on state *transitions*
 * (a torrent finishing, a disk crossing the threshold, an indexer failing...).
 *
 * The previous state is kept in the cache; the very first run only records a
 * baseline so installing CoreArr doesn't flood users with old events.
 */
class StackMonitor
{
    private const STATE_KEY = 'corearr:monitor:state:v1';

    public function __construct(
        private MediaStackService $mediaStack,
        private StackNotifier $notifier,
    ) {}

    public function run(): void
    {
        $previous = Cache::get(self::STATE_KEY);
        $activeServices = ServiceSetting::where('is_active', true)->whereNotNull('base_url')->pluck('service_name')->all();

        $current = [
            'completed_torrents' => in_array('qbittorrent', $activeServices, true) ? $this->completedTorrents() : null,
            'low_disks' => array_intersect(['sonarr', 'radarr'], $activeServices) !== [] ? $this->lowDisks() : null,
            'failing_indexers' => in_array('prowlarr', $activeServices, true) ? $this->failingIndexers() : null,
        ];

        if (is_array($previous)) {
            $this->notifyCompletedTorrents($previous['completed_torrents'] ?? null, $current['completed_torrents']);
            $this->notifyLowDisks($previous['low_disks'] ?? null, $current['low_disks']);
            $this->notifyFailingIndexers($previous['failing_indexers'] ?? null, $current['failing_indexers']);
        }

        // Keep the previous snapshot of a service that was momentarily unreachable.
        foreach ($current as $key => $value) {
            if ($value === null && is_array($previous) && array_key_exists($key, $previous)) {
                $current[$key] = $previous[$key];
            }
        }

        Cache::forever(self::STATE_KEY, $current);
    }

    /**
     * @return array<string, string>|null hash => name
     */
    private function completedTorrents(): ?array
    {
        $data = $this->mediaStack->getQbitData();

        if (! isset($data['torrents']) || ! is_array($data['torrents'])) {
            return null;
        }

        return collect($data['torrents'])
            ->filter(fn ($torrent) => is_array($torrent) && (float) ($torrent['progress'] ?? 0) >= 1)
            ->map(fn (array $torrent) => (string) ($torrent['name'] ?? ''))
            ->all();
    }

    /**
     * @return array<string, int>|null "service:path" => free percent
     */
    private function lowDisks(): ?array
    {
        $threshold = (int) config('corearr.disk_space_alert_percent', 10);
        $stats = $this->mediaStack->getArrStats();

        return collect(['sonarr', 'radarr'])
            ->mapWithKeys(function (string $service) use ($stats) {
                $disk = $stats[$service]['disk'] ?? null;

                if (! $disk || empty($disk['total'])) {
                    return [];
                }

                return [$service.':'.($disk['path'] ?? '/') => (int) floor(($disk['free'] / $disk['total']) * 100)];
            })
            ->filter(fn (int $freePercent) => $freePercent < $threshold)
            ->all();
    }

    /**
     * @return array<int, string>|null indexer id => name
     */
    private function failingIndexers(): ?array
    {
        $indexers = $this->mediaStack->getIndexers();

        if ($indexers === []) {
            return null;
        }

        $failingIds = collect($this->mediaStack->getIndexersStatus())->pluck('indexerId')->map(fn ($id) => (int) $id)->all();

        return collect($indexers)
            ->filter(fn ($indexer) => is_array($indexer) && ($indexer['enable'] ?? false))
            ->filter(fn (array $indexer) => in_array((int) ($indexer['id'] ?? 0), $failingIds, true) || ! empty($indexer['lastError']))
            ->mapWithKeys(fn (array $indexer) => [(int) $indexer['id'] => (string) ($indexer['name'] ?? '#'.$indexer['id'])])
            ->all();
    }

    /**
     * @param  array<string, string>|null  $before
     * @param  array<string, string>|null  $after
     */
    private function notifyCompletedTorrents(?array $before, ?array $after): void
    {
        if ($before === null || $after === null) {
            return;
        }

        $newlyCompleted = array_diff_key($after, $before);

        if (count($newlyCompleted) > 3) {
            $this->notifier->send(
                NotificationCategory::DownloadCompleted,
                __('messages.notif_downloads_completed_title', ['count' => count($newlyCompleted)]),
                implode(' · ', array_slice($newlyCompleted, 0, 3)).'…',
                route('torrents', absolute: false),
                'downloads-batch',
            );

            return;
        }

        foreach ($newlyCompleted as $hash => $name) {
            $this->notifier->send(
                NotificationCategory::DownloadCompleted,
                __('messages.notif_download_completed_title'),
                $name,
                route('torrents', absolute: false),
                'download-'.$hash,
            );
        }
    }

    /**
     * @param  array<string, int>|null  $before
     * @param  array<string, int>|null  $after
     */
    private function notifyLowDisks(?array $before, ?array $after): void
    {
        if ($before === null || $after === null) {
            return;
        }

        foreach (array_diff_key($after, $before) as $disk => $freePercent) {
            [$service, $path] = explode(':', $disk, 2);

            $this->notifier->send(
                NotificationCategory::DiskSpaceLow,
                __('messages.notif_disk_low_title'),
                __('messages.notif_disk_low_body', ['service' => ucfirst($service), 'path' => $path, 'percent' => $freePercent]),
                route('dashboard', absolute: false),
                'disk-'.md5($disk),
            );
        }
    }

    /**
     * @param  array<int, string>|null  $before
     * @param  array<int, string>|null  $after
     */
    private function notifyFailingIndexers(?array $before, ?array $after): void
    {
        if ($before === null || $after === null) {
            return;
        }

        $newlyFailing = array_diff_key($after, $before);

        if ($newlyFailing !== []) {
            $this->notifier->send(
                NotificationCategory::IndexerDown,
                __('messages.notif_indexer_down_title'),
                implode(', ', $newlyFailing),
                route('prowlarr', absolute: false),
                'indexers-down',
            );
        }
    }
}

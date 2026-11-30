<?php

namespace App\Services\Webhooks;

use App\Enums\NotificationCategory;

/**
 * Turns a Sonarr / Radarr "Webhook" connection payload into a human notification.
 */
class ArrWebhookTranslator
{
    /**
     * @param  array<string, mixed>  $payload
     * @return array{category: NotificationCategory, title: string, body: string, url: string, tag: string}|null
     */
    public function translate(string $service, array $payload): ?array
    {
        if ($service === 'jellyseerr') {
            return $this->translateJellyseerr($payload);
        }

        $eventType = (string) ($payload['eventType'] ?? '');
        $subject = $this->subject($service, $payload);
        $quality = data_get($payload, 'release.quality') ?? data_get($payload, 'episodeFile.quality') ?? data_get($payload, 'movieFile.quality');
        $url = route('media', absolute: false);

        return match ($eventType) {
            'Test' => [
                'category' => NotificationCategory::System,
                'title' => __('messages.webhook_test_title', ['service' => ucfirst($service)]),
                'body' => __('messages.webhook_test_body'),
                'url' => route('settings', absolute: false),
                'tag' => "webhook-test-$service",
            ],
            'Grab' => [
                'category' => NotificationCategory::MediaGrabbed,
                'title' => __('messages.webhook_grab_title'),
                'body' => trim($subject.($quality ? " · $quality" : '')),
                'url' => route('torrents', absolute: false),
                'tag' => 'grab-'.md5($subject),
            ],
            'Download' => [
                'category' => NotificationCategory::MediaImported,
                'title' => ($payload['isUpgrade'] ?? false) ? __('messages.webhook_upgrade_title') : __('messages.webhook_import_title'),
                'body' => trim($subject.($quality ? " · $quality" : '')),
                'url' => $url,
                'tag' => 'import-'.md5($subject),
            ],
            'Health' => [
                'category' => NotificationCategory::HealthIssue,
                'title' => __('messages.webhook_health_title', ['service' => ucfirst($service)]),
                'body' => (string) ($payload['message'] ?? ''),
                'url' => route('dashboard', absolute: false),
                'tag' => "health-$service",
            ],
            'HealthRestored' => [
                'category' => NotificationCategory::HealthIssue,
                'title' => __('messages.webhook_health_restored_title', ['service' => ucfirst($service)]),
                'body' => (string) ($payload['message'] ?? ''),
                'url' => route('dashboard', absolute: false),
                'tag' => "health-$service",
            ],
            'ManualInteractionRequired' => [
                'category' => NotificationCategory::HealthIssue,
                'title' => __('messages.webhook_manual_title'),
                'body' => $subject,
                'url' => route('torrents', absolute: false),
                'tag' => 'manual-'.md5($subject),
            ],
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function subject(string $service, array $payload): string
    {
        if ($service === 'radarr') {
            $title = (string) data_get($payload, 'movie.title', data_get($payload, 'remoteMovie.title', ''));
            $year = data_get($payload, 'movie.year');

            return $year ? "$title ($year)" : $title;
        }

        $series = (string) data_get($payload, 'series.title', '');
        $episodes = collect($payload['episodes'] ?? [])
            ->filter(fn ($episode) => is_array($episode))
            ->map(fn (array $episode) => sprintf('S%02dE%02d', (int) ($episode['seasonNumber'] ?? 0), (int) ($episode['episodeNumber'] ?? 0)))
            ->take(3)
            ->implode(', ');

        return trim($series.($episodes !== '' ? " — $episodes" : ''));
    }

    /**
     * Jellyseerr "Webhook" agent with its default JSON payload.
     *
     * @param  array<string, mixed>  $payload
     * @return array{category: NotificationCategory, title: string, body: string, url: string, tag: string}|null
     */
    private function translateJellyseerr(array $payload): ?array
    {
        $type = (string) ($payload['notification_type'] ?? '');
        $subject = (string) ($payload['subject'] ?? '');
        $user = (string) data_get($payload, 'request.requestedBy_username', '');
        $tag = 'request-'.md5($subject);

        [$category, $title, $url] = match ($type) {
            'TEST_NOTIFICATION' => [NotificationCategory::System, __('messages.webhook_test_title', ['service' => 'Jellyseerr']), route('settings', absolute: false)],
            'MEDIA_PENDING' => [NotificationCategory::MediaRequested, __('messages.webhook_request_pending_title'), route('requests', ['tab' => 'requests'], absolute: false)],
            'MEDIA_AUTO_APPROVED', 'MEDIA_APPROVED' => [NotificationCategory::MediaRequested, __('messages.webhook_request_approved_title'), route('requests', ['tab' => 'requests', 'filter' => 'approved'], absolute: false)],
            'MEDIA_AVAILABLE' => [NotificationCategory::MediaImported, __('messages.webhook_request_available_title'), route('requests', ['tab' => 'requests', 'filter' => 'available'], absolute: false)],
            'MEDIA_DECLINED' => [NotificationCategory::MediaRequested, __('messages.webhook_request_declined_title'), route('requests', ['tab' => 'requests', 'filter' => 'all'], absolute: false)],
            'MEDIA_FAILED' => [NotificationCategory::HealthIssue, __('messages.webhook_request_failed_title'), route('requests', ['tab' => 'requests', 'filter' => 'failed'], absolute: false)],
            default => [null, null, null],
        };

        if ($category === null) {
            return null;
        }

        $body = $type === 'TEST_NOTIFICATION'
            ? __('messages.webhook_test_body')
            : trim($subject.($user !== '' ? ' · '.__('messages.requested_by_user', ['user' => $user]) : ''));

        return ['category' => $category, 'title' => $title, 'body' => $body, 'url' => $url, 'tag' => $tag];
    }
}

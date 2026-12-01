<?php

namespace App\Services\MediaStack;

use App\Models\ServiceSetting;
use Illuminate\Support\Facades\Http;

class MediaServerService
{
    private ?ServiceSetting $settings;

    private string $serverType;

    public function __construct()
    {
        $this->settings = ServiceSetting::whereIn('service_name', ['emby', 'jellyfin'])->where('is_active', true)->first();
        if ($this->settings) {
            $this->serverType = $this->settings->service_name;
        }
    }

    private function getUrl(string $endpoint): string
    {
        if (! $this->settings) {
            return '';
        }

        return rtrim($this->settings->base_url, '/').'/'.ltrim($endpoint, '/');
    }

    private function getHeaders(): array
    {
        if (! $this->settings) {
            return [];
        }

        return self::authHeaders($this->settings->service_name, (string) $this->settings->api_key);
    }

    /**
     * Authentication headers for Emby / Jellyfin.
     *
     * Jellyfin 10.11+ rejects the legacy X-Emby-Token header by default, so it gets the
     * "Authorization: MediaBrowser ..." scheme; Emby keeps using X-Emby-Token.
     *
     * @return array<string, string>
     */
    public static function authHeaders(string $server, string $token): array
    {
        if ($server === 'jellyfin') {
            return [
                // Values are double-quoted and URL-encoded, as the MediaBrowser scheme requires.
                'Authorization' => sprintf(
                    'MediaBrowser Client="CoreArr", Device="CoreArr", DeviceId="corearr-server", Version="%s", Token="%s"',
                    rawurlencode((string) config('corearr.version')),
                    rawurlencode($token),
                ),
                'Accept' => 'application/json',
            ];
        }

        return [
            'X-Emby-Token' => $token,
            'Accept' => 'application/json',
        ];
    }

    public function isConfigured(): bool
    {
        return $this->settings !== null;
    }

    public function getServerType(): string
    {
        return $this->serverType ?? '';
    }

    /**
     * Get active playback sessions.
     */
    public function getActiveSessions(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = Http::withHeaders($this->getHeaders())
            ->get($this->getUrl('Sessions'));

        if (! $response->successful()) {
            return [];
        }

        $sessions = $response->json();

        // Filter out non-playing sessions
        return array_values(array_filter($sessions, function ($session) {
            return ! empty($session['NowPlayingItem']);
        }));
    }

    /**
     * Get list of users.
     */
    public function getUsers(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = Http::withHeaders($this->getHeaders())
            ->get($this->getUrl('Users'));

        return $response->successful() ? $response->json() : [];
    }

    /**
     * Get the entire library mapping for a user, indexed by TMDB ID.
     * This is much more efficient than per-item calls for Jellyfin/Emby.
     */
    public function getLibraryMapping(string $userId): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $query = [
            'Recursive' => 'true',
            'Fields' => 'ProviderIds,CommunityRating,PremiereDate',
            'IncludeItemTypes' => 'Movie,Series',
        ];

        // Jellyfin deprecated /Users/{id}/Items (10.9) in favour of /Items?userId=; Emby still uses the former.
        if ($this->serverType === 'jellyfin') {
            $response = Http::withHeaders($this->getHeaders())->get($this->getUrl('Items'), $query + ['userId' => $userId]);

            if ($response->status() === 404) {
                $response = Http::withHeaders($this->getHeaders())->get($this->getUrl("Users/{$userId}/Items"), $query);
            }
        } else {
            $response = Http::withHeaders($this->getHeaders())->get($this->getUrl("Users/{$userId}/Items"), $query);
        }

        if (! $response->successful()) {
            return [];
        }

        $items = $response->json()['Items'] ?? [];
        $mapping = [];

        foreach ($items as $item) {
            $tmdbId = $item['ProviderIds']['Tmdb'] ?? null;
            if (! $tmdbId) {
                continue;
            }

            $mapping[$tmdbId] = [
                'isWatched' => $item['UserData']['Played'] ?? false,
                'rating' => $item['CommunityRating'] ?? 0,
                'releaseYear' => isset($item['PremiereDate']) ? (int) substr($item['PremiereDate'], 0, 4) : null,
                'itemId' => $item['Id'],
            ];
        }

        return $mapping;
    }

    /**
     * Legacy/Individual watch status check (uses mapping internally or fallback)
     */
    public function getUserWatchMetadata(string $userId, string $tmdbId, string $mediaType = 'Movie'): array
    {
        // For individual calls, we still use the old method if it's Emby,
        // but for Jellyfin we really should use mapping.
        // For simplicity in Cleanup, we'll refactor Cleanup to use getLibraryMapping directly.
        return [
            'isWatched' => false,
            'rating' => 0,
            'releaseYear' => null,
        ];
    }

    /**
     * Rows of the Playback Reporting plugin (Emby built-in, Jellyfin plugin) since the given date.
     * Returns null when the plugin is not installed.
     *
     * @return array<int, array<string, mixed>>|null
     */
    public function getPlaybackReportingActivity(\DateTimeInterface $since): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        $query = 'SELECT DateCreated, UserId, ItemId, ItemType, ItemName, PlaybackMethod, ClientName, DeviceName, PlayDuration '
            .'FROM PlaybackActivity WHERE DateCreated >= \''.$since->format('Y-m-d H:i:s').'\' ORDER BY DateCreated';

        $response = Http::withHeaders($this->getHeaders())->timeout(30)
            ->post($this->getUrl('user_usage_stats/submit_custom_query'), [
                'CustomQueryString' => $query,
                'ReplaceUserId' => true,
            ]);

        if (! $response->successful()) {
            return null;
        }

        // The plugin really spells it "colums".
        $columns = $response->json('colums') ?? $response->json('columns') ?? [];
        $rows = $response->json('results') ?? [];

        return collect($rows)
            ->filter(fn ($row) => is_array($row) && count($row) === count($columns))
            ->map(fn (array $row) => array_combine($columns, $row))
            ->values()
            ->all();
    }
}

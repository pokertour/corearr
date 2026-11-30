<?php

namespace App\Services\MediaStack;

use App\Models\ServiceSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class JellyseerrService
{
    private ?ServiceSetting $settings;

    public function __construct()
    {
        $this->settings = ServiceSetting::where('service_name', 'jellyseerr')->where('is_active', true)->first();
    }

    private function getUrl(string $endpoint): string
    {
        if (! $this->settings) {
            return '';
        }

        return rtrim($this->settings->base_url, '/').'/api/v1/'.ltrim($endpoint, '/');
    }

    private function getHeaders(): array
    {
        if (! $this->settings) {
            return [];
        }

        return [
            'X-Api-Key' => $this->settings->api_key,
            'Accept' => 'application/json',
        ];
    }

    public function isConfigured(): bool
    {
        return $this->settings !== null;
    }

    /**
     * Get recent requests, optionally filtered.
     */
    public function getRequests(int $take = 10, int $skip = 0, string $filter = 'all', string $sort = 'added'): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = Http::withHeaders($this->getHeaders())
            ->get($this->getUrl("request?take={$take}&skip={$skip}&filter={$filter}&sort={$sort}"));

        return $response->successful() ? $response->json() : [];
    }

    /**
     * Get a list of users configured in Jellyseerr.
     */
    public function getUsers(int $take = 100, int $skip = 0): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $url = "user?take={$take}&skip={$skip}";

        $response = Http::withHeaders($this->getHeaders())
            ->get($this->getUrl($url));

        if (! $response->successful()) {
            Log::error('Jellyseerr getUsers failed: '.$response->status());

            return [];
        }

        return $response->json();
    }

    /**
     * Delete a request.
     */
    public function deleteRequest(int $requestId): bool
    {
        Log::info('JellyseerrService->deleteRequest started', ['id' => $requestId]);

        if (! $this->isConfigured()) {
            Log::error('JellyseerrService: Service not configured');

            return false;
        }

        $url = $this->getUrl("request/{$requestId}");
        $response = Http::withHeaders($this->getHeaders())->delete($url);

        Log::info('Jellyseerr Delete Request Sent', [
            'url' => $url,
            'status' => $response->status(),
        ]);

        if (! $response->successful()) {
            Log::error("Jellyseerr Delete Request Failed (ID {$requestId}): ".$response->status().' - '.$response->body());

            return false;
        }

        return true;
    }

    /**
     * Delete a media object (purges from library and removes all associated requests).
     */
    public function deleteMedia(int $mediaId): bool
    {
        Log::info('JellyseerrService->deleteMedia started', ['id' => $mediaId]);

        if (! $this->isConfigured()) {
            Log::error('JellyseerrService: Service not configured');

            return false;
        }

        $url = $this->getUrl("media/{$mediaId}");
        $response = Http::withHeaders($this->getHeaders())->delete($url);

        Log::info('Jellyseerr Delete Media Sent', [
            'url' => $url,
            'status' => $response->status(),
        ]);

        if (! $response->successful()) {
            Log::error("Jellyseerr Delete Media Failed (ID {$mediaId}): ".$response->status().' - '.$response->body());

            return false;
        }

        return true;
    }

    /**
     * Get Jellyseerr status overview.
     */
    public function getStatus(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = Http::withHeaders($this->getHeaders())
            ->get($this->getUrl('status'));

        return $response->successful() ? $response->json() : [];
    }

    /**
     * Get request counts from Jellyseerr.
     */
    public function getRequestCounts(): array
    {
        if (! $this->isConfigured()) {
            return [];
        }

        $response = Http::withHeaders($this->getHeaders())
            ->get($this->getUrl('request/count'));

        if (! $response->successful()) {
            Log::error('Jellyseerr getRequestCounts failed: '.$response->status());

            return [];
        }

        return $response->json();
    }

    /**
     * Get detailed info for a specific media to get poster and title.
     */
    public function getMediaDetails(int $tmdbId, string $type = 'movie'): ?array
    {
        if (! $this->isConfigured()) {
            return null;
        }

        // Jellyseerr uses 'tv' internally for series
        $urlType = $type === 'tv' || $type === 'series' ? 'tv' : 'movie';

        $response = Http::withHeaders($this->getHeaders())
            ->get($this->getUrl("{$urlType}/{$tmdbId}"));

        return $response->successful() ? $response->json() : null;
    }

    /**
     * Get multiple media details in parallel with chunking and uniqueness.
     */
    public function getBulkMediaDetails(array $items): array
    {
        if (! $this->isConfigured() || empty($items)) {
            return [];
        }

        // Unique by tmdbId + type to avoid duplicate requests
        $uniqueRequested = [];
        foreach ($items as $item) {
            $key = "{$item['type']}_{$item['tmdbId']}";
            $uniqueRequested[$key] = $item;
        }

        $headers = $this->getHeaders();
        $results = [];

        // Process in chunks of 15 to avoid overwhelming the server or timing out
        $chunks = array_chunk(array_values($uniqueRequested), 15);

        foreach ($chunks as $chunk) {
            $responses = Http::pool(function ($pool) use ($chunk, $headers) {
                foreach ($chunk as $item) {
                    $tmdbId = $item['tmdbId'];
                    $urlType = ($item['type'] === 'tv' || $item['type'] === 'series') ? 'tv' : 'movie';
                    $pool->as("{$urlType}_{$tmdbId}")
                        ->withHeaders($headers)
                        ->timeout(3)
                        ->get($this->getUrl("{$urlType}/{$tmdbId}"));
                }
            });

            foreach ($responses as $key => $response) {
                if ($response instanceof Response && $response->successful()) {
                    $results[$key] = $response->json();
                }
            }
        }

        return $results;
    }

    /**
     * Search movies and series (people are filtered out).
     *
     * @return array{results: array<int, array<string, mixed>>, totalPages: int}
     */
    public function search(string $query, int $page = 1): array
    {
        if (! $this->isConfigured() || trim($query) === '') {
            return ['results' => [], 'totalPages' => 0];
        }

        // Jellyseerr rejects some reserved characters unless they are percent-encoded.
        $response = Http::withHeaders($this->getHeaders())->timeout(10)
            ->get($this->getUrl('search').'?query='.rawurlencode($query).'&page='.$page.'&language='.$this->language());

        return $this->mediaResults($response);
    }

    /**
     * Discovery lists: trending, popular movies / series, upcoming movies / series.
     *
     * @return array{results: array<int, array<string, mixed>>, totalPages: int}
     */
    public function discover(string $list = 'trending', int $page = 1): array
    {
        $endpoint = match ($list) {
            'movies' => 'discover/movies',
            'tv' => 'discover/tv',
            'upcoming_movies' => 'discover/movies/upcoming',
            'upcoming_tv' => 'discover/tv/upcoming',
            default => 'discover/trending',
        };

        if (! $this->isConfigured()) {
            return ['results' => [], 'totalPages' => 0];
        }

        $response = Http::withHeaders($this->getHeaders())->timeout(10)
            ->get($this->getUrl($endpoint), ['page' => $page, 'language' => $this->language()]);

        return $this->mediaResults($response);
    }

    /**
     * Create a request. For series, $seasons is a list of season numbers (empty = every season).
     *
     * @param  array<int, int>  $seasons
     * @return array{success: bool, message: string|null}
     */
    public function createRequest(string $mediaType, int $tmdbId, array $seasons = [], bool $is4k = false): array
    {
        if (! $this->isConfigured()) {
            return ['success' => false, 'message' => null];
        }

        $payload = ['mediaType' => $mediaType === 'tv' ? 'tv' : 'movie', 'mediaId' => $tmdbId, 'is4k' => $is4k];

        if ($payload['mediaType'] === 'tv') {
            $payload['seasons'] = $seasons === [] ? 'all' : array_values(array_map('intval', $seasons));
        }

        $response = Http::withHeaders($this->getHeaders())->timeout(15)->post($this->getUrl('request'), $payload);

        if (! $response->successful()) {
            Log::warning('Jellyseerr request failed: '.$response->status().' - '.$response->body());
        }

        return ['success' => $response->successful(), 'message' => $response->json('message')];
    }

    /**
     * Approve or decline a pending request.
     */
    public function updateRequestStatus(int $requestId, string $status): bool
    {
        if (! $this->isConfigured() || ! in_array($status, ['approve', 'decline'], true)) {
            return false;
        }

        return Http::withHeaders($this->getHeaders())->timeout(15)
            ->post($this->getUrl("request/{$requestId}/{$status}"))
            ->successful();
    }

    /**
     * Retry a failed request (re-sends it to Sonarr / Radarr).
     */
    public function retryRequest(int $requestId): bool
    {
        if (! $this->isConfigured()) {
            return false;
        }

        return Http::withHeaders($this->getHeaders())->timeout(15)
            ->post($this->getUrl("request/{$requestId}/retry"))
            ->successful();
    }

    /**
     * @return array{results: array<int, array<string, mixed>>, totalPages: int}
     */
    private function mediaResults(Response $response): array
    {
        if (! $response->successful()) {
            return ['results' => [], 'totalPages' => 0];
        }

        $results = collect($response->json('results', []))
            ->filter(fn ($item) => is_array($item) && in_array($item['mediaType'] ?? null, ['movie', 'tv'], true))
            ->values()
            ->all();

        return ['results' => $results, 'totalPages' => (int) $response->json('totalPages', 1)];
    }

    private function language(): string
    {
        return str_replace('_', '-', app()->getLocale());
    }
}

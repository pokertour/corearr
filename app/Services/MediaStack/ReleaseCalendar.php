<?php

namespace App\Services\MediaStack;

use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Merges Sonarr / Radarr calendars with upcoming Jellyseerr requests into one list of release events.
 *
 * Event shape:
 * - id, date (Y-m-d, app timezone), time (H:i|null)
 * - type: movie|episode, release: cinema|digital|physical|airing
 * - title, subtitle, source: sonarr|radarr|jellyseerr, arrId
 * - available, requested, requestedBy, poster
 */
class ReleaseCalendar
{
    private const TMDB_IMAGE = 'https://image.tmdb.org/t/p/w185';

    public function __construct(
        private MediaStackService $mediaStack,
        private JellyseerrService $jellyseerr,
    ) {}

    /**
     * @return array<int, array<string, mixed>>
     */
    public function events(CarbonInterface $start, CarbonInterface $end): array
    {
        $requests = $this->requestedMedia();
        $calendar = $this->mediaStack->getCalendarBetween($start, $end);

        $events = collect()
            ->merge($this->radarrEvents($calendar['radarr'], $requests))
            ->merge($this->sonarrEvents($calendar['sonarr'], $requests));

        $events = $events->merge($this->requestEvents($requests, $events, $start, $end));

        return $events
            ->filter(fn (array $event) => $event['date'] >= $start->toDateString() && $event['date'] <= $end->toDateString())
            ->sortBy(fn (array $event) => $event['date'].' '.($event['time'] ?? '99:99').' '.$event['title'])
            ->values()
            ->all();
    }

    /**
     * Requested releases happening on the given day (used for release-day notifications).
     *
     * @return array<int, array<string, mixed>>
     */
    public function requestedReleasesOn(CarbonInterface $day): array
    {
        return array_values(array_filter(
            $this->events($day->copy()->startOfDay(), $day->copy()->endOfDay()),
            fn (array $event) => $event['requested'],
        ));
    }

    /**
     * @param  array<int, array<string, mixed>>  $movies
     * @param  array<string, array<int|string, array<string, mixed>>>  $requests
     * @return Collection<int, array<string, mixed>>
     */
    private function radarrEvents(array $movies, array $requests): Collection
    {
        return collect($movies)->flatMap(function (array $movie) use ($requests) {
            $movie['id'] = (int) ($movie['id'] ?? $movie['movieId'] ?? 0);
            $request = $requests['movie'][(int) ($movie['tmdbId'] ?? 0)] ?? null;

            return collect(['inCinemas' => 'cinema', 'digitalRelease' => 'digital', 'physicalRelease' => 'physical'])
                ->filter(fn (string $release, string $field) => ! empty($movie[$field]))
                ->map(fn (string $release, string $field) => [
                    'id' => "radarr-{$movie['id']}-{$release}",
                    'date' => substr((string) $movie[$field], 0, 10),
                    'time' => null,
                    'type' => 'movie',
                    'release' => $release,
                    'title' => (string) ($movie['title'] ?? '?'),
                    'subtitle' => __('messages.release_'.$release),
                    'source' => 'radarr',
                    'arrId' => (int) $movie['id'],
                    'tmdbId' => (int) ($movie['tmdbId'] ?? 0),
                    'available' => (bool) ($movie['hasFile'] ?? false),
                    'requested' => $request !== null,
                    'requestedBy' => $request['requestedBy'] ?? null,
                    'poster' => $this->arrPoster('radarr', $movie['images'] ?? []),
                ])
                ->values();
        });
    }

    /**
     * @param  array<int, array<string, mixed>>  $episodes
     * @param  array<string, array<int|string, array<string, mixed>>>  $requests
     * @return Collection<int, array<string, mixed>>
     */
    private function sonarrEvents(array $episodes, array $requests): Collection
    {
        return collect($episodes)
            ->filter(fn (array $episode) => isset($episode['id']) && (! empty($episode['airDateUtc']) || ! empty($episode['airDate'])))
            ->map(function (array $episode) use ($requests) {
                $series = $episode['series'] ?? [];
                $request = $requests['tv_tvdb'][(int) ($series['tvdbId'] ?? 0)] ?? $requests['tv'][(int) ($series['tmdbId'] ?? 0)] ?? null;
                $airsAt = ! empty($episode['airDateUtc']) ? Carbon::parse($episode['airDateUtc'])->timezone(config('app.timezone')) : null;

                return [
                    'id' => "sonarr-{$episode['id']}",
                    'date' => $airsAt?->toDateString() ?? substr((string) $episode['airDate'], 0, 10),
                    'time' => $airsAt?->format('H:i'),
                    'type' => 'episode',
                    'release' => 'airing',
                    'title' => (string) ($series['title'] ?? '?'),
                    'subtitle' => sprintf('S%02dE%02d', $episode['seasonNumber'] ?? 0, $episode['episodeNumber'] ?? 0).(! empty($episode['title']) ? ' · '.$episode['title'] : ''),
                    'source' => 'sonarr',
                    'arrId' => (int) ($episode['seriesId'] ?? $series['id'] ?? 0),
                    'tmdbId' => (int) ($series['tmdbId'] ?? 0),
                    'tvdbId' => (int) ($series['tvdbId'] ?? 0),
                    'available' => (bool) ($episode['hasFile'] ?? false),
                    'requested' => $request !== null,
                    'requestedBy' => $request['requestedBy'] ?? null,
                    'poster' => $this->arrPoster('sonarr', $series['images'] ?? []),
                ];
            });
    }

    /**
     * Upcoming requested titles that Sonarr / Radarr don't list yet (pending approval, not added...).
     *
     * @param  array<string, array<int|string, array<string, mixed>>>  $requests
     * @param  Collection<int, array<string, mixed>>  $arrEvents
     * @return Collection<int, array<string, mixed>>
     */
    private function requestEvents(array $requests, Collection $arrEvents, CarbonInterface $start, CarbonInterface $end): Collection
    {
        // Sonarr identifies series by TVDB id (TMDB only on recent versions): index both.
        $known = $arrEvents
            ->flatMap(fn (array $event) => array_filter([
                $event['tmdbId'] ? $event['type'].'|tmdb:'.$event['tmdbId'].'|'.$event['date'] : null,
                ($event['tvdbId'] ?? 0) ? $event['type'].'|tvdb:'.$event['tvdbId'].'|'.$event['date'] : null,
            ]))
            ->flip();
        $events = collect();

        foreach ($requests['movie'] as $tmdbId => $request) {
            foreach ($request['releases'] as $release => $date) {
                if (! $known->has("movie|tmdb:{$tmdbId}|{$date}")) {
                    $events->push($this->requestEvent($request, 'movie', $release, $date, null, __('messages.release_'.$release)));
                }
            }
        }

        foreach ($requests['tv'] as $tmdbId => $request) {
            $next = $request['nextEpisode'];

            $alreadyListed = $next && ($known->has("episode|tmdb:{$tmdbId}|{$next['date']}")
                || ($request['tvdbId'] && $known->has("episode|tvdb:{$request['tvdbId']}|{$next['date']}")));

            if ($next && ! $alreadyListed) {
                $events->push($this->requestEvent($request, 'episode', 'airing', $next['date'], null, $next['label']));
            }
        }

        return $events->filter(fn (array $event) => $event['date'] >= $start->toDateString() && $event['date'] <= $end->toDateString());
    }

    /**
     * @param  array<string, mixed>  $request
     * @return array<string, mixed>
     */
    private function requestEvent(array $request, string $type, string $release, string $date, ?string $time, string $subtitle): array
    {
        return [
            'id' => "request-{$type}-{$request['tmdbId']}-{$release}-{$date}",
            'date' => $date,
            'time' => $time,
            'type' => $type,
            'release' => $release,
            'title' => $request['title'],
            'subtitle' => $subtitle,
            'source' => 'jellyseerr',
            'arrId' => null,
            'tmdbId' => $request['tmdbId'],
            'available' => false,
            'requested' => true,
            'requestedBy' => $request['requestedBy'],
            'poster' => $request['poster'],
        ];
    }

    /**
     * Open Jellyseerr requests (pending or approved, not fully available), indexed for matching.
     *
     * @return array{movie: array<int, array<string, mixed>>, tv: array<int, array<string, mixed>>, tv_tvdb: array<int, array<string, mixed>>}
     */
    public function requestedMedia(): array
    {
        $empty = ['movie' => [], 'tv' => [], 'tv_tvdb' => []];

        if (! $this->jellyseerr->isConfigured()) {
            return $empty;
        }

        return Cache::remember('corearr:calendar:requests:v1', now()->addMinutes(30), function () use ($empty) {
            $requests = collect($this->jellyseerr->getRequests(100, 0, 'all', 'added')['results'] ?? [])
                ->filter(fn ($request) => is_array($request)
                    && in_array((int) ($request['status'] ?? 0), [1, 2], true)
                    && (int) ($request['media']['status'] ?? 0) !== 5
                    && ! empty($request['media']['tmdbId']));

            if ($requests->isEmpty()) {
                return $empty;
            }

            $details = $this->jellyseerr->getBulkMediaDetails($requests
                ->map(fn (array $request) => ['type' => $request['media']['mediaType'] === 'tv' ? 'tv' : 'movie', 'tmdbId' => (int) $request['media']['tmdbId']])
                ->all());

            $index = $empty;

            foreach ($requests as $request) {
                $type = $request['media']['mediaType'] === 'tv' ? 'tv' : 'movie';
                $tmdbId = (int) $request['media']['tmdbId'];
                $detail = $details["{$type}_{$tmdbId}"] ?? [];

                $entry = [
                    'tmdbId' => $tmdbId,
                    'tvdbId' => (int) ($request['media']['tvdbId'] ?? 0),
                    'title' => (string) ($detail['title'] ?? $detail['name'] ?? '#'.$tmdbId),
                    'requestedBy' => (string) ($request['requestedBy']['displayName'] ?? $request['requestedBy']['username'] ?? ''),
                    'poster' => ! empty($detail['posterPath']) ? self::TMDB_IMAGE.$detail['posterPath'] : null,
                    'releases' => $type === 'movie' ? $this->movieReleaseDates($detail) : [],
                    'nextEpisode' => $type === 'tv' ? $this->nextEpisode($detail) : null,
                ];

                $index[$type][$tmdbId] = $entry;

                if ($type === 'tv' && ! empty($request['media']['tvdbId'])) {
                    $index['tv_tvdb'][(int) $request['media']['tvdbId']] = $entry;
                }
            }

            return $index;
        });
    }

    /**
     * Earliest theatrical (3) and digital (4) release dates from TMDB data, falling back to releaseDate.
     *
     * @param  array<string, mixed>  $detail
     * @return array<string, string>
     */
    private function movieReleaseDates(array $detail): array
    {
        $dates = collect($detail['releases']['results'] ?? [])
            ->flatMap(fn ($country) => $country['release_dates'] ?? [])
            ->filter(fn ($release) => is_array($release) && ! empty($release['release_date']));

        $earliest = fn (int $type) => $dates->where('type', $type)->pluck('release_date')->map(fn ($date) => substr((string) $date, 0, 10))->sort()->first();

        return array_filter([
            'cinema' => $earliest(3) ?? (! empty($detail['releaseDate']) ? substr((string) $detail['releaseDate'], 0, 10) : null),
            'digital' => $earliest(4),
        ]);
    }

    /**
     * @param  array<string, mixed>  $detail
     * @return array{date: string, label: string}|null
     */
    private function nextEpisode(array $detail): ?array
    {
        $next = $detail['nextEpisodeToAir'] ?? null;

        if (! is_array($next) || empty($next['airDate'])) {
            return null;
        }

        return [
            'date' => substr((string) $next['airDate'], 0, 10),
            'label' => sprintf('S%02dE%02d', $next['seasonNumber'] ?? 0, $next['episodeNumber'] ?? 0).(! empty($next['name']) ? ' · '.$next['name'] : ''),
        ];
    }

    /**
     * @param  array<int, array<string, mixed>>  $images
     */
    private function arrPoster(string $service, array $images): ?string
    {
        $path = collect($images)->firstWhere('coverType', 'poster')['url'] ?? null;

        return $path ? $this->mediaStack->getPosterUrl($service, $path) : null;
    }
}

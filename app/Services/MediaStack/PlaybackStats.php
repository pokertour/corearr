<?php

namespace App\Services\MediaStack;

use App\Enums\PlayMethod;
use App\Models\PlaybackSession;
use Illuminate\Support\Collection;

/**
 * Aggregates the recorded playback history for the statistics page.
 *
 * Computed in PHP over a single query so it works the same on SQLite, MySQL and PostgreSQL.
 */
class PlaybackStats
{
    /** @var Collection<int, PlaybackSession> */
    private Collection $sessions;

    public function __construct(private int $days = 30)
    {
        $this->sessions = PlaybackSession::query()
            ->counted()
            ->where('started_at', '>=', now()->subDays($days)->startOfDay())
            ->get(['user_name', 'item_name', 'item_type', 'series_name', 'client', 'device_name', 'play_method', 'watched_seconds', 'started_at']);
    }

    /**
     * @return array{plays: int, hours: float, users: int, titles: int}
     */
    public function totals(): array
    {
        return [
            'plays' => $this->sessions->count(),
            'hours' => round($this->sessions->sum('watched_seconds') / 3600, 1),
            'users' => $this->sessions->pluck('user_name')->unique()->count(),
            'titles' => $this->sessions->map(fn (PlaybackSession $session) => $session->displayTitle())->unique()->count(),
        ];
    }

    /**
     * @return array<int, array{date: string, label: string, plays: int, hours: float}>
     */
    public function daily(): array
    {
        $byDay = $this->sessions->groupBy(fn (PlaybackSession $session) => $session->started_at->timezone(config('app.timezone'))->toDateString());

        return collect(range($this->days - 1, 0))
            ->map(function (int $daysAgo) use ($byDay) {
                $date = now()->subDays($daysAgo);
                $sessions = $byDay->get($date->toDateString(), collect());

                return [
                    'date' => $date->toDateString(),
                    'label' => $date->isoFormat('dd D MMM'),
                    'plays' => $sessions->count(),
                    'hours' => round($sessions->sum('watched_seconds') / 3600, 1),
                ];
            })
            ->all();
    }

    /**
     * Plays per hour of day (0-23).
     *
     * @return array<int, int>
     */
    public function hourly(): array
    {
        $counts = $this->sessions->countBy(fn (PlaybackSession $session) => (int) $session->started_at->timezone(config('app.timezone'))->format('G'));

        return collect(range(0, 23))->mapWithKeys(fn (int $hour) => [$hour => $counts->get($hour, 0)])->all();
    }

    /**
     * @return array<int, array{name: string, plays: int, hours: float}>
     */
    public function topUsers(int $limit = 8): array
    {
        return $this->rank('user_name', $limit, byWatchTime: true);
    }

    /**
     * @return array<int, array{name: string, plays: int, hours: float}>
     */
    public function topTitles(int $limit = 8): array
    {
        return $this->sessions
            ->groupBy(fn (PlaybackSession $session) => $session->displayTitle())
            ->map(fn (Collection $group, string $title) => [
                'name' => $title,
                'plays' => $group->count(),
                'hours' => round($group->sum('watched_seconds') / 3600, 1),
                'type' => $group->first()->item_type,
            ])
            ->sortByDesc('plays')
            ->take($limit)
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{name: string, plays: int, hours: float}>
     */
    public function topClients(int $limit = 6): array
    {
        return $this->rank('client', $limit);
    }

    /**
     * @return array<int, array{method: PlayMethod, plays: int, percent: int}>
     */
    public function playMethods(): array
    {
        $total = max(1, $this->sessions->count());

        return collect(PlayMethod::cases())
            ->map(function (PlayMethod $method) use ($total) {
                $plays = $this->sessions->filter(fn (PlaybackSession $session) => $session->play_method === $method)->count();

                return ['method' => $method, 'plays' => $plays, 'percent' => (int) round($plays / $total * 100)];
            })
            ->all();
    }

    /**
     * @return array{movies: int, episodes: int, other: int}
     */
    public function mediaTypes(): array
    {
        return [
            'movies' => $this->sessions->where('item_type', 'Movie')->count(),
            'episodes' => $this->sessions->where('item_type', 'Episode')->count(),
            'other' => $this->sessions->whereNotIn('item_type', ['Movie', 'Episode'])->count(),
        ];
    }

    /**
     * @return array<int, array{name: string, plays: int, hours: float}>
     */
    private function rank(string $column, int $limit, bool $byWatchTime = false): array
    {
        return $this->sessions
            ->groupBy(fn (PlaybackSession $session) => $session->{$column} ?: '—')
            ->map(fn (Collection $group, string $name) => [
                'name' => $name,
                'plays' => $group->count(),
                'hours' => round($group->sum('watched_seconds') / 3600, 1),
            ])
            ->sortByDesc($byWatchTime ? 'hours' : 'plays')
            ->take($limit)
            ->values()
            ->all();
    }
}

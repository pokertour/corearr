<?php

namespace App\Services\MediaStack;

use App\Enums\PlayMethod;
use App\Models\PlaybackSession;
use Carbon\CarbonInterface;
use Illuminate\Support\Carbon;

/**
 * Builds a playback history from the media server's live sessions (sampled every minute),
 * and can backfill it from the Playback Reporting plugin.
 */
class PlaybackRecorder
{
    private const TICKS_PER_SECOND = 10_000_000;

    /** A session not seen for longer than this is considered finished. */
    private const SESSION_GAP_SECONDS = 600;

    public function __construct(private MediaServerService $mediaServer) {}

    /**
     * @return int number of sessions currently playing
     */
    public function record(): int
    {
        if (! $this->mediaServer->isConfigured()) {
            return 0;
        }

        $sessions = $this->mediaServer->getActiveSessions();
        $now = now();

        foreach ($sessions as $session) {
            $item = $session['NowPlayingItem'] ?? null;

            if (! is_array($item) || empty($item['Id'])) {
                continue;
            }

            $this->recordSession($session, $item, $now);
        }

        return count($sessions);
    }

    /**
     * @param  array<string, mixed>  $session
     * @param  array<string, mixed>  $item
     */
    private function recordSession(array $session, array $item, CarbonInterface $now): void
    {
        $key = ($session['Id'] ?? 'unknown').'|'.$item['Id'];
        $playState = $session['PlayState'] ?? [];
        $isPaused = (bool) ($playState['IsPaused'] ?? false);
        $method = PlayMethod::fromServer($playState['PlayMethod'] ?? (isset($session['TranscodingInfo']) ? 'Transcode' : 'DirectPlay'));
        $position = (int) floor(((int) ($playState['PositionTicks'] ?? 0)) / self::TICKS_PER_SECOND);

        $open = PlaybackSession::where('session_key', $key)
            ->where('source', 'live')
            ->where('last_seen_at', '>=', $now->copy()->subSeconds(self::SESSION_GAP_SECONDS))
            ->latest('last_seen_at')
            ->first();

        if ($open) {
            $elapsed = min(self::SESSION_GAP_SECONDS, max(0, (int) $open->last_seen_at->diffInSeconds($now)));

            $open->update([
                'watched_seconds' => $open->watched_seconds + ($open->is_paused ? 0 : $elapsed),
                'position_seconds' => $position,
                'is_paused' => $isPaused,
                // Once a stream had to be transcoded, keep that information.
                'play_method' => $open->play_method === PlayMethod::Transcode ? PlayMethod::Transcode : $method,
                'last_seen_at' => $now,
            ]);

            return;
        }

        PlaybackSession::create([
            'session_key' => $key,
            'source' => 'live',
            'user_name' => (string) ($session['UserName'] ?? '?'),
            'item_id' => (string) $item['Id'],
            'item_name' => (string) ($item['Name'] ?? '?'),
            'item_type' => (string) ($item['Type'] ?? 'Movie'),
            'series_name' => $item['SeriesName'] ?? null,
            'season_number' => isset($item['ParentIndexNumber']) ? (int) $item['ParentIndexNumber'] : null,
            'episode_number' => isset($item['IndexNumber']) ? (int) $item['IndexNumber'] : null,
            'client' => $session['Client'] ?? null,
            'device_name' => $session['DeviceName'] ?? null,
            'play_method' => $method,
            'is_paused' => $isPaused,
            'runtime_seconds' => (int) floor(((int) ($item['RunTimeTicks'] ?? 0)) / self::TICKS_PER_SECOND),
            'position_seconds' => $position,
            'watched_seconds' => 0,
            'started_at' => $now,
            'last_seen_at' => $now,
        ]);
    }

    /**
     * Backfill history from the Playback Reporting plugin. Idempotent.
     *
     * @return int|null imported rows, or null when the plugin is unavailable
     */
    public function importFromPlaybackReporting(int $days = 365): ?int
    {
        $rows = $this->mediaServer->getPlaybackReportingActivity(now()->subDays($days));

        if ($rows === null) {
            return null;
        }

        $imported = 0;

        foreach ($rows as $row) {
            $startedAt = Carbon::parse((string) $row['DateCreated']);
            $duration = max(0, (int) ($row['PlayDuration'] ?? 0));
            $name = (string) ($row['ItemName'] ?? '?');
            $parsed = $this->parseEpisodeName($name);

            $session = PlaybackSession::firstOrCreate(
                ['session_key' => 'import:'.md5($row['DateCreated'].'|'.$row['UserId'].'|'.$row['ItemId'])],
                [
                    'source' => 'import',
                    'user_name' => (string) ($row['UserId'] ?? '?'),
                    'item_id' => (string) ($row['ItemId'] ?? ''),
                    'item_name' => $parsed['title'] ?? $name,
                    'item_type' => (string) ($row['ItemType'] ?? 'Movie'),
                    'series_name' => $parsed['series'] ?? null,
                    'season_number' => $parsed['season'] ?? null,
                    'episode_number' => $parsed['episode'] ?? null,
                    'client' => $row['ClientName'] ?? null,
                    'device_name' => $row['DeviceName'] ?? null,
                    'play_method' => PlayMethod::fromServer($row['PlaybackMethod'] ?? null),
                    'watched_seconds' => $duration,
                    'position_seconds' => $duration,
                    'started_at' => $startedAt,
                    'last_seen_at' => $startedAt->copy()->addSeconds($duration),
                ],
            );

            $imported += $session->wasRecentlyCreated ? 1 : 0;
        }

        return $imported;
    }

    /**
     * The plugin stores episodes as "Series - s01e02 - Episode title".
     *
     * @return array{series: string, season: int, episode: int, title: string}|array{}
     */
    private function parseEpisodeName(string $name): array
    {
        if (! preg_match('/^(.*) - s(\d+)e(\d+) - (.*)$/i', $name, $matches)) {
            return [];
        }

        return ['series' => $matches[1], 'season' => (int) $matches[2], 'episode' => (int) $matches[3], 'title' => $matches[4]];
    }
}

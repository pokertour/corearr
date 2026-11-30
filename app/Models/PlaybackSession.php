<?php

namespace App\Models;

use App\Enums\PlayMethod;
use Database\Factories\PlaybackSessionFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One viewing of an item on Emby / Jellyfin, recorded from live sessions or imported
 * from the Playback Reporting plugin.
 */
class PlaybackSession extends Model
{
    /** @use HasFactory<PlaybackSessionFactory> */
    use HasFactory;

    /** Viewings shorter than this are ignored by the statistics (trailers, zapping...). */
    public const MIN_COUNTED_SECONDS = 60;

    protected $fillable = [
        'session_key',
        'source',
        'user_name',
        'item_id',
        'item_name',
        'item_type',
        'series_name',
        'season_number',
        'episode_number',
        'client',
        'device_name',
        'play_method',
        'is_paused',
        'runtime_seconds',
        'position_seconds',
        'watched_seconds',
        'started_at',
        'last_seen_at',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'play_method' => PlayMethod::class,
            'is_paused' => 'boolean',
            'season_number' => 'integer',
            'episode_number' => 'integer',
            'runtime_seconds' => 'integer',
            'position_seconds' => 'integer',
            'watched_seconds' => 'integer',
            'started_at' => 'datetime',
            'last_seen_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<PlaybackSession>  $query
     */
    public function scopeCounted(Builder $query): void
    {
        $query->where('watched_seconds', '>=', self::MIN_COUNTED_SECONDS);
    }

    /**
     * Series for episodes, item name otherwise.
     */
    public function displayTitle(): string
    {
        return $this->series_name ?: $this->item_name;
    }

    public function episodeLabel(): ?string
    {
        if ($this->season_number === null || $this->episode_number === null) {
            return null;
        }

        return sprintf('S%02dE%02d', $this->season_number, $this->episode_number);
    }
}

<?php

namespace Database\Factories;

use App\Enums\PlayMethod;
use App\Models\PlaybackSession;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PlaybackSession>
 */
class PlaybackSessionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $startedAt = fake()->dateTimeBetween('-20 days');
        $watched = fake()->numberBetween(300, 7200);

        return [
            'session_key' => fake()->uuid(),
            'source' => 'live',
            'user_name' => fake()->firstName(),
            'item_id' => fake()->uuid(),
            'item_name' => fake()->words(3, true),
            'item_type' => 'Movie',
            'client' => fake()->randomElement(['Jellyfin Web', 'Android TV', 'Infuse']),
            'device_name' => fake()->randomElement(['Living room TV', 'iPhone', 'Chrome']),
            'play_method' => fake()->randomElement(PlayMethod::cases()),
            'is_paused' => false,
            'runtime_seconds' => 7200,
            'position_seconds' => $watched,
            'watched_seconds' => $watched,
            'started_at' => $startedAt,
            'last_seen_at' => $startedAt,
        ];
    }

    public function episode(string $series = 'Severance', int $season = 1, int $episode = 1): static
    {
        return $this->state(fn () => [
            'item_type' => 'Episode',
            'series_name' => $series,
            'season_number' => $season,
            'episode_number' => $episode,
        ]);
    }
}

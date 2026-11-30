<?php

use App\Enums\PlayMethod;
use App\Models\PlaybackSession;
use App\Services\MediaStack\MediaServerService;
use App\Services\MediaStack\PlaybackRecorder;
use App\Services\MediaStack\PlaybackStats;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('components.layouts.app')] #[Title('messages.playback_stats')] class extends Component {
    public const PERIODS = [7, 30, 90, 365];

    #[Url(except: 30)]
    public int $days = 30;

    public function updatedDays(): void
    {
        $this->days = in_array($this->days, self::PERIODS, true) ? $this->days : 30;
    }

    #[Computed]
    public function mediaServer(): MediaServerService
    {
        return app(MediaServerService::class);
    }

    #[Computed]
    public function stats(): PlaybackStats
    {
        return new PlaybackStats($this->days);
    }

    #[Computed]
    public function nowPlaying(): array
    {
        return collect($this->mediaServer->getActiveSessions())
            ->map(function (array $session) {
                $item = $session['NowPlayingItem'];
                $runtime = (int) ($item['RunTimeTicks'] ?? 0);
                $position = (int) ($session['PlayState']['PositionTicks'] ?? 0);

                return [
                    'user' => (string) ($session['UserName'] ?? '?'),
                    'title' => (string) ($item['SeriesName'] ?? $item['Name'] ?? '?'),
                    'subtitle' => isset($item['SeriesName'])
                        ? sprintf('S%02dE%02d · %s', $item['ParentIndexNumber'] ?? 0, $item['IndexNumber'] ?? 0, $item['Name'] ?? '')
                        : (string) ($item['ProductionYear'] ?? ''),
                    'client' => trim(($session['Client'] ?? '').' · '.($session['DeviceName'] ?? ''), ' ·'),
                    'progress' => $runtime > 0 ? min(100, (int) round($position / $runtime * 100)) : 0,
                    'paused' => (bool) ($session['PlayState']['IsPaused'] ?? false),
                    'method' => PlayMethod::fromServer($session['PlayState']['PlayMethod'] ?? null),
                ];
            })
            ->all();
    }

    #[Computed]
    public function recent()
    {
        return PlaybackSession::counted()->latest('started_at')->limit(15)->get();
    }

    #[Computed]
    public function hasHistory(): bool
    {
        return PlaybackSession::exists();
    }

    public function importHistory(PlaybackRecorder $recorder): void
    {
        $imported = $recorder->importFromPlaybackReporting();

        if ($imported === null) {
            $this->dispatch('notify', title: __('messages.playback_import_unavailable'), message: __('messages.playback_import_unavailable_hint'), type: 'warning');

            return;
        }

        unset($this->stats, $this->recent, $this->hasHistory);
        $this->dispatch('notify', title: trans_choice('messages.playback_imported', $imported, ['count' => $imported]), type: 'success');
    }

    public function formatHours(float $hours): string
    {
        return $hours >= 1 ? rtrim(rtrim(number_format($hours, 1, ',', ' '), '0'), ',').' h' : round($hours * 60).' min';
    }
};

?>

@php
    $totals = $this->stats->totals();
    $daily = $this->stats->daily();
    $hourly = $this->stats->hourly();
    $maxDaily = max(1, max(array_column($daily, 'plays')));
    $maxHourly = max(1, max($hourly));
    $methods = $this->stats->playMethods();
    $types = $this->stats->mediaTypes();
@endphp

<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h2 class="page-title">{{ __('messages.playback_stats') }}</h2>
            <p class="text-sm text-zinc-500 mt-1">{{ __('messages.playback_stats_subtitle', ['server' => ucfirst($this->mediaServer->getServerType() ?: 'Emby / Jellyfin')]) }}</p>
        </div>
        @if ($this->mediaServer->isConfigured())
            <div class="flex flex-wrap items-center gap-2">
                <div class="flex p-1 rounded-xl bg-zinc-500/10">
                    @foreach ([7, 30, 90, 365] as $period)
                        <button type="button" wire:click="$set('days', {{ $period }})" @class(['px-3 py-1.5 text-xs font-semibold rounded-lg transition cursor-pointer', 'bg-[var(--surface-strong)] shadow text-core-text' => $days === $period, 'text-zinc-500' => $days !== $period])>
                            {{ __('messages.period_days', ['days' => $period]) }}
                        </button>
                    @endforeach
                </div>
                <button type="button" wire:click="importHistory" wire:loading.attr="disabled" wire:target="importHistory" class="btn btn-ghost text-xs py-2" title="{{ __('messages.playback_import_hint') }}">
                    <svg wire:loading.class="animate-spin" wire:target="importHistory" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/></svg>
                    {{ __('messages.playback_import') }}
                </button>
            </div>
        @endif
    </div>

    @if (! $this->mediaServer->isConfigured())
        <div class="card p-10 text-center">
            <p class="font-semibold">{{ __('messages.media_server_not_configured') }}</p>
            <a href="{{ route('settings') }}" wire:navigate class="btn btn-primary mt-5">{{ __('messages.go_to_settings') }}</a>
        </div>
    @else
        {{-- Now playing --}}
        <section class="card p-5" wire:poll.15s.visible>
            <div class="flex items-center gap-2 mb-4">
                <span @class(['w-2 h-2 rounded-full', 'bg-rose-500 animate-pulse' => $this->nowPlaying !== [], 'bg-zinc-400' => $this->nowPlaying === []])></span>
                <h3 class="font-bold">{{ __('messages.now_playing') }}</h3>
                <span class="text-xs text-zinc-500">· {{ trans_choice('messages.streams_count', count($this->nowPlaying), ['count' => count($this->nowPlaying)]) }}</span>
            </div>
            @if ($this->nowPlaying === [])
                <p class="text-sm text-zinc-500">{{ __('messages.nothing_playing') }}</p>
            @else
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-3">
                    @foreach ($this->nowPlaying as $stream)
                        <div class="p-3.5 rounded-xl border border-[var(--surface-border)] bg-zinc-500/[0.03]">
                            <div class="flex items-start gap-3">
                                <div class="w-9 h-9 rounded-full bg-linear-to-br from-core-primary to-core-secondary text-white dark:text-zinc-950 text-xs font-bold flex items-center justify-center shrink-0">{{ mb_strtoupper(mb_substr($stream['user'], 0, 2)) }}</div>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold truncate">{{ $stream['title'] }}</p>
                                    <p class="text-xs text-zinc-500 truncate">{{ $stream['subtitle'] }}</p>
                                    <p class="text-[11px] text-zinc-400 truncate mt-0.5">{{ $stream['user'] }} · {{ $stream['client'] }}</p>
                                </div>
                                <div class="flex flex-col items-end gap-1 shrink-0">
                                    <span class="inline-flex items-center gap-1.5 text-[10px] font-semibold text-zinc-500">
                                        <span class="w-2 h-2 rounded-sm" style="background: {{ $stream['method']->color() }}"></span>{{ $stream['method']->label() }}
                                    </span>
                                    @if ($stream['paused'])
                                        <span class="text-[10px] font-bold uppercase text-zinc-400">{{ __('messages.paused') }}</span>
                                    @endif
                                </div>
                            </div>
                            <div class="mt-3 h-1.5 rounded-full bg-zinc-500/15 overflow-hidden" role="progressbar" aria-valuenow="{{ $stream['progress'] }}" aria-valuemin="0" aria-valuemax="100">
                                <div class="h-full rounded-full" style="width: {{ $stream['progress'] }}%; background: var(--series-1)"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        @if (! $this->hasHistory)
            <div class="card p-8 text-center">
                <p class="font-semibold">{{ __('messages.playback_no_history') }}</p>
                <p class="text-sm text-zinc-500 mt-1 max-w-lg mx-auto">{{ __('messages.playback_no_history_hint') }}</p>
            </div>
        @else
            {{-- KPIs --}}
            <div class="grid grid-cols-2 xl:grid-cols-4 gap-3 sm:gap-4">
                @foreach ([
                    ['label' => __('messages.kpi_plays'), 'value' => number_format($totals['plays'], 0, ',', ' ')],
                    ['label' => __('messages.kpi_watch_time'), 'value' => $this->formatHours($totals['hours'])],
                    ['label' => __('messages.kpi_viewers'), 'value' => $totals['users']],
                    ['label' => __('messages.kpi_titles'), 'value' => $totals['titles']],
                ] as $kpi)
                    <div class="card p-4 sm:p-5">
                        <p class="text-xs font-medium text-zinc-500">{{ $kpi['label'] }}</p>
                        <p class="mt-1 text-2xl sm:text-3xl font-black tracking-tight tabular-nums">{{ $kpi['value'] }}</p>
                        <p class="text-[11px] text-zinc-400">{{ __('messages.last_days', ['days' => $days]) }}</p>
                    </div>
                @endforeach
            </div>

            {{-- Daily plays (single series: one hue, no legend) --}}
            <section class="card p-5" x-data="{ hover: null, days: @js($daily) }">
                <div class="flex items-baseline justify-between gap-3 mb-4">
                    <h3 class="font-bold">{{ __('messages.chart_daily_plays') }}</h3>
                    <p class="text-xs text-zinc-500 tabular-nums h-4" x-text="hover !== null ? `${days[hover].label} · ${days[hover].plays} {{ __('messages.plays_unit') }} · ${days[hover].hours} h` : ''"></p>
                </div>
                <div class="relative h-44">
                    <div class="absolute inset-x-0 top-0 border-t border-dashed border-[var(--surface-border)]"></div>
                    <span class="absolute -top-2 right-0 text-[10px] text-zinc-400 bg-[var(--surface-strong)] px-1 tabular-nums">{{ $maxDaily }}</span>
                    <div class="absolute inset-0 flex items-end gap-[2px] border-b border-[var(--surface-border)]" @mouseleave="hover = null">
                        @foreach ($daily as $index => $day)
                            <div class="flex-1 h-full flex items-end cursor-default" @mouseenter="hover = {{ $index }}" title="{{ $day['label'] }} · {{ $day['plays'] }}">
                                <div class="w-full rounded-t-[4px] transition-opacity" :class="hover !== null && hover !== {{ $index }} ? 'opacity-40' : ''"
                                     style="height: {{ $day['plays'] > 0 ? max(3, round($day['plays'] / $maxDaily * 100)) : 0 }}%; background: var(--series-1)"></div>
                            </div>
                        @endforeach
                    </div>
                </div>
                <div class="flex justify-between mt-2 text-[10px] text-zinc-400">
                    <span>{{ $daily[0]['label'] }}</span>
                    <span>{{ end($daily)['label'] }}</span>
                </div>
            </section>

            <div class="grid grid-cols-1 xl:grid-cols-3 gap-6">
                {{-- Hour of day --}}
                <section class="card p-5 xl:col-span-2" x-data="{ hover: null }">
                    <div class="flex items-baseline justify-between gap-3 mb-4">
                        <h3 class="font-bold">{{ __('messages.chart_hourly') }}</h3>
                        <p class="text-xs text-zinc-500 tabular-nums h-4" x-text="hover !== null ? `${String(hover).padStart(2, '0')}h · ${@js($hourly)[hover]} {{ __('messages.plays_unit') }}` : ''"></p>
                    </div>
                    <div class="h-32 flex items-end gap-[2px] border-b border-[var(--surface-border)]" @mouseleave="hover = null">
                        @foreach ($hourly as $hour => $count)
                            <div class="flex-1 h-full flex items-end" @mouseenter="hover = {{ $hour }}" title="{{ sprintf('%02dh', $hour) }} · {{ $count }}">
                                <div class="w-full rounded-t-[4px]" :class="hover !== null && hover !== {{ $hour }} ? 'opacity-40' : ''"
                                     style="height: {{ $count > 0 ? max(3, round($count / $maxHourly * 100)) : 0 }}%; background: var(--series-1)"></div>
                            </div>
                        @endforeach
                    </div>
                    <div class="flex justify-between mt-2 text-[10px] text-zinc-400 tabular-nums">
                        @foreach ([0, 6, 12, 18, 23] as $tick)
                            <span>{{ sprintf('%02dh', $tick) }}</span>
                        @endforeach
                    </div>
                </section>

                {{-- Play methods: part-to-whole, direct labels + legend --}}
                <section class="card p-5">
                    <h3 class="font-bold mb-4">{{ __('messages.chart_play_methods') }}</h3>
                    <div class="flex h-3 rounded-full overflow-hidden gap-[2px]" role="img" aria-label="{{ collect($methods)->map(fn ($m) => $m['method']->label().' '.$m['percent'].'%')->implode(', ') }}">
                        @foreach ($methods as $method)
                            @if ($method['plays'] > 0)
                                <div style="width: {{ $method['percent'] }}%; background: {{ $method['method']->color() }}" title="{{ $method['method']->label() }} · {{ $method['percent'] }}%"></div>
                            @endif
                        @endforeach
                    </div>
                    <ul class="mt-4 space-y-2.5">
                        @foreach ($methods as $method)
                            <li class="flex items-center gap-2 text-sm">
                                <span class="w-2.5 h-2.5 rounded-sm shrink-0" style="background: {{ $method['method']->color() }}"></span>
                                <span class="flex-1">{{ $method['method']->label() }}</span>
                                <span class="tabular-nums text-zinc-500">{{ $method['plays'] }}</span>
                                <span class="tabular-nums font-semibold w-10 text-right">{{ $method['percent'] }}%</span>
                            </li>
                        @endforeach
                    </ul>
                    <div class="mt-5 pt-4 border-t border-[var(--surface-border)] grid grid-cols-2 gap-3 text-center">
                        <div>
                            <p class="text-xl font-black tabular-nums">{{ $types['movies'] }}</p>
                            <p class="text-[11px] text-zinc-500">{{ __('messages.movies_watched') }}</p>
                        </div>
                        <div>
                            <p class="text-xl font-black tabular-nums">{{ $types['episodes'] }}</p>
                            <p class="text-[11px] text-zinc-500">{{ __('messages.episodes_watched') }}</p>
                        </div>
                    </div>
                </section>
            </div>

            {{-- Rankings --}}
            <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
                @foreach ([
                    ['title' => __('messages.top_viewers'), 'rows' => $this->stats->topUsers(), 'metric' => 'hours'],
                    ['title' => __('messages.top_titles'), 'rows' => $this->stats->topTitles(), 'metric' => 'plays'],
                    ['title' => __('messages.top_clients'), 'rows' => $this->stats->topClients(), 'metric' => 'plays'],
                ] as $ranking)
                    @php $max = max(1, max(array_column($ranking['rows'], $ranking['metric']) ?: [1])); @endphp
                    <section class="card p-5">
                        <h3 class="font-bold mb-4">{{ $ranking['title'] }}</h3>
                        <ol class="space-y-3">
                            @forelse ($ranking['rows'] as $row)
                                <li>
                                    <div class="flex items-baseline justify-between gap-3 text-sm">
                                        <span class="truncate font-medium">{{ $row['name'] }}</span>
                                        <span class="tabular-nums text-zinc-500 shrink-0">{{ $ranking['metric'] === 'hours' ? $this->formatHours($row['hours']) : $row['plays'].' '.__('messages.plays_unit') }}</span>
                                    </div>
                                    <div class="mt-1.5 h-1.5 rounded-full bg-zinc-500/10">
                                        <div class="h-full rounded-full" style="width: {{ max(2, round($row[$ranking['metric']] / $max * 100)) }}%; background: var(--series-1)"></div>
                                    </div>
                                </li>
                            @empty
                                <li class="text-sm text-zinc-500">—</li>
                            @endforelse
                        </ol>
                    </section>
                @endforeach
            </div>

            {{-- Recent history (also the table view of the data) --}}
            <section class="card overflow-hidden">
                <h3 class="font-bold px-5 pt-5 pb-3">{{ __('messages.recent_plays') }}</h3>
                <div class="overflow-x-auto">
                    <table class="w-full text-sm">
                        <thead>
                            <tr class="text-left text-[11px] uppercase tracking-wider text-zinc-400 border-b border-[var(--surface-border)]">
                                <th class="px-5 py-2 font-semibold">{{ __('messages.media_column') }}</th>
                                <th class="px-3 py-2 font-semibold">{{ __('messages.viewer') }}</th>
                                <th class="px-3 py-2 font-semibold hidden md:table-cell">{{ __('messages.client') }}</th>
                                <th class="px-3 py-2 font-semibold hidden sm:table-cell">{{ __('messages.chart_play_methods') }}</th>
                                <th class="px-3 py-2 font-semibold text-right">{{ __('messages.duration') }}</th>
                                <th class="px-5 py-2 font-semibold text-right hidden sm:table-cell">{{ __('messages.date') }}</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-[var(--surface-border)]">
                            @foreach ($this->recent as $play)
                                <tr wire:key="play-{{ $play->id }}">
                                    <td class="px-5 py-2.5 max-w-xs">
                                        <p class="font-medium truncate">{{ $play->displayTitle() }}</p>
                                        @if ($play->episodeLabel())
                                            <p class="text-xs text-zinc-500 truncate">{{ $play->episodeLabel() }} · {{ $play->item_name }}</p>
                                        @endif
                                    </td>
                                    <td class="px-3 py-2.5 whitespace-nowrap">{{ $play->user_name }}</td>
                                    <td class="px-3 py-2.5 text-zinc-500 hidden md:table-cell truncate max-w-[12rem]">{{ $play->client }}</td>
                                    <td class="px-3 py-2.5 hidden sm:table-cell whitespace-nowrap">
                                        <span class="inline-flex items-center gap-1.5 text-xs"><span class="w-2 h-2 rounded-sm" style="background: {{ $play->play_method->color() }}"></span>{{ $play->play_method->label() }}</span>
                                    </td>
                                    <td class="px-3 py-2.5 text-right tabular-nums whitespace-nowrap">{{ $this->formatHours($play->watched_seconds / 3600) }}</td>
                                    <td class="px-5 py-2.5 text-right text-zinc-500 whitespace-nowrap hidden sm:table-cell">{{ $play->started_at->diffForHumans() }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    @endif
</div>

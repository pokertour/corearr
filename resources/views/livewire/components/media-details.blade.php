<?php

use App\Services\MediaStack\MediaStackService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\On;
use Livewire\Component;

new class extends Component
{
    public ?array $media = null;

    public string $service = '';

    public bool $isOpen = false;

    public array $qualityProfiles = [];

    public string $activeTab = 'info';

    public bool $loadingDetails = false;

    public bool $interactiveSearchLoading = false;

    public ?int $selectedProfileId = null;

    public bool $confirmingDelete = false;

    public bool $deleteFiles = false;

    #[On('openMediaDetails')]
    public function open(array $media, string $service): void
    {
        abort_unless(in_array($service, ['radarr', 'sonarr'], true), 404);

        unset($this->history, $this->files, $this->episodes);

        $this->media = $media;
        $this->service = $service;
        $this->isOpen = true;
        $this->activeTab = 'info';
        $this->confirmingDelete = false;
        $this->deleteFiles = false;

        $this->loadDetails();
    }

    public function loadDetails(): void
    {
        if (! $this->media) {
            return;
        }

        $this->loadingDetails = true;
        $stack = new MediaStackService;

        $fullMedia = $stack->getMedia($this->service, (int) $this->media['id']);
        if ($fullMedia) {
            $this->media = $fullMedia;
        }

        $this->qualityProfiles = $stack->getQualityProfiles($this->service);
        $this->selectedProfileId = isset($this->media['qualityProfileId']) ? (int) $this->media['qualityProfileId'] : null;
        $this->loadingDetails = false;
    }

    #[On('interactiveSearchLoaded')]
    public function stopInteractiveSearchLoading(): void
    {
        $this->interactiveSearchLoading = false;
    }

    public function close(): void
    {
        $this->isOpen = false;
        $this->confirmingDelete = false;
    }

    public function setTab(string $tab): void
    {
        $allowed = $this->service === 'sonarr' ? ['info', 'seasons', 'files', 'history', 'manage'] : ['info', 'files', 'history', 'manage'];
        $this->activeTab = in_array($tab, $allowed, true) ? $tab : 'info';
    }

    #[Computed]
    public function history(): array
    {
        if ($this->activeTab !== 'history' || ! $this->media) {
            return [];
        }

        $history = (new MediaStackService)->getHistory($this->service, (int) $this->media['id']);

        return collect($history['records'] ?? $history)->filter(fn ($event) => is_array($event))->sortByDesc('date')->take(50)->values()->all();
    }

    #[Computed]
    public function files(): array
    {
        if (! $this->media) {
            return [];
        }

        return (new MediaStackService)->getFiles($this->service, (int) $this->media['id']);
    }

    #[Computed]
    public function episodes(): array
    {
        if ($this->activeTab !== 'seasons' || ! $this->media || $this->service !== 'sonarr') {
            return [];
        }

        return (new MediaStackService)->getEpisodes($this->service, (int) $this->media['id']);
    }

    public function triggerSearch(): void
    {
        if (! $this->media) {
            return;
        }

        // Radarr expects a list of movie ids, Sonarr a single series id.
        $success = $this->service === 'radarr'
            ? (new MediaStackService)->triggerBgCommand('radarr', 'MoviesSearch', ['movieIds' => [$this->media['id']]])
            : (new MediaStackService)->triggerBgCommand('sonarr', 'SeriesSearch', ['seriesId' => $this->media['id']]);

        $this->notify($success, __('messages.media_details_search_sent', ['title' => $this->media['title']]));
    }

    public function refreshMedia(): void
    {
        if (! $this->media) {
            return;
        }

        $success = $this->service === 'radarr'
            ? (new MediaStackService)->triggerBgCommand('radarr', 'RefreshMovie', ['movieIds' => [$this->media['id']]])
            : (new MediaStackService)->triggerBgCommand('sonarr', 'RefreshSeries', ['seriesId' => $this->media['id']]);

        $this->notify($success, __('messages.media_refresh_sent', ['title' => $this->media['title']]));
    }

    public function searchSeason(int $seasonNumber): void
    {
        if (! $this->media || $this->service !== 'sonarr') {
            return;
        }

        $success = (new MediaStackService)->triggerBgCommand('sonarr', 'SeasonSearch', [
            'seriesId' => $this->media['id'],
            'seasonNumber' => $seasonNumber,
        ]);

        $this->notify($success, __('messages.season_search_sent', ['number' => $seasonNumber]));
    }

    public function openInteractiveSearchGlobal(): void
    {
        $this->openInteractiveSearch();
    }

    public function openInteractiveSearchSeason(int $seasonNumber): void
    {
        $this->openInteractiveSearch(seasonNumber: $seasonNumber);
    }

    public function openInteractiveSearchEpisode(int $episodeId): void
    {
        $this->openInteractiveSearch(episodeId: $episodeId);
    }

    private function openInteractiveSearch(?int $seasonNumber = null, ?int $episodeId = null): void
    {
        if (! $this->media) {
            return;
        }

        $this->interactiveSearchLoading = true;
        $this->dispatch('openInteractiveSearch',
            mediaId: $this->media['id'],
            mediaTitle: $this->media['title'],
            service: $this->service,
            seasonNumber: $seasonNumber,
            episodeId: $episodeId,
        );
    }

    public function toggleMonitored(): void
    {
        if (! $this->media) {
            return;
        }

        $this->media['monitored'] = ! ($this->media['monitored'] ?? false);
        $saved = (new MediaStackService)->updateMedia($this->service, $this->media) !== [];

        if (! $saved) {
            $this->media['monitored'] = ! $this->media['monitored'];
        }

        $this->dispatch('media-updated');
        $this->notify($saved, $this->media['monitored'] ? __('messages.media_details_monitored_on') : __('messages.media_details_monitored_off'));
    }

    public function saveChanges(): void
    {
        if (! $this->media) {
            return;
        }

        $this->validate([
            'selectedProfileId' => ['required', 'integer', 'in:'.collect($this->qualityProfiles)->pluck('id')->implode(',')],
        ]);

        $previous = $this->media['qualityProfileId'] ?? null;
        $this->media['qualityProfileId'] = $this->selectedProfileId;
        $saved = (new MediaStackService)->updateMedia($this->service, $this->media) !== [];

        if (! $saved) {
            $this->media['qualityProfileId'] = $previous;
        }

        $this->dispatch('media-updated');
        $this->notify($saved, __('messages.media_details_saved'));
    }

    public function deleteMedia(): void
    {
        if (! $this->media) {
            return;
        }

        $deleted = (new MediaStackService)->deleteMedia($this->service, (int) $this->media['id'], $this->deleteFiles);

        if ($deleted) {
            $this->isOpen = false;
            $this->confirmingDelete = false;
            $this->dispatch('media-deleted');
        }

        $this->notify($deleted, __('messages.media_details_removed'));
    }

    private function notify(bool $success, string $message): void
    {
        $this->dispatch('notify', title: $success ? $message : __('messages.error_performing_action'), type: $success ? 'success' : 'error');
    }

    public function getPoster(string $type = 'poster'): string
    {
        if (! $this->media) {
            return '';
        }

        $path = collect($this->media['images'] ?? [])->firstWhere('coverType', $type)['url'] ?? "/MediaCover/{$this->media['id']}/$type.jpg";

        return (new MediaStackService)->getPosterUrl($this->service, $path);
    }

    public function getFallbackPoster(string $type = 'poster'): string
    {
        return $this->media ? (collect($this->media['images'] ?? [])->firstWhere('coverType', $type)['remoteUrl'] ?? '') : '';
    }

    public function getQualitySummary(): string
    {
        $info = $this->getMediaInfo();
        $resolution = (string) ($info['resolution'] ?? '');
        $codec = (string) ($info['videoCodec'] ?? '');

        if (str_contains($resolution, 'x')) {
            $height = (int) (explode('x', $resolution)[1] ?? 0);
            $resolution = match (true) {
                $height >= 2000 => '4K',
                $height >= 1000 => '1080p',
                $height >= 700 => '720p',
                $height > 0 => $height.'p',
                default => $resolution,
            };
        }

        return trim($resolution.($codec ? ' · '.strtoupper($codec) : ''), ' ·');
    }

    public function getMediaInfo(): array
    {
        return $this->files[0]['mediaInfo'] ?? [];
    }

    public function getQualityProfileName(): string
    {
        $id = $this->media['qualityProfileId'] ?? null;

        return collect($this->qualityProfiles)->firstWhere('id', $id)['name'] ?? __('messages.media_details_auto');
    }

    public function formatBytes(int|float $bytes): string
    {
        if ($bytes <= 0) {
            return '—';
        }

        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        $power = min((int) floor(log($bytes, 1024)), count($units) - 1);

        return round($bytes / (1024 ** $power), $power >= 3 ? 2 : 0).' '.$units[$power];
    }

    public function formatRuntime(?int $minutes): ?string
    {
        if (! $minutes) {
            return null;
        }

        return $minutes >= 60 ? intdiv($minutes, 60).' h '.str_pad((string) ($minutes % 60), 2, '0', STR_PAD_LEFT) : $minutes.' min';
    }

    /**
     * @return array{label: string, tone: string, done: int, total: int, percent: int}
     */
    public function availability(): array
    {
        if ($this->service === 'radarr') {
            $hasFile = (bool) ($this->media['hasFile'] ?? false);

            return [
                'label' => $hasFile ? __('messages.available') : __('messages.missing'),
                'tone' => $hasFile ? 'emerald' : 'amber',
                'done' => (int) $hasFile,
                'total' => 1,
                'percent' => $hasFile ? 100 : 0,
            ];
        }

        $stats = $this->media['statistics'] ?? [];
        $done = (int) ($stats['episodeFileCount'] ?? 0);
        $total = (int) ($stats['episodeCount'] ?? $stats['totalEpisodeCount'] ?? 0);
        $percent = $total > 0 ? (int) round($done / $total * 100) : 0;

        return [
            'label' => $percent >= 100 ? __('messages.media_details_complete') : ($done > 0 ? __('messages.media_details_partial') : __('messages.media_details_missing')),
            'tone' => $percent >= 100 ? 'emerald' : ($done > 0 ? 'sky' : 'amber'),
            'done' => $done,
            'total' => $total,
            'percent' => $percent,
        ];
    }

    /**
     * @return array<int, array{label: string, url: string}>
     */
    public function externalLinks(): array
    {
        $links = [];

        if (! empty($this->media['imdbId'])) {
            $links[] = ['label' => 'IMDb', 'url' => 'https://www.imdb.com/title/'.rawurlencode($this->media['imdbId']).'/'];
        }

        if (! empty($this->media['tmdbId'])) {
            $links[] = ['label' => 'TMDB', 'url' => 'https://www.themoviedb.org/'.($this->service === 'radarr' ? 'movie' : 'tv').'/'.(int) $this->media['tmdbId']];
        }

        if (! empty($this->media['tvdbId'])) {
            $links[] = ['label' => 'TVDB', 'url' => 'https://thetvdb.com/?tab=series&id='.(int) $this->media['tvdbId']];
        }

        if (! empty($this->media['youTubeTrailerId'])) {
            $links[] = ['label' => __('messages.trailer'), 'url' => 'https://www.youtube.com/watch?v='.rawurlencode($this->media['youTubeTrailerId'])];
        }

        return $links;
    }

    /**
     * @return array{label: string, tone: string, icon: string}
     */
    public function historyEvent(string $type): array
    {
        return match ($type) {
            'grabbed' => ['label' => __('messages.history_grabbed'), 'tone' => 'sky', 'icon' => 'M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4'],
            'downloadFolderImported', 'seriesFolderImported', 'movieFolderImported' => ['label' => __('messages.history_imported'), 'tone' => 'emerald', 'icon' => 'M5 13l4 4L19 7'],
            'downloadFailed' => ['label' => __('messages.history_failed'), 'tone' => 'rose', 'icon' => 'M6 18L18 6M6 6l12 12'],
            'episodeFileDeleted', 'movieFileDeleted' => ['label' => __('messages.history_deleted'), 'tone' => 'zinc', 'icon' => 'M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16'],
            'episodeFileRenamed', 'movieFileRenamed' => ['label' => __('messages.history_renamed'), 'tone' => 'zinc', 'icon' => 'M15.232 5.232l3.536 3.536M9 11l6-6 3 3-6 6H9v-3z'],
            'downloadIgnored' => ['label' => __('messages.history_ignored'), 'tone' => 'zinc', 'icon' => 'M18.364 5.636l-12.728 12.728'],
            default => ['label' => str($type)->headline()->toString(), 'tone' => 'zinc', 'icon' => 'M13 16h-1v-4h-1m1-4h.01'],
        };
    }

    public function formatDate(?string $date, string $format = 'D MMM YYYY'): string
    {
        return $date ? Carbon::parse($date)->locale(app()->getLocale())->isoFormat($format) : __('messages.media_details_unknown_date');
    }
};

?>

@php
    $toneClasses = [
        'emerald' => 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400',
        'sky' => 'bg-sky-500/15 text-sky-600 dark:text-sky-400',
        'amber' => 'bg-amber-500/15 text-amber-600 dark:text-amber-400',
        'rose' => 'bg-rose-500/15 text-rose-600 dark:text-rose-400',
        'zinc' => 'bg-zinc-500/15 text-zinc-500',
    ];
    $spinner = '<svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>';
@endphp

<div x-data="{ open: @entangle('isOpen'), isDesktop: window.matchMedia('(min-width: 768px)').matches }"
     x-init="window.matchMedia('(min-width: 768px)').addEventListener('change', e => isDesktop = e.matches); $watch('open', value => document.documentElement.classList.toggle('overflow-hidden', value))"
     @keydown.escape.window="if (open && ! document.querySelector('[data-interactive-search-open]')) open = false"
     class="relative z-[60]">

    {{-- Backdrop --}}
    <div x-show="open" x-cloak @click="open = false"
         x-transition:enter="transition-opacity ease-out duration-300" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-in duration-200" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="fixed inset-0 bg-zinc-950/60 backdrop-blur-sm"></div>

    {{-- Panel: bottom sheet on mobile, right drawer on desktop --}}
    <section x-show="open" x-cloak role="dialog" aria-modal="true" aria-label="{{ $media['title'] ?? '' }}"
             x-transition:enter="transform transition ease-out duration-300"
             x-transition:enter-start="translate-y-full md:translate-y-0 md:translate-x-full"
             x-transition:enter-end="translate-y-0 md:translate-x-0"
             x-transition:leave="transform transition ease-in duration-200"
             x-transition:leave-start="translate-y-0 md:translate-x-0"
             x-transition:leave-end="translate-y-full md:translate-y-0 md:translate-x-full"
             class="fixed inset-x-0 bottom-0 top-[max(env(safe-area-inset-top),2.5rem)] md:inset-y-0 md:left-auto md:top-0 md:right-0 md:w-[min(46rem,100vw)] md:p-3 flex">
        <div class="relative flex-1 flex flex-col overflow-hidden bg-[var(--surface-strong)] border border-[var(--surface-border)] rounded-t-[1.75rem] md:rounded-3xl shadow-2xl">
            @if ($media)
                <div class="flex-1 overflow-y-auto overscroll-contain" id="media-details-scroll">
                    {{-- Hero --}}
                    <div class="relative h-56 sm:h-72 shrink-0 overflow-hidden">
                        <img src="{{ $this->getPoster('fanart') }}" alt="" onerror="this.onerror=null; this.src='{{ $this->getFallbackPoster('fanart') }}';"
                             class="absolute inset-0 w-full h-full object-cover scale-105">
                        <div class="absolute inset-0 bg-linear-to-b from-black/50 via-black/10 to-[var(--surface-strong)]"></div>

                        <div class="md:hidden absolute top-2 left-1/2 -translate-x-1/2 w-10 h-1 rounded-full bg-white/60"></div>

                        <div class="absolute top-4 inset-x-4 flex items-center justify-between gap-2">
                            <button type="button" @click="open = false" class="w-10 h-10 rounded-full bg-black/40 hover:bg-black/60 backdrop-blur-md text-white flex items-center justify-center cursor-pointer transition" aria-label="{{ __('messages.close') }}">
                                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                            </button>
                            <div class="flex items-center gap-2">
                                <button type="button" wire:click="refreshMedia" wire:loading.attr="disabled" wire:target="refreshMedia"
                                        class="h-10 px-3 rounded-full bg-black/40 hover:bg-black/60 backdrop-blur-md text-white flex items-center gap-2 text-xs font-semibold cursor-pointer transition" title="{{ __('messages.media_refresh_scan') }}">
                                    <svg wire:loading.class="animate-spin" wire:target="refreshMedia" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                                    <span class="hidden sm:inline">{{ __('messages.media_refresh_short') }}</span>
                                </button>
                                <button type="button" wire:click="toggleMonitored" wire:loading.attr="disabled" wire:target="toggleMonitored"
                                        @class(['h-10 px-3 rounded-full backdrop-blur-md flex items-center gap-2 text-xs font-semibold cursor-pointer transition', 'bg-emerald-500/90 text-white hover:bg-emerald-500' => $media['monitored'] ?? false, 'bg-black/40 text-white hover:bg-black/60' => ! ($media['monitored'] ?? false)])
                                        title="{{ __('messages.media_details_monitoring') }}">
                                    <svg class="w-4 h-4" viewBox="0 0 24 24" fill="{{ ($media['monitored'] ?? false) ? 'currentColor' : 'none' }}" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21l-7-5-7 5V5a2 2 0 012-2h10a2 2 0 012 2z"/></svg>
                                    <span class="hidden sm:inline">{{ ($media['monitored'] ?? false) ? __('messages.monitored') : __('messages.unmonitored') }}</span>
                                </button>
                            </div>
                        </div>
                    </div>

                    {{-- Identity --}}
                    @php $availability = $this->availability(); @endphp
                    <div class="relative px-5 sm:px-8 -mt-24 sm:-mt-28 flex gap-4 sm:gap-6 items-end">
                        <div class="w-28 sm:w-36 aspect-[2/3] rounded-2xl overflow-hidden shadow-2xl ring-1 ring-white/10 shrink-0 bg-zinc-800">
                            <img src="{{ $this->getPoster('poster') }}" alt="" onerror="this.onerror=null; this.src='{{ $this->getFallbackPoster('poster') }}';" class="w-full h-full object-cover">
                        </div>
                        <div class="min-w-0 pb-1">
                            <h2 class="text-xl sm:text-3xl font-black tracking-tight leading-tight line-clamp-3">{{ $media['title'] }}</h2>
                            <p class="mt-1.5 text-sm text-zinc-500 flex flex-wrap items-center gap-x-2 gap-y-0.5">
                                @foreach (array_filter([
                                    $media['year'] ?? null,
                                    $this->formatRuntime($media['runtime'] ?? null),
                                    $media['certification'] ?? null,
                                    $media['network'] ?? $media['studio'] ?? null,
                                ]) as $index => $meta)
                                    @if ($index > 0)<span class="text-zinc-400/60">•</span>@endif
                                    <span>{{ $meta }}</span>
                                @endforeach
                            </p>
                            <div class="mt-2.5 flex flex-wrap items-center gap-1.5">
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold {{ $toneClasses[$availability['tone']] }}">{{ $availability['label'] }}</span>
                                @if ($summary = $this->getQualitySummary())
                                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-zinc-500/10 text-zinc-600 dark:text-zinc-300">{{ $summary }}</span>
                                @endif
                                @foreach ($media['ratings'] ?? [] as $source => $rating)
                                    @if (is_array($rating) && ($rating['value'] ?? 0) > 0)
                                        @php
                                            $sourceKey = strtolower((string) $source);
                                            $ratingLabel = match ($sourceKey) { 'imdb' => 'IMDb', 'tmdb' => 'TMDB', 'rottentomatoes' => 'RT', 'metacritic' => 'MC', default => '★' };
                                            $ratingValue = $sourceKey === 'rottentomatoes' || $sourceKey === 'metacritic' ? ((int) $rating['value']).'%' : number_format((float) $rating['value'], 1);
                                        @endphp
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-zinc-500/10 text-zinc-600 dark:text-zinc-300">
                                            <span class="text-zinc-400">{{ $ratingLabel }}</span> {{ $ratingValue }}
                                        </span>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    </div>

                    {{-- Primary actions --}}
                    <div class="px-5 sm:px-8 mt-6 grid grid-cols-2 gap-2">
                        <button type="button" wire:click="triggerSearch" wire:loading.attr="disabled" wire:target="triggerSearch" class="btn btn-primary py-3">
                            <span wire:loading wire:target="triggerSearch">{!! $spinner !!}</span>
                            <svg wire:loading.remove wire:target="triggerSearch" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                            {{ __('messages.media_search_now') }}
                        </button>
                        <button type="button" wire:click="openInteractiveSearchGlobal" @disabled($interactiveSearchLoading) class="btn btn-ghost py-3">
                            @if ($interactiveSearchLoading)
                                {!! $spinner !!}
                            @else
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                            @endif
                            <span class="sm:hidden">{{ __('messages.manual_search_mobile') }}</span>
                            <span class="hidden sm:inline">{{ __('messages.interactive_search_short') }}</span>
                        </button>
                    </div>

                    {{-- Tabs (sticky) --}}
                    @php
                        $tabs = array_filter([
                            'info' => __('messages.media_details_tab_info'),
                            'seasons' => $service === 'sonarr' ? __('messages.media_details_tab_seasons') : null,
                            'files' => __('messages.media_details_tab_files'),
                            'history' => __('messages.media_details_tab_history'),
                            'manage' => __('messages.media_details_tab_manage'),
                        ]);
                    @endphp
                    <div class="sticky top-0 z-10 mt-6 px-5 sm:px-8 py-3 bg-[var(--surface-strong)]/90 backdrop-blur-xl border-b border-[var(--surface-border)]">
                        <div class="flex gap-1 p-1 rounded-xl bg-zinc-500/10 overflow-x-auto">
                            @foreach ($tabs as $tabKey => $tabLabel)
                                <button type="button" wire:click="setTab('{{ $tabKey }}')"
                                        @class(['flex-1 whitespace-nowrap px-3 py-2 rounded-lg text-xs sm:text-sm font-semibold transition cursor-pointer', 'bg-[var(--surface-strong)] shadow text-core-text' => $activeTab === $tabKey, 'text-zinc-500 hover:text-core-text' => $activeTab !== $tabKey])>
                                    {{ $tabLabel }}
                                </button>
                            @endforeach
                        </div>
                    </div>

                    {{-- Tab content --}}
                    <div class="relative px-5 sm:px-8 py-6 pb-[calc(env(safe-area-inset-bottom)+2rem)] min-h-64">
                        <div wire:loading.flex wire:target="setTab,loadDetails" class="absolute inset-0 z-10 items-start justify-center pt-16 bg-[var(--surface-strong)]/70">
                            <span class="text-core-primary">{!! $spinner !!}</span>
                        </div>

                        @if ($activeTab === 'info')
                            <div wire:key="tab-info-{{ $media['id'] }}" class="space-y-6">
                                {{-- Key facts --}}
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2">
                                    <div class="p-3 rounded-2xl bg-zinc-500/[0.06]">
                                        <p class="text-[11px] text-zinc-500">{{ __('messages.media_details_status') }}</p>
                                        <p class="mt-0.5 text-sm font-bold">{{ $availability['label'] }}</p>
                                        @if ($service === 'sonarr')
                                            <div class="mt-2 h-1.5 rounded-full bg-zinc-500/15 overflow-hidden">
                                                <div class="h-full rounded-full bg-core-primary" style="width: {{ $availability['percent'] }}%"></div>
                                            </div>
                                            <p class="mt-1 text-[11px] text-zinc-500 tabular-nums">{{ $availability['done'] }} / {{ $availability['total'] }} {{ __('messages.episodes_short') }}</p>
                                        @endif
                                    </div>
                                    <div class="p-3 rounded-2xl bg-zinc-500/[0.06]">
                                        <p class="text-[11px] text-zinc-500">{{ __('messages.media_details_profile') }}</p>
                                        <p class="mt-0.5 text-sm font-bold truncate">{{ $this->getQualityProfileName() }}</p>
                                    </div>
                                    <div class="p-3 rounded-2xl bg-zinc-500/[0.06]">
                                        <p class="text-[11px] text-zinc-500">{{ __('messages.size_on_disk') }}</p>
                                        <p class="mt-0.5 text-sm font-bold tabular-nums">{{ $this->formatBytes($media['sizeOnDisk'] ?? $media['statistics']['sizeOnDisk'] ?? 0) }}</p>
                                    </div>
                                    <div class="p-3 rounded-2xl bg-zinc-500/[0.06]">
                                        <p class="text-[11px] text-zinc-500">{{ $service === 'sonarr' ? __('messages.media_details_tab_seasons') : __('messages.release_date') }}</p>
                                        <p class="mt-0.5 text-sm font-bold">
                                            @if ($service === 'sonarr')
                                                {{ collect($media['seasons'] ?? [])->where('seasonNumber', '>', 0)->count() }}
                                                <span class="text-zinc-500 font-medium">· {{ ucfirst((string) ($media['status'] ?? '')) }}</span>
                                            @else
                                                {{ $this->formatDate($media['digitalRelease'] ?? $media['physicalRelease'] ?? $media['inCinemas'] ?? null, 'D MMM YYYY') }}
                                            @endif
                                        </p>
                                    </div>
                                </div>

                                {{-- Synopsis --}}
                                <div x-data="{ expanded: false }">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-zinc-400 mb-2">{{ __('messages.media_details_synopsis') }}</h4>
                                    <p class="text-sm leading-relaxed text-zinc-600 dark:text-zinc-300" :class="expanded ? '' : 'line-clamp-5'">{{ $media['overview'] ?? __('messages.media_details_no_description') }}</p>
                                    @if (mb_strlen($media['overview'] ?? '') > 320)
                                        <button type="button" @click="expanded = !expanded" class="mt-1 text-xs font-semibold text-core-primary cursor-pointer" x-text="expanded ? @js(__('messages.show_less')) : @js(__('messages.show_more'))"></button>
                                    @endif
                                </div>

                                @if (! empty($media['genres']))
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach ($media['genres'] as $genre)
                                            <span class="px-2.5 py-1 rounded-full text-xs font-medium border border-[var(--surface-border)] text-zinc-600 dark:text-zinc-300">{{ $genre }}</span>
                                        @endforeach
                                    </div>
                                @endif

                                {{-- Technical details --}}
                                @php $info = $this->getMediaInfo(); @endphp
                                @if (! empty($info))
                                    <div>
                                        <h4 class="text-xs font-bold uppercase tracking-wider text-zinc-400 mb-2">{{ __('messages.media_details_technical_details') }}</h4>
                                        <dl class="grid grid-cols-2 sm:grid-cols-4 gap-px rounded-2xl overflow-hidden border border-[var(--surface-border)] bg-[var(--surface-border)]">
                                            @foreach ([
                                                __('messages.media_details_resolution') => $info['resolution'] ?? null,
                                                __('messages.media_details_video_codec') => trim(strtoupper((string) ($info['videoCodec'] ?? '')).(! empty($info['videoDynamicRangeType']) ? ' '.$info['videoDynamicRangeType'] : '').(! empty($info['videoBitDepth']) ? ' · '.$info['videoBitDepth'].'-bit' : '')),
                                                __('messages.media_details_audio_codec') => trim(strtoupper((string) ($info['audioCodec'] ?? '')).(isset($info['audioChannels']) ? ' '.$info['audioChannels'] : '')),
                                                __('messages.languages') => $info['audioLanguages'] ?? null,
                                            ] as $label => $value)
                                                <div class="bg-[var(--surface-strong)] p-3">
                                                    <dt class="text-[11px] text-zinc-500">{{ $label }}</dt>
                                                    <dd class="mt-0.5 text-sm font-semibold [overflow-wrap:anywhere]">{{ $value ?: '—' }}</dd>
                                                </div>
                                            @endforeach
                                        </dl>
                                    </div>
                                @endif

                                @if ($links = $this->externalLinks())
                                    <div class="flex flex-wrap gap-2">
                                        @foreach ($links as $link)
                                            <a href="{{ $link['url'] }}" target="_blank" rel="noopener noreferrer" class="btn btn-ghost py-1.5 text-xs">
                                                {{ $link['label'] }}
                                                <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                        @endif

                        @if ($activeTab === 'seasons' && $service === 'sonarr')
                            @php $groupedEpisodes = collect($this->episodes)->groupBy('seasonNumber'); @endphp
                            <div wire:key="tab-seasons-{{ $media['id'] }}" class="space-y-2">
                                @forelse (collect($media['seasons'] ?? [])->sortByDesc('seasonNumber') as $season)
                                    @php
                                        $seasonStats = $season['statistics'] ?? [];
                                        $seasonDone = (int) ($seasonStats['episodeFileCount'] ?? 0);
                                        $seasonTotal = (int) ($seasonStats['totalEpisodeCount'] ?? 0);
                                        $seasonPercent = (int) ($seasonStats['percentOfEpisodes'] ?? ($seasonTotal ? $seasonDone / $seasonTotal * 100 : 0));
                                    @endphp
                                    <div x-data="{ expanded: false }" wire:key="season-{{ $season['seasonNumber'] }}" class="rounded-2xl border border-[var(--surface-border)] overflow-hidden">
                                        <div class="flex items-center gap-3 p-3 sm:p-4">
                                            <button type="button" @click="expanded = !expanded" class="flex-1 min-w-0 flex items-center gap-3 text-left cursor-pointer">
                                                <span @class(['w-11 h-11 rounded-xl flex items-center justify-center text-sm font-black shrink-0', 'bg-emerald-500/15 text-emerald-600 dark:text-emerald-400' => $seasonPercent >= 100, 'bg-core-primary/10 text-core-primary' => $seasonPercent < 100])>
                                                    {{ $season['seasonNumber'] ?: 'SP' }}
                                                </span>
                                                <span class="flex-1 min-w-0">
                                                    <span class="flex items-center gap-2">
                                                        <span class="text-sm font-bold">{{ $season['seasonNumber'] == 0 ? __('messages.media_details_specials') : __('messages.media_details_season_number', ['number' => $season['seasonNumber']]) }}</span>
                                                        @unless ($season['monitored'] ?? true)
                                                            <span class="text-[10px] font-semibold text-zinc-400">{{ __('messages.unmonitored') }}</span>
                                                        @endunless
                                                    </span>
                                                    <span class="mt-1.5 flex items-center gap-2">
                                                        <span class="flex-1 h-1.5 rounded-full bg-zinc-500/15 overflow-hidden max-w-40">
                                                            <span class="block h-full rounded-full {{ $seasonPercent >= 100 ? 'bg-emerald-500' : 'bg-core-primary' }}" style="width: {{ $seasonPercent }}%"></span>
                                                        </span>
                                                        <span class="text-[11px] text-zinc-500 tabular-nums">{{ $seasonDone }}/{{ $seasonTotal }}</span>
                                                    </span>
                                                </span>
                                            </button>
                                            <button type="button" wire:click="searchSeason({{ $season['seasonNumber'] }})" class="btn-icon w-9 h-9" title="{{ __('messages.media_search_now') }}">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                                            </button>
                                            <button type="button" wire:click="openInteractiveSearchSeason({{ $season['seasonNumber'] }})" @disabled($interactiveSearchLoading) class="btn-icon w-9 h-9" title="{{ __('messages.media_details_interactive_search_season') }}">
                                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                            </button>
                                            <button type="button" @click="expanded = !expanded" class="btn-icon w-9 h-9" :aria-expanded="expanded">
                                                <svg class="w-4 h-4 transition-transform" :class="expanded && 'rotate-180'" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 9l-7 7-7-7"/></svg>
                                            </button>
                                        </div>
                                        <div x-show="expanded" x-collapse>
                                            <ul class="border-t border-[var(--surface-border)] divide-y divide-[var(--surface-border)]">
                                                @forelse (collect($groupedEpisodes[$season['seasonNumber']] ?? [])->sortBy('episodeNumber') as $episode)
                                                    <li class="flex items-center gap-3 px-3 sm:px-4 py-2.5" wire:key="episode-{{ $episode['id'] }}">
                                                        <span class="w-7 text-xs font-bold text-zinc-400 tabular-nums">{{ $episode['episodeNumber'] }}</span>
                                                        <span class="flex-1 min-w-0">
                                                            <span class="block text-sm font-medium truncate">{{ $episode['title'] ?? '—' }}</span>
                                                            <span class="block text-[11px] text-zinc-500">{{ $this->formatDate($episode['airDateUtc'] ?? $episode['airDate'] ?? null) }}</span>
                                                        </span>
                                                        @if ($episode['hasFile'] ?? false)
                                                            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $toneClasses['emerald'] }}">{{ __('messages.available') }}</span>
                                                        @elseif (! empty($episode['airDateUtc']) && \Illuminate\Support\Carbon::parse($episode['airDateUtc'])->isFuture())
                                                            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $toneClasses['zinc'] }}">{{ __('messages.upcoming') }}</span>
                                                        @else
                                                            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $toneClasses['amber'] }}">{{ __('messages.missing') }}</span>
                                                        @endif
                                                        <button type="button" wire:click="openInteractiveSearchEpisode({{ $episode['id'] }})" @disabled($interactiveSearchLoading) class="btn-icon w-8 h-8" title="{{ __('messages.media_details_interactive_search_episode') }}">
                                                            <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                                                        </button>
                                                    </li>
                                                @empty
                                                    <li class="px-4 py-6 text-center text-xs text-zinc-500">{{ __('messages.media_details_no_episodes_found') }}</li>
                                                @endforelse
                                            </ul>
                                        </div>
                                    </div>
                                @empty
                                    <p class="py-12 text-center text-sm text-zinc-500">{{ __('messages.media_details_no_seasons_found') }}</p>
                                @endforelse
                            </div>
                        @endif

                        @if ($activeTab === 'files')
                            <div wire:key="tab-files-{{ $media['id'] }}" class="space-y-2">
                                @forelse ($this->files as $file)
                                    <div class="p-4 rounded-2xl border border-[var(--surface-border)]">
                                        <div class="flex items-start gap-3">
                                            <span class="w-9 h-9 rounded-xl bg-core-primary/10 text-core-primary flex items-center justify-center shrink-0">
                                                <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 4v16M17 4v16M3 8h4m10 0h4M3 12h18M3 16h4m10 0h4M4 20h16a1 1 0 001-1V5a1 1 0 00-1-1H4a1 1 0 00-1 1v14a1 1 0 001 1z"/></svg>
                                            </span>
                                            <div class="flex-1 min-w-0">
                                                <p class="text-sm font-medium [overflow-wrap:anywhere]">{{ $file['relativePath'] ?? $file['path'] ?? '—' }}</p>
                                                <div class="mt-2 flex flex-wrap gap-1.5">
                                                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $toneClasses['sky'] }}">{{ $file['quality']['quality']['name'] ?? __('messages.media_details_na') }}</span>
                                                    @foreach (array_filter([$file['mediaInfo']['videoCodec'] ?? null, $file['mediaInfo']['resolution'] ?? null, $file['mediaInfo']['audioCodec'] ?? null, $file['releaseGroup'] ?? null]) as $tag)
                                                        <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $toneClasses['zinc'] }}">{{ $tag }}</span>
                                                    @endforeach
                                                </div>
                                            </div>
                                            <span class="text-xs font-semibold text-zinc-500 tabular-nums shrink-0">{{ $this->formatBytes($file['size'] ?? 0) }}</span>
                                        </div>
                                    </div>
                                @empty
                                    <div class="py-12 text-center">
                                        <p class="text-sm text-zinc-500">{{ __('messages.media_details_no_files_found') }}</p>
                                        <button type="button" wire:click="triggerSearch" class="btn btn-primary mt-4">{{ __('messages.media_search_now') }}</button>
                                    </div>
                                @endforelse
                            </div>
                        @endif

                        @if ($activeTab === 'history')
                            <ol wire:key="tab-history-{{ $media['id'] }}" class="relative space-y-4 before:absolute before:left-[17px] before:top-2 before:bottom-2 before:w-px before:bg-[var(--surface-border)]">
                                @forelse ($this->history as $event)
                                    @php $eventMeta = $this->historyEvent((string) ($event['eventType'] ?? '')); @endphp
                                    <li class="relative flex gap-3">
                                        <span class="relative z-10 w-9 h-9 rounded-full flex items-center justify-center shrink-0 ring-4 ring-[var(--surface-strong)] {{ $toneClasses[$eventMeta['tone']] }}">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $eventMeta['icon'] }}"/></svg>
                                        </span>
                                        <div class="flex-1 min-w-0 pt-1">
                                            <div class="flex items-baseline justify-between gap-3">
                                                <p class="text-sm font-semibold">{{ $eventMeta['label'] }}</p>
                                                <time class="text-[11px] text-zinc-500 shrink-0">{{ $this->formatDate($event['date'] ?? null, 'D MMM, HH:mm') }}</time>
                                            </div>
                                            @if (! empty($event['sourceTitle']))
                                                <p class="text-xs text-zinc-500 mt-0.5 [overflow-wrap:anywhere]">{{ $event['sourceTitle'] }}</p>
                                            @endif
                                            @if (! empty($event['quality']['quality']['name']))
                                                <span class="inline-block mt-1.5 px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $toneClasses['zinc'] }}">{{ $event['quality']['quality']['name'] }}</span>
                                            @endif
                                        </div>
                                    </li>
                                @empty
                                    <li class="py-12 text-center text-sm text-zinc-500 before:hidden">{{ __('messages.media_details_empty_history') }}</li>
                                @endforelse
                            </ol>
                        @endif

                        @if ($activeTab === 'manage')
                            <div wire:key="tab-manage-{{ $media['id'] }}" class="space-y-6">
                                <div class="space-y-4">
                                    <div>
                                        <label class="field-label" for="media-profile">{{ __('messages.media_details_quality_profile') }}</label>
                                        <select id="media-profile" wire:model="selectedProfileId" class="field cursor-pointer">
                                            @foreach ($qualityProfiles as $profile)
                                                <option value="{{ $profile['id'] }}">{{ $profile['name'] }}</option>
                                            @endforeach
                                        </select>
                                        @error('selectedProfileId') <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                                    </div>

                                    <label class="flex items-center gap-3 p-4 rounded-2xl border border-[var(--surface-border)] cursor-pointer">
                                        <span class="flex-1">
                                            <span class="block text-sm font-semibold">{{ __('messages.media_details_monitoring') }}</span>
                                            <span class="block text-xs text-zinc-500">{{ __('messages.media_details_monitoring_hint') }}</span>
                                        </span>
                                        <span class="relative inline-flex shrink-0">
                                            <input type="checkbox" class="peer sr-only" @checked($media['monitored'] ?? false) wire:click="toggleMonitored">
                                            <span class="w-11 h-6 rounded-full bg-zinc-300 dark:bg-zinc-700 peer-checked:bg-core-primary transition-colors"></span>
                                            <span class="absolute top-1 left-1 w-4 h-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-5"></span>
                                        </span>
                                    </label>

                                    <button type="button" wire:click="saveChanges" wire:loading.attr="disabled" wire:target="saveChanges" class="btn btn-primary w-full py-3">
                                        <span wire:loading wire:target="saveChanges">{!! $spinner !!}</span>
                                        {{ __('messages.media_details_save_changes') }}
                                    </button>
                                </div>

                                {{-- Danger zone --}}
                                <div class="p-4 rounded-2xl border border-rose-500/30 bg-rose-500/[0.04]">
                                    <p class="text-sm font-bold text-rose-600 dark:text-rose-400">{{ __('messages.danger_zone') }}</p>
                                    <p class="text-xs text-zinc-500 mt-1">{{ __('messages.media_delete_hint', ['service' => ucfirst($service)]) }}</p>
                                    @if (! $confirmingDelete)
                                        <button type="button" wire:click="$set('confirmingDelete', true)" class="btn mt-3 bg-rose-500/10 text-rose-600 dark:text-rose-400 hover:bg-rose-500/20">{{ __('messages.delete') }}</button>
                                    @else
                                        <label class="mt-3 flex items-start gap-2.5 text-sm cursor-pointer">
                                            <input type="checkbox" wire:model.live="deleteFiles" class="mt-0.5 w-4 h-4 rounded accent-rose-500">
                                            <span>
                                                {{ __('messages.media_delete_files_too') }}
                                                @if ($deleteFiles)
                                                    <span class="block text-xs text-rose-600 dark:text-rose-400 mt-0.5">{{ __('messages.media_delete_files_warning', ['size' => $this->formatBytes($media['sizeOnDisk'] ?? $media['statistics']['sizeOnDisk'] ?? 0)]) }}</span>
                                                @endif
                                            </span>
                                        </label>
                                        <div class="mt-3 flex gap-2">
                                            <button type="button" wire:click="deleteMedia" wire:loading.attr="disabled" wire:target="deleteMedia" class="btn bg-rose-600 text-white hover:bg-rose-500 flex-1">
                                                <span wire:loading wire:target="deleteMedia">{!! $spinner !!}</span>
                                                {{ __('messages.media_delete_confirm_button', ['title' => \Illuminate\Support\Str::limit($media['title'], 24)]) }}
                                            </button>
                                            <button type="button" wire:click="$set('confirmingDelete', false)" class="btn btn-ghost">{{ __('messages.cancel') }}</button>
                                        </div>
                                    @endif
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </section>

    <livewire:components.interactive-search />
</div>

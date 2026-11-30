<?php

use App\Enums\JellyseerrMediaStatus;
use App\Enums\JellyseerrRequestStatus;
use App\Services\MediaStack\JellyseerrService;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('components.layouts.app')] #[Title('messages.requests')] class extends Component {
    public const LISTS = ['trending', 'movies', 'tv', 'upcoming_movies', 'upcoming_tv'];

    public const REQUEST_FILTERS = ['all', 'pending', 'approved', 'processing', 'available', 'failed'];

    #[Url(except: 'discover')]
    public string $tab = 'discover';

    #[Url(as: 'q', except: '')]
    public string $query = '';

    #[Url(except: 'trending')]
    public string $list = 'trending';

    public int $page = 1;

    public int $totalPages = 1;

    /** @var array<int, array<string, mixed>> */
    public array $results = [];

    /** @var array<string, mixed>|null */
    public ?array $selected = null;

    /** @var array<int, array{number: int, name: string, episodes: int, status: int|null}> */
    public array $seasons = [];

    /** @var array<int, int> */
    public array $selectedSeasons = [];

    #[Url(as: 'filter', except: 'pending')]
    public string $requestFilter = 'pending';

    public int $requestsTake = 20;

    public function mount(): void
    {
        if (! in_array($this->tab, ['discover', 'requests'], true)) {
            $this->tab = 'discover';
        }

        $this->loadResults();
    }

    #[Computed]
    public function configured(): bool
    {
        return app(JellyseerrService::class)->isConfigured();
    }

    public function updatedQuery(): void
    {
        $this->page = 1;
        $this->loadResults();
    }

    public function updatedList(): void
    {
        $this->list = in_array($this->list, self::LISTS, true) ? $this->list : 'trending';
        $this->query = '';
        $this->page = 1;
        $this->loadResults();
    }

    public function updatedRequestFilter(): void
    {
        $this->requestFilter = in_array($this->requestFilter, self::REQUEST_FILTERS, true) ? $this->requestFilter : 'all';
        $this->requestsTake = 20;
    }

    public function loadMore(): void
    {
        if ($this->page >= $this->totalPages) {
            return;
        }

        $this->page++;
        $this->loadResults(append: true);
    }

    private function loadResults(bool $append = false): void
    {
        if (! $this->configured) {
            return;
        }

        $jellyseerr = app(JellyseerrService::class);
        $query = trim($this->query);

        $data = mb_strlen($query) >= 2
            ? $jellyseerr->search($query, $this->page)
            : $jellyseerr->discover($this->list, $this->page);

        $items = array_map(fn (array $item) => $this->compact($item), $data['results']);

        $this->results = $append ? array_values(array_merge($this->results, $items)) : $items;
        $this->totalPages = max(1, $data['totalPages']);
    }

    /**
     * Keep only what the UI needs so the Livewire payload stays small.
     *
     * @param  array<string, mixed>  $item
     * @return array<string, mixed>
     */
    private function compact(array $item): array
    {
        $date = $item['releaseDate'] ?? $item['firstAirDate'] ?? null;

        return [
            'id' => (int) $item['id'],
            'type' => $item['mediaType'],
            'title' => (string) ($item['title'] ?? $item['name'] ?? '?'),
            'year' => $date ? substr($date, 0, 4) : null,
            'poster' => $item['posterPath'] ?? null,
            'backdrop' => $item['backdropPath'] ?? null,
            'overview' => (string) ($item['overview'] ?? ''),
            'rating' => isset($item['voteAverage']) ? round((float) $item['voteAverage'], 1) : null,
            'status' => $item['mediaInfo']['status'] ?? null,
        ];
    }

    public function select(int $index): void
    {
        $this->selected = $this->results[$index] ?? null;
        $this->seasons = [];
        $this->selectedSeasons = [];

        if ($this->selected && $this->selected['type'] === 'tv') {
            $details = app(JellyseerrService::class)->getMediaDetails($this->selected['id'], 'tv') ?? [];
            $seasonStatuses = collect($details['mediaInfo']['seasons'] ?? [])->pluck('status', 'seasonNumber');

            $this->seasons = collect($details['seasons'] ?? [])
                ->filter(fn ($season) => ($season['seasonNumber'] ?? 0) > 0)
                ->map(fn (array $season) => [
                    'number' => (int) $season['seasonNumber'],
                    'name' => (string) ($season['name'] ?? __('messages.season_number', ['number' => $season['seasonNumber']])),
                    'episodes' => (int) ($season['episodeCount'] ?? 0),
                    'status' => $seasonStatuses->get($season['seasonNumber']),
                ])
                ->values()
                ->all();
        }
    }

    public function closeSelection(): void
    {
        $this->selected = null;
        $this->seasons = [];
        $this->selectedSeasons = [];
    }

    public function submitRequest(JellyseerrService $jellyseerr): void
    {
        if (! $this->selected) {
            return;
        }

        $this->validate([
            'selectedSeasons' => ['array'],
            'selectedSeasons.*' => ['integer', 'min:1', 'max:200'],
        ]);

        $result = $jellyseerr->createRequest($this->selected['type'], (int) $this->selected['id'], $this->selectedSeasons);

        if ($result['success']) {
            $this->dispatch('notify', title: __('messages.request_created'), message: $this->selected['title'], type: 'success');

            foreach ($this->results as $index => $item) {
                if ($item['id'] === $this->selected['id'] && $item['type'] === $this->selected['type']) {
                    $this->results[$index]['status'] = JellyseerrMediaStatus::Pending->value;
                }
            }

            $this->closeSelection();
            unset($this->requests, $this->pendingCount);

            return;
        }

        $this->dispatch('notify', title: __('messages.request_failed'), message: $result['message'] ?? '', type: 'error');
    }

    #[Computed]
    public function requests(): array
    {
        if (! $this->configured || $this->tab !== 'requests') {
            return ['items' => [], 'total' => 0];
        }

        $jellyseerr = app(JellyseerrService::class);
        $data = $jellyseerr->getRequests($this->requestsTake, 0, $this->requestFilter, 'added');
        $raw = $data['results'] ?? [];

        $details = $jellyseerr->getBulkMediaDetails(collect($raw)
            ->map(fn ($request) => ['type' => $request['media']['mediaType'] ?? 'movie', 'tmdbId' => $request['media']['tmdbId'] ?? 0])
            ->filter(fn ($item) => $item['tmdbId'] > 0)
            ->all());

        $items = collect($raw)->map(function (array $request) use ($details) {
            $type = ($request['media']['mediaType'] ?? 'movie') === 'tv' ? 'tv' : 'movie';
            $detail = $details[$type.'_'.($request['media']['tmdbId'] ?? 0)] ?? [];

            return [
                'id' => (int) $request['id'],
                'type' => $type,
                'title' => (string) ($detail['title'] ?? $detail['name'] ?? '#'.($request['media']['tmdbId'] ?? '?')),
                'poster' => $detail['posterPath'] ?? null,
                'year' => substr((string) ($detail['releaseDate'] ?? $detail['firstAirDate'] ?? ''), 0, 4) ?: null,
                'status' => JellyseerrRequestStatus::tryFrom((int) ($request['status'] ?? 0)),
                'mediaStatus' => JellyseerrMediaStatus::tryFrom((int) ($request['media']['status'] ?? 0)),
                'requestedBy' => (string) ($request['requestedBy']['displayName'] ?? $request['requestedBy']['username'] ?? '?'),
                'seasons' => collect($request['seasons'] ?? [])->pluck('seasonNumber')->implode(', '),
                'createdAt' => $request['createdAt'] ?? null,
            ];
        })->all();

        return ['items' => $items, 'total' => (int) ($data['pageInfo']['results'] ?? count($items))];
    }

    #[Computed]
    public function pendingCount(): int
    {
        return $this->configured ? (int) (app(JellyseerrService::class)->getRequestCounts()['pending'] ?? 0) : 0;
    }

    public function moderate(int $requestId, string $decision, JellyseerrService $jellyseerr): void
    {
        abort_unless(in_array($decision, ['approve', 'decline'], true), 404);

        $success = $jellyseerr->updateRequestStatus($requestId, $decision);
        $this->afterRequestAction($success, $decision === 'approve' ? __('messages.request_approved') : __('messages.request_declined'));
    }

    public function retry(int $requestId, JellyseerrService $jellyseerr): void
    {
        $this->afterRequestAction($jellyseerr->retryRequest($requestId), __('messages.request_retried'));
    }

    public function deleteRequest(int $requestId, JellyseerrService $jellyseerr): void
    {
        $this->afterRequestAction($jellyseerr->deleteRequest($requestId), __('messages.request_deleted'));
    }

    public function showMoreRequests(): void
    {
        $this->requestsTake = min(200, $this->requestsTake + 20);
    }

    private function afterRequestAction(bool $success, string $message): void
    {
        unset($this->requests, $this->pendingCount);

        $this->dispatch('notify', title: $success ? $message : __('messages.error_performing_action'), type: $success ? 'success' : 'error');
    }

    public function image(?string $path, string $size = 'w342'): ?string
    {
        return $path ? "https://image.tmdb.org/t/p/{$size}{$path}" : null;
    }

    public function relativeTime(?string $date): string
    {
        return $date ? Carbon::parse($date)->diffForHumans() : '';
    }
};

?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h2 class="page-title">{{ __('messages.requests') }}</h2>
            <p class="text-sm text-zinc-500 mt-1">{{ __('messages.requests_subtitle') }}</p>
        </div>
        @if ($this->configured)
            <div class="flex p-1 rounded-xl bg-zinc-500/10 self-start md:self-auto">
                <button type="button" wire:click="$set('tab', 'discover')" @class(['px-4 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer', 'bg-[var(--surface-strong)] shadow text-core-text' => $tab === 'discover', 'text-zinc-500' => $tab !== 'discover'])>{{ __('messages.discover') }}</button>
                <button type="button" wire:click="$set('tab', 'requests')" @class(['px-4 py-1.5 text-sm font-semibold rounded-lg transition cursor-pointer flex items-center gap-2', 'bg-[var(--surface-strong)] shadow text-core-text' => $tab === 'requests', 'text-zinc-500' => $tab !== 'requests'])>
                    {{ __('messages.manage_requests') }}
                    @if ($this->pendingCount > 0)
                        <span class="min-w-5 h-5 px-1.5 rounded-full bg-amber-500 text-white text-[10px] font-bold flex items-center justify-center">{{ $this->pendingCount }}</span>
                    @endif
                </button>
            </div>
        @endif
    </div>

    @if (! $this->configured)
        <div class="card p-10 text-center">
            <p class="font-semibold">{{ __('messages.jellyseerr_not_configured') }}</p>
            <a href="{{ route('settings') }}" wire:navigate class="btn btn-primary mt-5">{{ __('messages.go_to_settings') }}</a>
        </div>
    @elseif ($tab === 'discover')
        {{-- Search + lists --}}
        <div class="space-y-4">
            <div class="relative">
                <svg class="absolute left-4 top-1/2 -translate-y-1/2 w-5 h-5 text-zinc-400 pointer-events-none" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="search" wire:model.live.debounce.450ms="query" placeholder="{{ __('messages.requests_search_placeholder') }}" class="field py-3.5 pl-12 text-base">
                <svg wire:loading wire:target="query" class="absolute right-4 top-1/2 -translate-y-1/2 w-5 h-5 animate-spin text-core-primary" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
            </div>

            @if (mb_strlen(trim($query)) < 2)
                <div class="flex gap-2 overflow-x-auto pb-1 -mx-4 px-4 md:mx-0 md:px-0">
                    @foreach (['trending', 'movies', 'tv', 'upcoming_movies', 'upcoming_tv'] as $listKey)
                        <button type="button" wire:click="$set('list', '{{ $listKey }}')" @class(['btn py-1.5 text-xs whitespace-nowrap', 'btn-primary' => $list === $listKey, 'btn-ghost' => $list !== $listKey])>{{ __('messages.discover_'.$listKey) }}</button>
                    @endforeach
                </div>
            @endif
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-3 md:grid-cols-4 xl:grid-cols-6 gap-3 sm:gap-4" wire:loading.class="opacity-60" wire:target="query,list">
            @forelse ($results as $index => $item)
                @php $mediaStatus = $item['status'] ? \App\Enums\JellyseerrMediaStatus::tryFrom($item['status']) : null; @endphp
                <button type="button" wire:key="result-{{ $item['type'] }}-{{ $item['id'] }}" wire:click="select({{ $index }})"
                        class="group relative text-left rounded-2xl overflow-hidden card card-interactive !p-0 cursor-pointer aspect-[2/3]">
                    <div class="absolute inset-0 bg-linear-to-br from-sky-900 via-zinc-800 to-teal-900"></div>
                    @if ($item['poster'])
                        <img src="{{ $this->image($item['poster']) }}" alt="" loading="lazy" onerror="this.remove()" class="absolute inset-0 w-full h-full object-cover transition duration-500 group-hover:scale-105">
                    @endif
                    <div class="absolute inset-0 bg-linear-to-t from-black/90 via-black/10 to-transparent"></div>
                    <div class="absolute top-2 left-2 right-2 flex items-start justify-between gap-1">
                        <span class="px-1.5 py-0.5 rounded-md bg-black/60 backdrop-blur text-[10px] font-bold uppercase text-white">{{ $item['type'] === 'tv' ? __('messages.series_short') : __('messages.movie_short') }}</span>
                        @if ($mediaStatus && $mediaStatus !== \App\Enums\JellyseerrMediaStatus::Unknown)
                            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $mediaStatus->badgeClasses() }}">{{ $mediaStatus->label() }}</span>
                        @endif
                    </div>
                    <div class="absolute bottom-0 inset-x-0 p-3">
                        <p class="text-sm font-bold text-white leading-tight line-clamp-2">{{ $item['title'] }}</p>
                        <p class="text-[11px] text-white/70 mt-0.5">{{ $item['year'] ?? '—' }}@if ($item['rating']) · ★ {{ $item['rating'] }}@endif</p>
                    </div>
                </button>
            @empty
                <div class="col-span-full card p-12 text-center text-sm text-zinc-500">{{ __('messages.requests_no_results') }}</div>
            @endforelse
        </div>

        @if ($page < $totalPages && count($results) > 0)
            <div class="flex justify-center">
                <button type="button" wire:click="loadMore" wire:loading.attr="disabled" wire:target="loadMore" class="btn btn-ghost px-6">
                    <svg wire:loading wire:target="loadMore" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                    {{ __('messages.load_more_results') }}
                </button>
            </div>
        @endif
    @else
        {{-- Requests management --}}
        <div class="flex gap-2 overflow-x-auto pb-1 -mx-4 px-4 md:mx-0 md:px-0">
            @foreach (['pending', 'approved', 'processing', 'available', 'failed', 'all'] as $filterKey)
                <button type="button" wire:click="$set('requestFilter', '{{ $filterKey }}')" @class(['btn py-1.5 text-xs whitespace-nowrap', 'btn-primary' => $requestFilter === $filterKey, 'btn-ghost' => $requestFilter !== $filterKey])>{{ __('messages.requests_filter_'.$filterKey) }}</button>
            @endforeach
        </div>

        <div class="card overflow-hidden" wire:loading.class="opacity-60">
            <ul class="divide-y divide-[var(--surface-border)]">
                @forelse ($this->requests['items'] as $request)
                    <li wire:key="request-{{ $request['id'] }}" class="flex items-center gap-3 sm:gap-4 p-3 sm:p-4">
                        <div class="w-12 h-18 sm:w-14 sm:h-21 rounded-lg overflow-hidden bg-zinc-500/10 shrink-0">
                            @if ($request['poster'])
                                <img src="{{ $this->image($request['poster'], 'w154') }}" alt="" loading="lazy" class="w-full h-full object-cover">
                            @endif
                        </div>
                        <div class="flex-1 min-w-0">
                            <div class="flex items-center gap-2 flex-wrap">
                                <p class="font-semibold text-sm truncate">{{ $request['title'] }}@if ($request['year']) <span class="text-zinc-500 font-normal">({{ $request['year'] }})</span>@endif</p>
                                @if ($request['status'])
                                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase {{ $request['status']->badgeClasses() }}">{{ $request['status']->label() }}</span>
                                @endif
                                @if ($request['mediaStatus'] && in_array($request['mediaStatus'], [\App\Enums\JellyseerrMediaStatus::Available, \App\Enums\JellyseerrMediaStatus::PartiallyAvailable, \App\Enums\JellyseerrMediaStatus::Processing]))
                                    <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold {{ $request['mediaStatus']->badgeClasses() }}">{{ $request['mediaStatus']->label() }}</span>
                                @endif
                            </div>
                            <p class="text-xs text-zinc-500 mt-0.5 truncate">
                                {{ $request['type'] === 'tv' ? __('messages.series_short') : __('messages.movie_short') }}
                                @if ($request['seasons'] !== '') · {{ __('messages.seasons_list', ['seasons' => $request['seasons']]) }}@endif
                                · {{ __('messages.requested_by_user', ['user' => $request['requestedBy']]) }} · {{ $this->relativeTime($request['createdAt']) }}
                            </p>
                        </div>
                        <div class="flex items-center gap-1 shrink-0">
                            @if ($request['status'] === \App\Enums\JellyseerrRequestStatus::Pending)
                                <button wire:click="moderate({{ $request['id'] }}, 'approve')" class="btn py-1.5 px-3 text-xs bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 hover:bg-emerald-500/25" title="{{ __('messages.approve') }}">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    <span class="hidden sm:inline">{{ __('messages.approve') }}</span>
                                </button>
                                <button wire:click="moderate({{ $request['id'] }}, 'decline')" class="btn-icon w-9 h-9 hover:!text-rose-500" title="{{ __('messages.decline') }}">
                                    <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            @elseif ($request['status'] === \App\Enums\JellyseerrRequestStatus::Failed)
                                <button wire:click="retry({{ $request['id'] }})" class="btn btn-ghost py-1.5 px-3 text-xs">{{ __('messages.retry') }}</button>
                            @endif
                            <button wire:click="deleteRequest({{ $request['id'] }})" wire:confirm="{{ __('messages.request_delete_confirm') }}" class="btn-icon w-9 h-9 hover:!text-rose-500" title="{{ __('messages.delete') }}">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>
                    </li>
                @empty
                    <li class="p-12 text-center text-sm text-zinc-500">{{ __('messages.requests_empty') }}</li>
                @endforelse
            </ul>
        </div>

        @if (count($this->requests['items']) < $this->requests['total'])
            <div class="flex justify-center">
                <button type="button" wire:click="showMoreRequests" class="btn btn-ghost px-6">{{ __('messages.load_more_results') }}</button>
            </div>
        @endif
    @endif

    {{-- Request sheet --}}
    @if ($selected)
        @php $selectedStatus = $selected['status'] ? \App\Enums\JellyseerrMediaStatus::tryFrom($selected['status']) : null; @endphp
        <div class="fixed inset-0 z-[65] flex items-end sm:items-center justify-center sm:p-6" x-data @keydown.escape.window="$wire.closeSelection()">
            <div class="absolute inset-0 bg-zinc-950/60 backdrop-blur-sm" wire:click="closeSelection"></div>
            <div class="relative w-full sm:max-w-2xl max-h-[92dvh] overflow-y-auto card-solid !rounded-b-none sm:!rounded-3xl shadow-2xl animate-fade-up pb-safe">
                <div class="relative h-44 sm:h-56">
                    @if ($selected['backdrop'])
                        <img src="{{ $this->image($selected['backdrop'], 'w780') }}" alt="" class="absolute inset-0 w-full h-full object-cover">
                    @endif
                    <div class="absolute inset-0 bg-linear-to-t from-[var(--surface-strong)] via-[var(--surface-strong)]/40 to-transparent"></div>
                    <button type="button" wire:click="closeSelection" class="absolute top-3 right-3 w-9 h-9 rounded-full bg-black/40 text-white flex items-center justify-center cursor-pointer" aria-label="{{ __('messages.close') }}">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                <div class="px-5 sm:px-7 pb-6 -mt-20 relative flex gap-4 sm:gap-5">
                    <div class="w-24 sm:w-32 aspect-[2/3] rounded-xl overflow-hidden shadow-2xl shrink-0 bg-zinc-800">
                        @if ($selected['poster'])
                            <img src="{{ $this->image($selected['poster']) }}" alt="" class="w-full h-full object-cover">
                        @endif
                    </div>
                    <div class="pt-14 sm:pt-12 min-w-0">
                        <h3 class="text-xl sm:text-2xl font-extrabold tracking-tight">{{ $selected['title'] }}</h3>
                        <p class="text-sm text-zinc-500 mt-1">
                            {{ $selected['type'] === 'tv' ? __('messages.series_short') : __('messages.movie_short') }} · {{ $selected['year'] ?? '—' }}@if ($selected['rating']) · ★ {{ $selected['rating'] }}@endif
                        </p>
                        @if ($selectedStatus && $selectedStatus !== \App\Enums\JellyseerrMediaStatus::Unknown)
                            <span class="inline-block mt-2 px-2 py-0.5 rounded-md text-[11px] font-bold {{ $selectedStatus->badgeClasses() }}">{{ $selectedStatus->label() }}</span>
                        @endif
                    </div>
                </div>

                <div class="px-5 sm:px-7 pb-7 space-y-5">
                    @if ($selected['overview'])
                        <p class="text-sm text-zinc-600 dark:text-zinc-300 leading-relaxed">{{ $selected['overview'] }}</p>
                    @endif

                    @if ($selected['type'] === 'tv' && $seasons !== [])
                        <div>
                            <div class="flex items-center justify-between mb-2">
                                <p class="text-sm font-bold">{{ __('messages.choose_seasons') }}</p>
                                <p class="text-xs text-zinc-500">{{ $selectedSeasons === [] ? __('messages.all_seasons') : trans_choice('messages.seasons_selected', count($selectedSeasons), ['count' => count($selectedSeasons)]) }}</p>
                            </div>
                            <div class="grid grid-cols-2 sm:grid-cols-3 gap-2 max-h-56 overflow-y-auto">
                                @foreach ($seasons as $season)
                                    @php $seasonStatus = $season['status'] ? \App\Enums\JellyseerrMediaStatus::tryFrom($season['status']) : null; @endphp
                                    <label wire:key="season-{{ $season['number'] }}" class="flex items-center gap-2 p-2.5 rounded-xl border border-[var(--surface-border)] cursor-pointer hover:bg-zinc-500/5 has-[:checked]:border-core-primary has-[:checked]:bg-core-primary/10 has-[:disabled]:opacity-50 has-[:disabled]:cursor-not-allowed">
                                        <input type="checkbox" value="{{ $season['number'] }}" wire:model.live="selectedSeasons" class="w-4 h-4 rounded accent-sky-500" @disabled($seasonStatus && ! $seasonStatus->isRequestable())>
                                        <span class="min-w-0">
                                            <span class="block text-xs font-semibold truncate">{{ $season['name'] }}</span>
                                            <span class="block text-[10px] text-zinc-500">{{ $seasonStatus && $seasonStatus !== \App\Enums\JellyseerrMediaStatus::Unknown ? $seasonStatus->label() : trans_choice('messages.episodes_count', $season['episodes'], ['count' => $season['episodes']]) }}</span>
                                        </span>
                                    </label>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    <div class="flex flex-col sm:flex-row gap-2">
                        @php
                            $canRequest = $selected['type'] === 'tv' && $seasons !== []
                                ? collect($seasons)->contains(fn ($season) => ! $season['status'] || (\App\Enums\JellyseerrMediaStatus::tryFrom($season['status'])?->isRequestable() ?? true))
                                : (! $selectedStatus || $selectedStatus->isRequestable());
                        @endphp
                        @if ($canRequest)
                            <button type="button" wire:click="submitRequest" wire:loading.attr="disabled" wire:target="submitRequest" class="btn btn-primary py-3 flex-1">
                                <svg wire:loading wire:target="submitRequest" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                {{ $selected['type'] === 'tv' && $selectedSeasons === [] ? __('messages.request_all_seasons') : __('messages.request_button') }}
                            </button>
                        @else
                            <p class="flex-1 text-sm text-zinc-500 py-3">{{ __('messages.already_requested_or_available') }}</p>
                        @endif
                        <button type="button" wire:click="closeSelection" class="btn btn-ghost py-3">{{ __('messages.cancel') }}</button>
                    </div>
                </div>
            </div>
        </div>
    @endif
</div>

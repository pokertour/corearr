<?php

use App\Services\MediaStack\ReleaseCalendar;
use Carbon\CarbonImmutable;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

new #[Layout('components.layouts.app')] #[Title('messages.calendar')] class extends Component {
    public const FILTERS = ['all', 'requests', 'movies', 'series'];

    #[Url(except: '')]
    public string $month = '';

    #[Url(except: 'all')]
    public string $filter = 'all';

    public ?string $selectedDay = null;

    public bool $showPastDays = false;

    public function mount(): void
    {
        $this->month = $this->monthStart()->format('Y-m');
        $this->selectedDay = $this->monthStart()->isSameMonth($this->today()) ? $this->today()->toDateString() : $this->monthStart()->toDateString();
    }

    public function updatedFilter(): void
    {
        $this->filter = in_array($this->filter, self::FILTERS, true) ? $this->filter : 'all';
    }

    public function previousMonth(): void
    {
        $this->goToMonth($this->monthStart()->subMonth());
    }

    public function nextMonth(): void
    {
        $this->goToMonth($this->monthStart()->addMonth());
    }

    public function goToToday(): void
    {
        $this->goToMonth($this->today());
        $this->selectedDay = $this->today()->toDateString();
    }

    public function selectDay(string $date): void
    {
        $this->selectedDay = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) ? $date : null;
    }

    private function goToMonth(CarbonImmutable $date): void
    {
        $this->month = $date->format('Y-m');
        $this->selectedDay = $date->startOfMonth()->toDateString();
        unset($this->allEvents);
    }

    public function today(): CarbonImmutable
    {
        return CarbonImmutable::now(config('app.timezone'))->startOfDay();
    }

    public function monthStart(): CarbonImmutable
    {
        $month = preg_match('/^\d{4}-\d{2}$/', $this->month) ? $this->month : $this->today()->format('Y-m');

        return CarbonImmutable::createFromFormat('Y-m-d', $month.'-01', config('app.timezone'))->startOfDay();
    }

    /**
     * Grid range: full weeks (Monday → Sunday) covering the month.
     *
     * @return array{0: CarbonImmutable, 1: CarbonImmutable}
     */
    public function gridRange(): array
    {
        return [
            $this->monthStart()->startOfWeek(CarbonImmutable::MONDAY),
            $this->monthStart()->endOfMonth()->endOfWeek(CarbonImmutable::SUNDAY),
        ];
    }

    #[Computed]
    public function allEvents(): array
    {
        [$start, $end] = $this->gridRange();

        return app(ReleaseCalendar::class)->events($start, $end);
    }

    /**
     * @return array<string, array<int, array<string, mixed>>> events grouped by date
     */
    #[Computed]
    public function eventsByDay(): array
    {
        return collect($this->allEvents)
            ->filter(fn (array $event) => match ($this->filter) {
                'requests' => $event['requested'],
                'movies' => $event['type'] === 'movie',
                'series' => $event['type'] === 'episode',
                default => true,
            })
            ->groupBy('date')
            ->map(fn ($events) => $events->values()->all())
            ->all();
    }

    public function openDetails(string $source, int $arrId, string $title): void
    {
        if (in_array($source, ['radarr', 'sonarr'], true) && $arrId > 0) {
            $this->dispatch('openMediaDetails', media: ['id' => $arrId, 'title' => $title], service: $source);
        }
    }
};

?>

@php
    [$gridStart, $gridEnd] = $this->gridRange();
    $monthStart = $this->monthStart();
    $today = $this->today()->toDateString();
    $byDay = $this->eventsByDay;
    $selectedEvents = $byDay[$selectedDay] ?? [];
    $days = [];
    for ($day = $gridStart; $day->lte($gridEnd); $day = $day->addDay()) {
        $days[] = $day;
    }
    $monthDaysWithEvents = collect($byDay)->filter(fn ($events, $date) => str_starts_with($date, $monthStart->format('Y-m')))->sortKeys();
    $isCurrentMonth = $monthStart->isSameMonth($this->today());
    $hiddenPastDays = $isCurrentMonth && ! $showPastDays ? $monthDaysWithEvents->filter(fn ($events, $date) => $date < $today)->count() : 0;
    $agendaDays = $hiddenPastDays > 0 ? $monthDaysWithEvents->filter(fn ($events, $date) => $date >= $today) : $monthDaysWithEvents;
@endphp

<div class="space-y-5">
    {{-- Header --}}
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h2 class="page-title">{{ __('messages.calendar') }}</h2>
            <p class="text-sm text-zinc-500 mt-1">{{ __('messages.calendar_subtitle') }}</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" wire:click="previousMonth" class="btn-icon border border-[var(--surface-border)]" aria-label="{{ __('messages.previous_month') }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </button>
            <p class="min-w-40 text-center text-base font-bold capitalize">{{ $monthStart->locale(app()->getLocale())->isoFormat('MMMM YYYY') }}</p>
            <button type="button" wire:click="nextMonth" class="btn-icon border border-[var(--surface-border)]" aria-label="{{ __('messages.next_month') }}">
                <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
            </button>
            <button type="button" wire:click="goToToday" class="btn btn-ghost py-2 text-xs">{{ __('messages.today') }}</button>
        </div>
    </div>

    {{-- Filters + legend --}}
    <div class="flex flex-wrap items-center gap-2">
        <div class="flex gap-1 p-1 rounded-xl bg-zinc-500/10 overflow-x-auto">
            @foreach (['all', 'requests', 'movies', 'series'] as $filterKey)
                <button type="button" wire:click="$set('filter', '{{ $filterKey }}')"
                        @class(['px-3 py-1.5 text-xs font-semibold rounded-lg whitespace-nowrap transition cursor-pointer', 'bg-[var(--surface-strong)] shadow text-core-text' => $filter === $filterKey, 'text-zinc-500' => $filter !== $filterKey])>
                    {{ __('messages.calendar_filter_'.$filterKey) }}
                </button>
            @endforeach
        </div>
        <div class="ml-auto flex items-center gap-3 text-[11px] text-zinc-500">
            <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm" style="background: var(--series-2)"></span>{{ __('messages.movie_short') }}</span>
            <span class="inline-flex items-center gap-1.5"><span class="w-2.5 h-2.5 rounded-sm" style="background: var(--series-1)"></span>{{ __('messages.episode_short') }}</span>
            <span class="inline-flex items-center gap-1.5"><svg class="w-3 h-3 text-amber-500" viewBox="0 0 20 20" fill="currentColor"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>{{ __('messages.requested') }}</span>
        </div>
    </div>

    <div class="grid grid-cols-1 xl:grid-cols-[1fr_22rem] gap-5 items-start" wire:loading.class="opacity-60" wire:target="previousMonth,nextMonth,goToToday,filter">
        {{-- Month grid (tablet / desktop) --}}
        <section class="hidden md:block card overflow-hidden">
            <div class="grid grid-cols-7 border-b border-[var(--surface-border)]">
                @foreach (range(0, 6) as $weekday)
                    <div class="px-3 py-2 text-[11px] font-bold uppercase tracking-wider text-zinc-400">{{ $gridStart->addDays($weekday)->locale(app()->getLocale())->isoFormat('ddd') }}</div>
                @endforeach
            </div>
            <div class="grid grid-cols-7">
                @foreach ($days as $day)
                    @php
                        $date = $day->toDateString();
                        $dayEvents = $byDay[$date] ?? [];
                        $inMonth = $day->isSameMonth($monthStart);
                        $isToday = $date === $today;
                        $isSelected = $date === $selectedDay;
                    @endphp
                    <button type="button" wire:key="day-{{ $date }}" wire:click="selectDay('{{ $date }}')"
                            @class([
                                'relative min-h-28 p-2 flex flex-col items-stretch justify-start text-left border-b border-r border-[var(--surface-border)] transition cursor-pointer [&:nth-child(7n)]:border-r-0',
                                'bg-core-primary/[0.07]' => $isSelected,
                                'hover:bg-zinc-500/[0.04]' => ! $isSelected,
                                'opacity-45' => ! $inMonth,
                            ])>
                        <span @class([
                            'self-start inline-flex items-center justify-center w-7 h-7 rounded-full text-xs font-bold tabular-nums',
                            'bg-core-primary text-white dark:text-zinc-950' => $isToday,
                            'text-core-text' => ! $isToday,
                        ])>{{ $day->day }}</span>
                        <div class="mt-1 space-y-1">
                            @foreach (array_slice($dayEvents, 0, 3) as $event)
                                <div class="flex items-center gap-1.5 px-1.5 py-1 rounded-md text-[11px] leading-tight bg-zinc-500/[0.07]">
                                    <span class="w-1.5 self-stretch rounded-full shrink-0" style="background: {{ $event['type'] === 'movie' ? 'var(--series-2)' : 'var(--series-1)' }}"></span>
                                    <span class="truncate font-medium">{{ $event['title'] }}</span>
                                    @if ($event['requested'])
                                        <svg class="w-3 h-3 text-amber-500 shrink-0 ml-auto" viewBox="0 0 20 20" fill="currentColor"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                                    @elseif ($event['available'])
                                        <svg class="w-3 h-3 text-emerald-500 shrink-0 ml-auto" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="3" d="M5 13l4 4L19 7"/></svg>
                                    @endif
                                </div>
                            @endforeach
                            @if (count($dayEvents) > 3)
                                <p class="px-1.5 text-[11px] font-semibold text-zinc-500">{{ __('messages.and_more', ['count' => count($dayEvents) - 3]) }}</p>
                            @endif
                        </div>
                    </button>
                @endforeach
            </div>
        </section>

        {{-- Selected day (desktop side panel) --}}
        <section class="hidden md:block card p-4 xl:sticky xl:top-4">
            <h3 class="font-bold capitalize">{{ $selectedDay ? \Carbon\CarbonImmutable::parse($selectedDay)->locale(app()->getLocale())->isoFormat('dddd D MMMM') : '' }}</h3>
            <p class="text-xs text-zinc-500 mb-3">{{ trans_choice('messages.releases_count', count($selectedEvents), ['count' => count($selectedEvents)]) }}</p>
            <div class="space-y-2">
                @forelse ($selectedEvents as $event)
                    @include('livewire.partials.calendar-event', ['event' => $event])
                @empty
                    <p class="py-8 text-center text-sm text-zinc-500">{{ __('messages.calendar_day_empty') }}</p>
                @endforelse
            </div>
        </section>

        {{-- Agenda (mobile) --}}
        <section class="md:hidden space-y-5">
            @if ($hiddenPastDays > 0)
                <button type="button" wire:click="$set('showPastDays', true)" class="btn btn-ghost w-full text-xs">{{ trans_choice('messages.show_past_days', $hiddenPastDays, ['count' => $hiddenPastDays]) }}</button>
            @endif
            @forelse ($agendaDays as $date => $dayEvents)
                @php $day = \Carbon\CarbonImmutable::parse($date); @endphp
                <div wire:key="agenda-{{ $date }}">
                    <div class="flex items-baseline gap-2 mb-2 px-1">
                        <span @class(['text-2xl font-black tabular-nums', 'text-core-primary' => $date === $today])>{{ $day->day }}</span>
                        <span class="text-sm font-semibold capitalize text-zinc-500">{{ $day->locale(app()->getLocale())->isoFormat('dddd') }}</span>
                        @if ($date === $today)
                            <span class="px-1.5 py-0.5 rounded-md bg-core-primary/15 text-core-primary text-[10px] font-bold uppercase">{{ __('messages.today') }}</span>
                        @endif
                    </div>
                    <div class="space-y-2">
                        @foreach ($dayEvents as $event)
                            @include('livewire.partials.calendar-event', ['event' => $event])
                        @endforeach
                    </div>
                </div>
            @empty
                <div class="card p-10 text-center text-sm text-zinc-500">{{ __('messages.calendar_month_empty') }}</div>
            @endforelse
        </section>
    </div>

    <livewire:components.media-details />
</div>

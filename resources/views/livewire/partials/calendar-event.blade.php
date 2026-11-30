{{-- One release in the calendar side panel / mobile agenda. Expects $event (see ReleaseCalendar). --}}
@php $canOpen = in_array($event['source'], ['radarr', 'sonarr'], true) && $event['arrId']; @endphp

<div @if ($canOpen) role="button" tabindex="0" wire:click="openDetails('{{ $event['source'] }}', {{ (int) $event['arrId'] }}, @js($event['title']))" @endif
     wire:key="event-{{ $event['id'] }}"
     @class(['flex gap-3 p-2.5 rounded-2xl border border-[var(--surface-border)] bg-[var(--surface)] transition', 'cursor-pointer hover:border-core-primary/40 hover:bg-core-primary/[0.04]' => $canOpen])>
    <div class="relative w-12 aspect-[2/3] rounded-lg overflow-hidden bg-zinc-500/15 shrink-0">
        @if ($event['poster'])
            <img src="{{ $event['poster'] }}" alt="" loading="lazy" onerror="this.remove()" class="w-full h-full object-cover">
        @endif
        <span class="absolute inset-x-0 bottom-0 h-1" style="background: {{ $event['type'] === 'movie' ? 'var(--series-2)' : 'var(--series-1)' }}"></span>
    </div>
    <div class="flex-1 min-w-0">
        <div class="flex items-start gap-2">
            <p class="flex-1 text-sm font-semibold leading-snug line-clamp-2">{{ $event['title'] }}</p>
            @if ($event['time'])
                <span class="text-[11px] font-semibold text-zinc-500 tabular-nums shrink-0">{{ $event['time'] }}</span>
            @endif
        </div>
        <p class="text-xs text-zinc-500 truncate">{{ $event['subtitle'] }}</p>
        <div class="mt-1.5 flex flex-wrap items-center gap-1">
            @if ($event['requested'])
                <span class="inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-amber-500/15 text-amber-600 dark:text-amber-400">
                    <svg class="w-3 h-3" viewBox="0 0 20 20" fill="currentColor"><path d="M9.049 2.927c.3-.921 1.603-.921 1.902 0l1.07 3.292a1 1 0 00.95.69h3.462c.969 0 1.371 1.24.588 1.81l-2.8 2.034a1 1 0 00-.364 1.118l1.07 3.292c.3.921-.755 1.688-1.54 1.118l-2.8-2.034a1 1 0 00-1.175 0l-2.8 2.034c-.784.57-1.838-.197-1.539-1.118l1.07-3.292a1 1 0 00-.364-1.118L2.98 8.72c-.783-.57-.38-1.81.588-1.81h3.461a1 1 0 00.951-.69l1.07-3.292z"/></svg>
                    {{ $event['requestedBy'] ? __('messages.requested_by_user', ['user' => $event['requestedBy']]) : __('messages.requested') }}
                </span>
            @endif
            @if ($event['available'])
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-emerald-500/15 text-emerald-600 dark:text-emerald-400">{{ __('messages.available') }}</span>
            @elseif ($event['source'] === 'jellyseerr')
                <span class="px-1.5 py-0.5 rounded-md text-[10px] font-bold bg-zinc-500/15 text-zinc-500">{{ __('messages.not_in_library') }}</span>
            @endif
            <img src="/assets/services/{{ $event['source'] }}.svg" alt="{{ ucfirst($event['source']) }}" title="{{ ucfirst($event['source']) }}" class="w-3.5 h-3.5 ml-auto opacity-80">
        </div>
    </div>
</div>

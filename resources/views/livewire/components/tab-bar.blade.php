<?php

use App\Livewire\Actions\Logout;
use Livewire\Component;

new class extends Component {
    public function logout(Logout $logout)
    {
        return $logout();
    }
};

?>

@php
    use App\Support\Navigation;

    $mainItems = array_map(fn ($route) => Navigation::find($route), ['dashboard', 'media', 'requests', 'torrents']);
    $mainRoutes = array_column($mainItems, 'route');
    $secondaryItems = array_values(array_filter(Navigation::flat(), fn ($item) => ! in_array($item['route'], $mainRoutes, true)));
    $isSecondaryActive = collect($secondaryItems)->contains(fn ($item) => request()->routeIs($item['route']));
@endphp

<nav x-data="{ menuOpen: false }" @keydown.escape.window="menuOpen = false" class="lg:hidden fixed inset-x-0 bottom-0 z-40">
    {{-- More sheet --}}
    <div x-show="menuOpen" x-cloak class="fixed inset-0 bg-zinc-950/40 backdrop-blur-sm" @click="menuOpen = false"
         x-transition:enter="transition-opacity duration-200" x-transition:enter-start="opacity-0" x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity duration-150" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"></div>

    <div x-show="menuOpen" x-cloak
         x-transition:enter="transition ease-out duration-250" x-transition:enter-start="opacity-0 translate-y-6" x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150" x-transition:leave-start="opacity-100 translate-y-0" x-transition:leave-end="opacity-0 translate-y-6"
         class="absolute inset-x-3 bottom-full mb-3 card-solid p-2 shadow-2xl">
        <div class="mx-auto mt-1 mb-2 h-1 w-10 rounded-full bg-zinc-300 dark:bg-zinc-700"></div>
        <div class="grid grid-cols-3 gap-1">
            @foreach ($secondaryItems as $item)
                @php $active = request()->routeIs($item['route']); @endphp
                <a href="{{ route($item['route']) }}" wire:navigate @click="menuOpen = false"
                   @class(['flex flex-col items-center gap-1.5 rounded-xl py-3.5 text-[11px] font-semibold transition', 'bg-core-primary/10 text-core-primary' => $active, 'text-zinc-600 dark:text-zinc-300 active:bg-zinc-500/10' => ! $active])>
                    <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $item['icon'] }}"/></svg>
                    {{ __($item['label']) }}
                </a>
            @endforeach
            <button type="button" x-data="installPrompt" x-show="available" x-cloak @click="install(); menuOpen = false" class="flex flex-col items-center gap-1.5 rounded-xl py-3.5 text-[11px] font-semibold text-core-primary active:bg-core-primary/10 cursor-pointer">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                {{ __('messages.install_app') }}
            </button>
            <button type="button" wire:click="logout" class="flex flex-col items-center gap-1.5 rounded-xl py-3.5 text-[11px] font-semibold text-red-500 active:bg-red-500/10 cursor-pointer">
                <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                {{ __('messages.logout') }}
            </button>
        </div>
    </div>

    {{-- Tab bar docked to the bottom edge; its background extends under the iOS home indicator --}}
    <div class="relative grid grid-cols-5 h-[3.25rem] px-1 box-content pb-[var(--tabbar-inset)] bg-[var(--surface-strong)]/95 backdrop-blur-xl border-t border-[var(--surface-border)] shadow-[0_-8px_30px_-12px_rgb(0_0_0/0.25)]">
        @foreach ($mainItems as $item)
            @php $active = request()->routeIs($item['route']); @endphp
            <a href="{{ route($item['route']) }}" wire:navigate.hover
               @class(['relative flex flex-col items-center justify-center gap-0.5 transition-colors', 'text-core-primary' => $active, 'text-zinc-400' => ! $active])>
                @if ($active)
                    <span class="absolute inset-x-2 inset-y-1 rounded-xl bg-core-primary/10"></span>
                @endif
                <svg class="relative w-[22px] h-[22px]" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="{{ $active ? '2.2' : '1.8' }}" d="{{ $item['icon'] }}"/></svg>
                <span class="relative text-[10px] font-semibold truncate max-w-full px-1">{{ __(match ($item['route']) { 'media' => 'messages.nav_short_media', 'dashboard' => 'messages.nav_short_dashboard', default => $item['label'] }) }}</span>
            </a>
        @endforeach

        <button type="button" @click="menuOpen = !menuOpen"
                @class(['relative flex flex-col items-center justify-center gap-0.5 transition-colors cursor-pointer', 'text-core-primary' => $isSecondaryActive, 'text-zinc-400' => ! $isSecondaryActive])
                :class="menuOpen && '!text-core-primary'">
            <svg class="relative w-[22px] h-[22px] transition-transform duration-200" :class="menuOpen && 'rotate-90'" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 12h16M4 18h16"/></svg>
            <span class="relative text-[10px] font-semibold">{{ __('messages.more') }}</span>
        </button>
    </div>
</nav>

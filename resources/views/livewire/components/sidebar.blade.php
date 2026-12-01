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

<aside class="hidden lg:flex flex-col w-72 shrink-0 h-full p-4">
    <div class="card flex flex-col h-full px-4 pb-4">
        <a href="{{ route('dashboard') }}" wire:navigate class="h-16 shrink-0 flex items-center gap-3 px-1 -mx-4 pl-5 mb-5 border-b border-[var(--surface-border)]">
            <div class="relative">
                <div class="absolute inset-0 bg-core-primary/40 blur-xl rounded-full"></div>
                <img src="/assets/logo/logo.svg" alt="" class="relative w-10 h-10">
            </div>
            <div class="leading-tight">
                <p class="text-lg font-extrabold tracking-tight">CoreArr</p>
                <p class="text-[11px] font-medium text-zinc-500">{{ __('messages.app_tagline') }}</p>
            </div>
        </a>

        <nav class="flex-1 overflow-y-auto -mx-1 px-1 space-y-6">
            @foreach (\App\Support\Navigation::groups() as $groupLabel => $links)
                <div>
                    <p class="px-3 mb-2 text-[10px] font-bold uppercase tracking-[0.14em] text-zinc-400">{{ __($groupLabel) }}</p>
                    <div class="space-y-0.5">
                        @foreach ($links as $link)
                            @php $active = request()->routeIs($link['route']); @endphp
                            <a href="{{ route($link['route']) }}" wire:navigate.hover
                               @class([
                                   'group relative flex items-center gap-3 px-3 py-2.5 rounded-xl text-sm font-semibold transition-all duration-150',
                                   'text-core-text bg-linear-to-r from-core-primary/15 to-core-secondary/5 shadow-[inset_0_0_0_1px_color-mix(in_oklab,var(--color-core-primary)_20%,transparent)]' => $active,
                                   'text-zinc-500 hover:text-core-text hover:bg-zinc-500/8' => ! $active,
                               ])>
                                @if ($active)
                                    <span class="absolute -left-4 top-1/2 -translate-y-1/2 w-1 h-6 rounded-r-full bg-linear-to-b from-core-primary to-core-secondary"></span>
                                @endif
                                <svg @class(['w-5 h-5 shrink-0 transition-colors', 'text-core-primary' => $active, 'text-zinc-400 group-hover:text-zinc-600 dark:group-hover:text-zinc-300' => ! $active]) fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="{{ $link['icon'] }}"/>
                                </svg>
                                {{ __($link['label']) }}
                            </a>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </nav>

        <div x-data="installPrompt" x-show="available" x-cloak class="mt-4">
            <button type="button" @click="install()" class="w-full flex items-center gap-3 p-3 rounded-xl bg-linear-to-r from-core-primary/15 to-core-secondary/10 border border-core-primary/20 text-left cursor-pointer hover:from-core-primary/25 transition">
                <svg class="w-5 h-5 text-core-primary shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 18h.01M8 21h8a2 2 0 002-2V5a2 2 0 00-2-2H8a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                <span class="min-w-0">
                    <span class="block text-sm font-semibold">{{ __('messages.install_app') }}</span>
                    <span class="block text-[11px] text-zinc-500">{{ __('messages.install_app_hint') }}</span>
                </span>
            </button>
        </div>

        <div class="pt-4 mt-4 border-t border-[var(--surface-border)]">
            <div class="flex items-center gap-3 p-2 rounded-xl hover:bg-zinc-500/8 transition group">
                <a href="{{ route('profile') }}" wire:navigate class="flex items-center gap-3 flex-1 min-w-0">
                    <div class="w-9 h-9 rounded-full bg-linear-to-br from-core-primary to-core-secondary text-white dark:text-zinc-950 text-xs font-bold flex items-center justify-center shrink-0 ring-2 ring-white/40 dark:ring-white/10">
                        {{ auth()->user()->initials() }}
                    </div>
                    <div class="min-w-0">
                        <p class="text-sm font-semibold truncate">{{ auth()->user()->name }}</p>
                        <p class="text-[11px] text-zinc-500 truncate">{{ auth()->user()->email }}</p>
                    </div>
                </a>
                <button wire:click="logout" title="{{ __('messages.logout') }}" aria-label="{{ __('messages.logout') }}"
                        class="btn-icon w-9 h-9 hover:!text-red-500 hover:!bg-red-500/10">
                    <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1"/></svg>
                </button>
            </div>
            <p class="px-2 pt-2 text-[10px] text-zinc-400">{{ config('corearr.version') }}</p>
        </div>
    </div>
</aside>

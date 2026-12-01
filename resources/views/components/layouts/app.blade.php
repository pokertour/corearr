<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ __($title ?? 'messages.dashboard') }} &mdash; CoreArr</title>

    <x-layouts.theme-script />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-layouts.pwa-head />
    @livewireStyles
</head>
<body class="font-display text-core-text bg-core-bg fixed inset-0 overflow-hidden flex">
    <div class="aurora" aria-hidden="true"></div>

    <livewire:components.sidebar />

    <main class="flex-1 min-w-0 flex flex-col h-full relative">
        <header class="sticky top-0 z-30 pt-safe lg:pt-4 lg:pr-4 max-lg:glass max-lg:border-b max-lg:border-[var(--surface-border)]">
            <div class="h-14 lg:h-16 px-4 lg:px-5 flex items-center gap-3 lg:card">
                <a href="{{ route('dashboard') }}" wire:navigate class="lg:hidden shrink-0">
                    <img src="/assets/logo/logo.svg" alt="CoreArr" class="w-8 h-8">
                </a>

                <h1 class="text-lg lg:text-xl font-extrabold tracking-tight truncate">
                    {{ __($title ?? 'CoreArr') }}
                </h1>

                <div class="ml-auto flex items-center gap-1.5">
                    <button type="button" x-data @click="$dispatch('open-command-palette')"
                            class="hidden md:flex items-center gap-2 h-10 pl-3 pr-2 rounded-xl text-sm text-zinc-500 border border-[var(--surface-border)] bg-[var(--surface)] hover:text-core-text transition cursor-pointer w-64">
                        <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                        <span>{{ __('messages.search_anything') }}</span>
                        <kbd class="ml-auto text-[10px] font-semibold px-1.5 py-0.5 rounded-md border border-[var(--surface-border)] bg-zinc-100 dark:bg-white/5">⌘K</kbd>
                    </button>
                    <button type="button" x-data @click="$dispatch('open-command-palette')" class="btn-icon md:hidden" aria-label="{{ __('messages.search_anything') }}">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </button>

                    <livewire:components.notification-center />

                    <button type="button" onclick="toggleCoreArrTheme()" class="btn-icon" aria-label="{{ __('messages.toggle_theme') }}"
                            x-data="{ dark: document.documentElement.classList.contains('dark') }"
                            @corearr-theme-changed.window="dark = $event.detail.dark">
                        <svg x-show="!dark" class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z"/></svg>
                        <svg x-show="dark" x-cloak class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 3v1m0 16v1m9-9h-1M4 12H3m15.364 6.364l-.707-.707M6.343 6.343l-.707-.707m12.728 0l-.707.707M6.343 17.657l-.707.707M16 12a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                    </button>

                    <a href="{{ route('profile') }}" wire:navigate class="lg:hidden ml-1 w-9 h-9 rounded-full bg-linear-to-br from-core-primary to-core-secondary text-white dark:text-zinc-950 text-xs font-bold flex items-center justify-center" aria-label="{{ __('messages.profile') }}">
                        {{ auth()->user()->initials() }}
                    </a>
                </div>
            </div>
        </header>

        <div id="main-scroll" class="flex-1 overflow-y-auto overscroll-contain scroll-smooth">
            <div class="max-w-[1800px] mx-auto px-4 pt-4 lg:pl-0 lg:pr-4 lg:pt-6 pb-[calc(var(--tabbar-height)+1.5rem)] lg:pb-6 animate-fade-up">
                {{ $slot }}
            </div>
        </div>
    </main>

    <livewire:components.tab-bar />

    <x-command-palette />
    <livewire:components.action-runner />

    @livewireScripts
    <livewire:components.toast />
</body>
</html>

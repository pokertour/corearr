@inject('mediaStack', 'App\Services\MediaStack\MediaStackService')

@php
    $backdropUrl = rescue(fn () => $mediaStack->getRandomBackdropUrl(), null, report: false);
@endphp

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="antialiased">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>{{ $title ?? 'CoreArr' }} &mdash; CoreArr</title>

    <x-layouts.theme-script />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <x-layouts.pwa-head />
    @livewireStyles
</head>

<body class="font-display text-core-text bg-core-bg min-h-dvh overflow-x-hidden">
    <div class="aurora" aria-hidden="true"></div>

    <div class="min-h-dvh grid lg:grid-cols-[1.1fr_1fr]">
        {{-- Hero (desktop) --}}
        <aside class="relative hidden lg:flex flex-col justify-between p-12 overflow-hidden">
            @if ($backdropUrl)
                <img src="{{ $backdropUrl }}" alt="" class="absolute inset-0 w-full h-full object-cover scale-105" loading="eager">
            @endif
            <div class="absolute inset-0 bg-linear-to-br from-zinc-950/90 via-zinc-950/70 to-sky-950/60"></div>
            <div class="absolute inset-0 grid-pattern opacity-40"></div>

            <div class="relative flex items-center gap-3">
                <img src="/assets/logo/logo.svg" alt="" class="w-11 h-11 drop-shadow-lg">
                <span class="text-xl font-extrabold tracking-tight text-white">CoreArr</span>
            </div>

            <div class="relative max-w-md space-y-5">
                <h1 class="text-5xl font-black tracking-tight leading-[1.05] text-white">
                    {{ __('messages.guest_hero_title') }}
                </h1>
                <p class="text-lg text-zinc-300/90 leading-relaxed">{{ __('messages.guest_hero_subtitle') }}</p>
                <div class="flex flex-wrap gap-2 pt-2">
                    @foreach (['Sonarr', 'Radarr', 'Prowlarr', 'qBittorrent', 'Jellyseerr', 'Jellyfin', 'Emby'] as $serviceName)
                        <span class="px-3 py-1 rounded-full text-xs font-semibold text-white/80 bg-white/10 border border-white/10 backdrop-blur">{{ $serviceName }}</span>
                    @endforeach
                </div>
            </div>

            <p class="relative text-xs text-zinc-400">{{ config('corearr.version') }}</p>
        </aside>

        {{-- Form --}}
        <main class="relative flex items-center justify-center px-4 py-10 sm:px-8 pt-safe pb-safe">
            @if ($backdropUrl)
                <div class="lg:hidden fixed inset-0 -z-10">
                    <img src="{{ $backdropUrl }}" alt="" class="w-full h-full object-cover opacity-30">
                    <div class="absolute inset-0 bg-linear-to-b from-core-bg/40 via-core-bg/85 to-core-bg"></div>
                </div>
            @endif

            <div class="w-full max-w-md animate-fade-up">
                {{ $slot }}
            </div>
        </main>
    </div>

    @livewireScripts
    <livewire:components.toast />
</body>

</html>

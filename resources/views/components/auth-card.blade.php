@props(['title', 'subtitle' => null])

<div {{ $attributes->merge(['class' => 'card p-7 sm:p-9 shadow-2xl']) }}>
    <div class="flex flex-col items-center text-center mb-8">
        <div class="relative mb-5">
            <div class="absolute inset-0 rounded-full bg-core-primary/30 blur-2xl"></div>
            <img src="/assets/logo/logo.svg" alt="CoreArr" class="relative w-16 h-16 drop-shadow-lg">
        </div>
        <h2 class="text-2xl font-extrabold tracking-tight">{{ $title }}</h2>
        @if ($subtitle)
            <p class="mt-2 text-sm text-zinc-500 max-w-xs">{{ $subtitle }}</p>
        @endif
    </div>

    @session('status')
        <div class="mb-6 flex items-start gap-3 rounded-xl border border-emerald-500/20 bg-emerald-500/10 p-4 text-sm font-medium text-emerald-700 dark:text-emerald-300">
            <svg class="w-5 h-5 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
            <span>{{ $value }}</span>
        </div>
    @endsession

    {{ $slot }}
</div>

<?php

use Livewire\Attributes\Reactive;
use Livewire\Component;

new class extends Component {
    public string $serviceId = '';

    public string $label = '';

    public string $iconPath = '';

    public string $iconBgClass = '';

    public string $iconTextClass = '';

    public string $hoverBorderClass = '';

    #[Reactive]
    public int|string $count = 0;

    #[Reactive]
    public string $health = 'OK';
};

?>

<div class="stat-tile card card-interactive p-4 sm:p-5 relative overflow-hidden group h-full">
    <div class="absolute -top-10 -right-10 w-28 h-28 rounded-full {{ $iconBgClass }} blur-2xl opacity-70 group-hover:opacity-100 transition"></div>
    <div class="relative flex items-center justify-between gap-2">
        <span class="text-[10px] font-bold text-zinc-400 uppercase tracking-[0.12em] truncate">{{ $serviceId }}</span>
        <div class="w-9 h-9 rounded-xl {{ $iconBgClass }} flex items-center justify-center {{ $iconTextClass }} shrink-0 group-hover:scale-110 transition-transform">
            <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $iconPath }}" /></svg>
        </div>
    </div>
    <div class="relative mt-3 flex items-baseline gap-2">
        <p class="text-2xl sm:text-3xl font-black tracking-tight tabular-nums">{{ $count }}</p>
        <span @class(['inline-flex items-center gap-1 px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase', 'bg-emerald-500/10 text-emerald-500' => $health === 'OK', 'bg-amber-500/10 text-amber-500' => $health !== 'OK'])>
            <span @class(['w-1.5 h-1.5 rounded-full', 'bg-emerald-500' => $health === 'OK', 'bg-amber-500 animate-pulse' => $health !== 'OK'])></span>{{ $health }}
        </span>
    </div>
    <p class="relative text-xs sm:text-sm font-medium text-zinc-500 truncate">{{ $label }}</p>
</div>

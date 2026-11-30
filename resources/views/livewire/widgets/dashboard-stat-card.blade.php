<?php

use Livewire\Attributes\Reactive;
use Livewire\Component;

new class extends Component {
    public string $source = '';

    public string $label = '';

    #[Reactive]
    public mixed $valueDisplay = null;

    public string $iconPath = '';

    public string $color = 'blue';
};

?>

@php
    $isCorePrimary = $color === 'core-primary';
    $iconBgClass = $isCorePrimary ? 'bg-core-primary/10' : 'bg-' . $color . '-500/10';
    $iconTextClass = $isCorePrimary ? 'text-core-primary' : 'text-' . $color . '-500';
    $hoverBorderClass = $isCorePrimary ? 'hover:border-core-primary/50' : 'hover:border-' . $color . '-500/50';
@endphp
<div class="stat-tile card card-interactive p-4 sm:p-5 relative overflow-hidden group h-full">
    <div class="absolute -top-10 -right-10 w-28 h-28 rounded-full {{ $iconBgClass }} blur-2xl opacity-70 group-hover:opacity-100 transition"></div>
    <div class="relative flex items-center justify-between gap-2">
        <span class="text-[10px] font-bold text-zinc-400 uppercase tracking-[0.12em] truncate">{{ $source }}</span>
        <div class="w-9 h-9 rounded-xl {{ $iconBgClass }} flex items-center justify-center {{ $iconTextClass }} shrink-0 group-hover:scale-110 transition-transform">
            <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $iconPath }}" /></svg>
        </div>
    </div>
    <p class="relative mt-3 text-2xl sm:text-3xl font-black tracking-tight tabular-nums truncate">{{ $valueDisplay }}</p>
    <p class="relative text-xs sm:text-sm font-medium text-zinc-500 truncate">{{ $label }}</p>
</div>

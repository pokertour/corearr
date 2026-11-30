@props(['service', 'size' => 'w-11 h-11'])

@php $meta = \App\Support\ServiceMeta::get($service); @endphp

@if ($meta['logo'])
    <div {{ $attributes->merge(['class' => "$size rounded-2xl bg-white dark:bg-white/[0.06] ring-1 ring-black/5 dark:ring-white/10 shadow-sm flex items-center justify-center shrink-0 p-2"]) }}>
        <img src="{{ $meta['logo'] }}" alt="{{ $meta['label'] }}" class="w-full h-full object-contain" loading="lazy">
    </div>
@else
    <div {{ $attributes->merge(['class' => "$size rounded-2xl bg-linear-to-br {$meta['color']} text-white font-black text-sm flex items-center justify-center shadow-lg shrink-0"]) }}>{{ $meta['letter'] }}</div>
@endif

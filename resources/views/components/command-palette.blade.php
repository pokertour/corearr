@php
    $paletteItems = collect(\App\Support\Navigation::flat())
        ->map(fn (array $item) => [
            'id' => 'nav-'.$item['route'],
            'label' => __($item['label']),
            'group' => __('messages.navigation'),
            'icon' => $item['icon'],
            'href' => route($item['route'], absolute: false),
            'keywords' => $item['route'],
        ])
        ->merge(rescue(function () {
            $runner = app(\App\Services\MediaStack\StackActionService::class);
            $services = $runner->configuredServices();

            return collect(\App\Enums\StackAction::cases())
                ->filter(fn ($action) => $runner->isAvailable($action, $services))
                ->map(fn ($action) => [
                    'id' => 'stack-'.$action->value,
                    'label' => \App\Support\ServiceMeta::get($action->service())['label'].' · '.$action->label(),
                    'group' => __('messages.quick_actions'),
                    'icon' => $action->icon(),
                    'action' => 'stack',
                    'value' => $action->value,
                    'confirm' => $action->needsConfirmation() ? __('messages.action_confirm', ['action' => $action->label()]) : null,
                    'keywords' => $action->service().' scan sync '.$action->description(),
                ])
                ->values();
        }, collect(), report: false))
        ->push([
            'id' => 'theme',
            'label' => __('messages.toggle_theme'),
            'group' => __('messages.actions'),
            'icon' => 'M20.354 15.354A9 9 0 018.646 3.646 9.003 9.003 0 0012 21a9.003 9.003 0 008.354-5.646z',
            'action' => 'theme',
            'keywords' => 'dark light mode sombre clair',
        ])
        ->push([
            'id' => 'logout',
            'label' => __('messages.logout'),
            'group' => __('messages.actions'),
            'icon' => 'M17 16l4-4m0 0l-4-4m4 4H7m6 4v1a3 3 0 01-3 3H6a3 3 0 01-3-3V7a3 3 0 013-3h4a3 3 0 013 3v1',
            'action' => 'logout',
            'keywords' => 'logout sign out déconnexion',
        ])
        ->values();
@endphp

<script>
    window.CoreArr = window.CoreArr || {};
    window.CoreArr.i18n = @js([
        'pushEnabled' => __('messages.push_enabled'),
        'pushDisabled' => __('messages.push_disabled'),
        'pushError' => __('messages.push_error'),
        'pushDenied' => __('messages.push_denied'),
        'pushTestSent' => __('messages.push_test_sent'),
        'searchLibraryFor' => __('messages.search_library_for'),
        'search' => __('messages.search'),
    ]);
</script>

<form id="command-palette-logout" method="POST" action="{{ route('logout') }}" class="hidden">@csrf</form>

<div x-data="commandPalette(@js($paletteItems))" @open-command-palette.window="show()" @keydown.escape.window="close()" @keydown.window="onKeydown($event)">
    <div x-show="open" x-cloak class="fixed inset-0 z-[70] flex items-start justify-center px-3 pt-[12vh]" role="dialog" aria-modal="true">
        <div class="absolute inset-0 bg-zinc-950/50 backdrop-blur-sm" @click="close()"
             x-show="open" x-transition.opacity></div>

        <div class="relative w-full max-w-xl card-solid shadow-2xl overflow-hidden"
             x-show="open"
             x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 scale-95 -translate-y-2" x-transition:enter-end="opacity-100 scale-100 translate-y-0">
            <div class="flex items-center gap-3 px-4 border-b border-[var(--surface-border)]">
                <svg class="w-5 h-5 text-zinc-400 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input x-ref="input" x-model="query" @input="active = 0"
                       @keydown.arrow-down.prevent="move(1)" @keydown.arrow-up.prevent="move(-1)" @keydown.enter.prevent="run()"
                       type="text" class="flex-1 h-14 bg-transparent outline-none text-base placeholder:text-zinc-400" placeholder="{{ __('messages.command_palette_placeholder') }}" autocomplete="off">
                <kbd class="text-[10px] font-semibold px-1.5 py-0.5 rounded-md border border-[var(--surface-border)] text-zinc-400">ESC</kbd>
            </div>

            <ul x-ref="list" class="max-h-[50vh] overflow-y-auto p-2">
                <template x-for="(item, index) in results" :key="item.id">
                    <li>
                        <button type="button" :data-index="index" @click="run(item)" @mousemove="active = index"
                                class="w-full flex items-center gap-3 px-3 py-2.5 rounded-xl text-left text-sm cursor-pointer"
                                :class="active === index ? 'bg-core-primary/10 text-core-text' : 'text-zinc-600 dark:text-zinc-300'">
                            <span class="w-8 h-8 rounded-lg flex items-center justify-center shrink-0" :class="active === index ? 'bg-core-primary text-white dark:text-zinc-950' : 'bg-zinc-500/10'">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" :d="item.icon"/></svg>
                            </span>
                            <span class="flex-1 font-medium truncate" x-text="item.label"></span>
                            <span class="text-[10px] uppercase tracking-wider text-zinc-400" x-text="item.group"></span>
                        </button>
                    </li>
                </template>
                <li x-show="results.length === 0" class="px-3 py-10 text-center text-sm text-zinc-500">{{ __('messages.command_palette_empty') }}</li>
            </ul>
        </div>
    </div>
</div>

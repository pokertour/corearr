<?php

use App\Enums\StackAction;
use App\Services\MediaStack\StackActionService;
use App\Support\ServiceMeta;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('components.layouts.app')] #[Title('messages.actions_center')] class extends Component {
    public ?string $lastAction = null;

    #[Computed]
    public function services()
    {
        return app(StackActionService::class)->configuredServices();
    }

    #[Computed]
    public function overview(): array
    {
        return app(StackActionService::class)->overview();
    }

    #[Computed]
    public function commands(): array
    {
        return app(StackActionService::class)->recentCommands();
    }

    #[Computed]
    public function speedLimitEnabled(): ?bool
    {
        return $this->services->has('qbittorrent') ? app(StackActionService::class)->qbitSpeedLimitEnabled() : null;
    }

    /**
     * @return array<string, array<int, StackAction>>
     */
    #[Computed]
    public function availableGroups(): array
    {
        $runner = app(StackActionService::class);

        return collect(StackAction::grouped())
            ->map(fn (array $actions) => array_values(array_filter($actions, fn (StackAction $action) => $runner->isAvailable($action, $this->services))))
            ->filter()
            ->all();
    }

    public function run(string $action, StackActionService $runner): void
    {
        $stackAction = StackAction::tryFrom($action);
        abort_if($stackAction === null, 404);

        $result = $runner->run($stackAction);
        $this->lastAction = $stackAction->value;

        unset($this->commands, $this->speedLimitEnabled);

        $this->dispatch('notify', title: $result['message'], type: $result['success'] ? 'success' : 'error');
    }

    public function refreshStatus(): void
    {
        Cache::forget('corearr:stack_overview:v1');
        unset($this->overview, $this->commands, $this->speedLimitEnabled);
    }

    public function serviceMeta(string $service): array
    {
        return ServiceMeta::get($service === 'mediaserver' ? ($this->services->has('jellyfin') ? 'jellyfin' : 'emby') : $service);
    }

    public function relativeTime(?string $date): string
    {
        return $date ? Carbon::parse($date)->diffForHumans() : '—';
    }
};

?>

<div class="space-y-8">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h2 class="page-title">{{ __('messages.actions_center') }}</h2>
            <p class="text-sm text-zinc-500 mt-1">{{ __('messages.actions_center_subtitle') }}</p>
        </div>
        <button wire:click="refreshStatus" class="btn btn-ghost self-start md:self-auto">
            <svg wire:loading.class="animate-spin" wire:target="refreshStatus" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
            {{ __('messages.refresh') }}
        </button>
    </div>

    @if ($this->services->isEmpty())
        <div class="card p-10 text-center">
            <p class="font-semibold">{{ __('messages.no_services_configured') }}</p>
            <a href="{{ route('settings') }}" wire:navigate class="btn btn-primary mt-5">{{ __('messages.go_to_settings') }}</a>
        </div>
    @else
        {{-- Status --}}
        <section class="space-y-3">
            <h3 class="text-[11px] font-bold uppercase tracking-[0.14em] text-zinc-400">{{ __('messages.services_status') }}</h3>
            <div class="grid grid-cols-2 md:grid-cols-3 xl:grid-cols-6 gap-3">
                @foreach ($this->overview as $service => $status)
                    @php $meta = $this->serviceMeta($service); $issues = count($status['health']); @endphp
                    <div class="card p-4" wire:key="status-{{ $service }}">
                        <div class="flex items-center gap-3">
                            <div class="w-9 h-9 rounded-xl bg-linear-to-br {{ $meta['color'] }} text-white text-xs font-black flex items-center justify-center shrink-0">{{ $meta['letter'] }}</div>
                            <div class="min-w-0">
                                <p class="text-sm font-bold truncate">{{ $meta['label'] }}</p>
                                <p class="text-[11px] text-zinc-500 font-mono truncate">{{ $status['version'] ? 'v'.ltrim($status['version'], 'v') : '—' }}</p>
                            </div>
                        </div>
                        <div class="mt-3 flex items-center gap-1.5 text-xs font-semibold">
                            @if (! $status['online'])
                                <span class="w-2 h-2 rounded-full bg-rose-500"></span><span class="text-rose-500">{{ __('messages.offline') }}</span>
                            @elseif ($issues > 0)
                                <span class="w-2 h-2 rounded-full bg-amber-500 animate-pulse"></span><span class="text-amber-500">{{ trans_choice('messages.health_issues_count', $issues, ['count' => $issues]) }}</span>
                            @else
                                <span class="w-2 h-2 rounded-full bg-emerald-500"></span><span class="text-emerald-500">{{ __('messages.healthy') }}</span>
                            @endif
                        </div>
                    </div>
                @endforeach
            </div>

            @php $allIssues = collect($this->overview)->flatMap(fn ($status, $service) => collect($status['health'])->map(fn ($issue) => $issue + ['service' => $service])); @endphp
            @if ($allIssues->isNotEmpty())
                <div class="card p-4 space-y-2">
                    @foreach ($allIssues as $issue)
                        <div class="flex items-start gap-3 text-sm">
                            <span @class(['mt-0.5 px-1.5 py-0.5 rounded-md text-[10px] font-bold uppercase shrink-0', 'bg-rose-500/10 text-rose-500' => $issue['type'] === 'error', 'bg-amber-500/10 text-amber-500' => $issue['type'] !== 'error'])>{{ $this->serviceMeta($issue['service'])['label'] }}</span>
                            <p class="text-zinc-600 dark:text-zinc-300">{{ $issue['message'] }}</p>
                        </div>
                    @endforeach
                </div>
            @endif
        </section>

        <div class="grid grid-cols-1 xl:grid-cols-3 gap-6 items-start">
            {{-- Actions --}}
            <section class="xl:col-span-2 space-y-3">
                <h3 class="text-[11px] font-bold uppercase tracking-[0.14em] text-zinc-400">{{ __('messages.quick_actions') }}</h3>
                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    @foreach ($this->availableGroups as $service => $actions)
                        @php $meta = $this->serviceMeta($service); @endphp
                        <div class="card p-4 sm:p-5" wire:key="group-{{ $service }}">
                            <div class="flex items-center gap-3 mb-3">
                                <div class="w-9 h-9 rounded-xl bg-linear-to-br {{ $meta['color'] }} text-white text-xs font-black flex items-center justify-center">{{ $meta['letter'] }}</div>
                                <p class="font-bold flex-1">{{ $meta['label'] }}</p>
                                @if ($service === 'qbittorrent' && $this->speedLimitEnabled !== null)
                                    <span @class(['px-2 py-0.5 rounded-full text-[10px] font-bold uppercase', 'bg-amber-500/10 text-amber-500' => $this->speedLimitEnabled, 'bg-zinc-500/10 text-zinc-500' => ! $this->speedLimitEnabled])>
                                        {{ $this->speedLimitEnabled ? __('messages.alt_speed_on') : __('messages.alt_speed_off') }}
                                    </span>
                                @endif
                            </div>
                            <div class="space-y-1">
                                @foreach ($actions as $action)
                                    <button type="button" wire:key="action-{{ $action->value }}"
                                            wire:click="run('{{ $action->value }}')"
                                            @if ($action->needsConfirmation()) wire:confirm="{{ __('messages.action_confirm', ['action' => $action->label()]) }}" @endif
                                            wire:loading.attr="disabled" wire:target="run('{{ $action->value }}')"
                                            class="group w-full flex items-center gap-3 p-2.5 -mx-1 rounded-xl text-left hover:bg-zinc-500/8 transition cursor-pointer disabled:opacity-60">
                                        <span class="w-8 h-8 rounded-lg bg-core-primary/10 text-core-primary flex items-center justify-center shrink-0 group-hover:bg-core-primary group-hover:text-white dark:group-hover:text-zinc-950 transition">
                                            <svg wire:loading.remove wire:target="run('{{ $action->value }}')" class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $action->icon() }}"/></svg>
                                            <svg wire:loading wire:target="run('{{ $action->value }}')" class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                        </span>
                                        <span class="flex-1 min-w-0">
                                            <span class="block text-sm font-semibold">{{ $action->label() }}</span>
                                            <span class="block text-xs text-zinc-500">{{ $action->description() }}</span>
                                        </span>
                                        <svg class="w-4 h-4 text-zinc-400 opacity-0 group-hover:opacity-100 transition" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            </section>

            {{-- Task queue --}}
            <section class="space-y-3" wire:poll.10s.visible>
                <h3 class="text-[11px] font-bold uppercase tracking-[0.14em] text-zinc-400">{{ __('messages.task_queue') }}</h3>
                <div class="card overflow-hidden">
                    <ul class="divide-y divide-[var(--surface-border)]">
                        @forelse ($this->commands as $command)
                            <li class="flex items-center gap-3 px-4 py-3">
                                <span @class([
                                    'w-2 h-2 rounded-full shrink-0',
                                    'bg-sky-500 animate-pulse' => in_array($command['status'], ['started', 'queued']),
                                    'bg-emerald-500' => $command['status'] === 'completed',
                                    'bg-rose-500' => in_array($command['status'], ['failed', 'aborted', 'cancelled', 'orphaned']),
                                    'bg-zinc-400' => ! in_array($command['status'], ['started', 'queued', 'completed', 'failed', 'aborted', 'cancelled', 'orphaned']),
                                ])></span>
                                <div class="flex-1 min-w-0">
                                    <p class="text-sm font-semibold truncate">{{ $command['name'] }}</p>
                                    <p class="text-[11px] text-zinc-500 truncate">{{ $this->serviceMeta($command['service'])['label'] }} · {{ $this->relativeTime($command['started']) }}@if ($command['message']) · {{ $command['message'] }}@endif</p>
                                </div>
                                <span class="text-[10px] font-bold uppercase text-zinc-400">{{ __('messages.command_status_'.$command['status']) }}</span>
                            </li>
                        @empty
                            <li class="px-4 py-10 text-center text-sm text-zinc-500">{{ __('messages.task_queue_empty') }}</li>
                        @endforelse
                    </ul>
                </div>
            </section>
        </div>
    @endif
</div>

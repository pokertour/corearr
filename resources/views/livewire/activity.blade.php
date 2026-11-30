<?php

use App\Enums\NotificationCategory;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

new #[Layout('components.layouts.app')] #[Title('messages.activity')] class extends Component {
    use WithPagination;

    #[Url(except: '')]
    public string $category = '';

    #[Url(except: false)]
    public bool $unreadOnly = false;

    public function updatedCategory(): void
    {
        $this->resetPage();
    }

    public function updatedUnreadOnly(): void
    {
        $this->resetPage();
    }

    #[Computed]
    public function notifications()
    {
        return auth()->user()->notifications()
            ->when(NotificationCategory::tryFrom($this->category), fn ($query, NotificationCategory $category) => $query->where('data->category', $category->value))
            ->when($this->unreadOnly, fn ($query) => $query->whereNull('read_at'))
            ->latest()
            ->paginate(20);
    }

    public function markAsRead(string $notificationId): void
    {
        auth()->user()->notifications()->where('id', $notificationId)->update(['read_at' => now()]);
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function delete(string $notificationId): void
    {
        auth()->user()->notifications()->where('id', $notificationId)->delete();
    }

    public function clearRead(): void
    {
        auth()->user()->readNotifications()->delete();
        $this->resetPage();
        $this->dispatch('notify', title: __('messages.activity_cleared'), type: 'success');
    }
};

?>

<div class="space-y-6">
    <div class="flex flex-col md:flex-row md:items-end justify-between gap-4">
        <div>
            <h2 class="page-title">{{ __('messages.activity') }}</h2>
            <p class="text-sm text-zinc-500 mt-1">{{ __('messages.activity_subtitle') }}</p>
        </div>
        <div class="flex flex-wrap gap-2">
            <button wire:click="markAllAsRead" class="btn btn-ghost">{{ __('messages.mark_all_read') }}</button>
            <button wire:click="clearRead" wire:confirm="{{ __('messages.activity_clear_confirm') }}" class="btn btn-ghost hover:!text-red-500">{{ __('messages.activity_clear_read') }}</button>
        </div>
    </div>

    <div class="flex gap-2 overflow-x-auto pb-1 -mx-4 px-4 md:mx-0 md:px-0">
        <button wire:click="$set('category', '')" @class(['btn py-1.5 text-xs whitespace-nowrap', 'btn-primary' => $category === '', 'btn-ghost' => $category !== ''])>{{ __('messages.all') }}</button>
        @foreach (NotificationCategory::cases() as $item)
            <button wire:click="$set('category', '{{ $item->value }}')" @class(['btn py-1.5 text-xs whitespace-nowrap', 'btn-primary' => $category === $item->value, 'btn-ghost' => $category !== $item->value])>
                {{ $item->label() }}
            </button>
        @endforeach
        <label class="ml-auto flex items-center gap-2 text-xs font-semibold text-zinc-500 whitespace-nowrap cursor-pointer pl-2">
            <input type="checkbox" wire:model.live="unreadOnly" class="w-4 h-4 rounded accent-sky-500">
            {{ __('messages.unread_only') }}
        </label>
    </div>

    <div class="card overflow-hidden" wire:loading.class="opacity-60">
        <ul class="divide-y divide-[var(--surface-border)]">
            @forelse ($this->notifications as $notification)
                @php $itemCategory = NotificationCategory::tryFrom($notification->data['category'] ?? '') ?? NotificationCategory::System; @endphp
                <li wire:key="activity-{{ $notification->id }}" class="group flex items-start gap-4 px-4 sm:px-6 py-4 hover:bg-zinc-500/[0.03] transition">
                    <span @class([
                        'w-10 h-10 rounded-xl flex items-center justify-center shrink-0',
                        'bg-emerald-500/10 text-emerald-500' => in_array($itemCategory, [NotificationCategory::DownloadCompleted, NotificationCategory::MediaImported]),
                        'bg-sky-500/10 text-sky-500' => in_array($itemCategory, [NotificationCategory::MediaGrabbed, NotificationCategory::MediaRequested, NotificationCategory::ReleaseDay, NotificationCategory::System]),
                        'bg-amber-500/10 text-amber-500' => in_array($itemCategory, [NotificationCategory::HealthIssue, NotificationCategory::DiskSpaceLow]),
                        'bg-rose-500/10 text-rose-500' => $itemCategory === NotificationCategory::IndexerDown,
                    ])>
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $itemCategory->icon() }}"/></svg>
                    </span>
                    <div class="flex-1 min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <p class="font-semibold text-sm">{{ $notification->data['title'] ?? '' }}</p>
                            @if (! $notification->read_at)
                                <span class="px-1.5 py-0.5 rounded-md bg-core-primary/15 text-core-primary text-[10px] font-bold uppercase">{{ __('messages.new') }}</span>
                            @endif
                        </div>
                        <p class="text-sm text-zinc-500 break-words">{{ $notification->data['body'] ?? '' }}</p>
                        <p class="text-[11px] text-zinc-400 mt-1">
                            {{ $itemCategory->label() }} · <time datetime="{{ $notification->created_at->toIso8601String() }}" title="{{ $notification->created_at->isoFormat('LLLL') }}">{{ $notification->created_at->diffForHumans() }}</time>
                        </p>
                    </div>
                    <div class="flex items-center gap-1 sm:opacity-0 group-hover:opacity-100 transition">
                        @if (! $notification->read_at)
                            <button wire:click="markAsRead('{{ $notification->id }}')" class="btn-icon w-8 h-8" title="{{ __('messages.mark_read') }}">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            </button>
                        @endif
                        <button wire:click="delete('{{ $notification->id }}')" class="btn-icon w-8 h-8 hover:!text-red-500" title="{{ __('messages.delete') }}">
                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </li>
            @empty
                <li class="px-6 py-20 text-center">
                    <div class="w-16 h-16 mx-auto rounded-2xl bg-linear-to-br from-core-primary/20 to-core-secondary/20 flex items-center justify-center text-core-primary mb-4">
                        <svg class="w-8 h-8" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.6" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                    </div>
                    <p class="font-semibold">{{ __('messages.no_notifications') }}</p>
                    <p class="text-sm text-zinc-500 mt-1 max-w-sm mx-auto">{{ __('messages.activity_empty_hint') }}</p>
                    <a href="{{ route('profile') }}#notifications" wire:navigate class="btn btn-primary mt-6">{{ __('messages.configure_notifications') }}</a>
                </li>
            @endforelse
        </ul>
    </div>

    <div>{{ $this->notifications->links() }}</div>
</div>

<?php

use App\Enums\NotificationCategory;
use Livewire\Attributes\Computed;
use Livewire\Component;

new class extends Component {
    #[Computed]
    public function notifications()
    {
        return auth()->user()->notifications()->latest()->limit(8)->get();
    }

    #[Computed]
    public function unreadCount(): int
    {
        return auth()->user()->unreadNotifications()->count();
    }

    public function markAllAsRead(): void
    {
        auth()->user()->unreadNotifications()->update(['read_at' => now()]);
        unset($this->notifications, $this->unreadCount);
    }

    public function open(string $notificationId)
    {
        $notification = auth()->user()->notifications()->where('id', $notificationId)->firstOrFail();
        $notification->markAsRead();

        $url = $notification->data['url'] ?? null;

        // Only follow relative in-app links stored with the notification.
        if (is_string($url) && str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $this->redirect($url, navigate: true);
        }

        unset($this->notifications, $this->unreadCount);
    }
};

?>

<div x-data="{ open: false }" class="relative" @keydown.escape.window="open = false" wire:poll.60s.visible>
    <button type="button" @click="open = !open" class="btn-icon relative" aria-label="{{ __('messages.notifications') }}">
        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
        @if ($this->unreadCount > 0)
            <span class="absolute top-1.5 right-1.5 min-w-4 h-4 px-1 rounded-full bg-rose-500 text-white text-[9px] font-bold flex items-center justify-center ring-2 ring-[var(--color-core-bg)]">
                {{ $this->unreadCount > 9 ? '9+' : $this->unreadCount }}
            </span>
        @endif
    </button>

    <div x-show="open" x-cloak @click.outside="open = false"
         x-transition:enter="transition ease-out duration-150" x-transition:enter-start="opacity-0 -translate-y-1 scale-98" x-transition:enter-end="opacity-100 translate-y-0 scale-100"
         x-transition:leave="transition ease-in duration-100" x-transition:leave-start="opacity-100" x-transition:leave-end="opacity-0"
         class="fixed sm:absolute inset-x-3 sm:inset-x-auto sm:right-0 top-[calc(env(safe-area-inset-top)+4.25rem)] sm:top-12 sm:w-96 card-solid shadow-2xl overflow-hidden z-50">
        <div class="flex items-center justify-between px-4 py-3 border-b border-[var(--surface-border)]">
            <p class="font-bold">{{ __('messages.notifications') }}</p>
            @if ($this->unreadCount > 0)
                <button wire:click="markAllAsRead" class="text-xs font-semibold text-core-primary hover:underline cursor-pointer">{{ __('messages.mark_all_read') }}</button>
            @endif
        </div>

        <div class="max-h-[60vh] overflow-y-auto divide-y divide-[var(--surface-border)]">
            @forelse ($this->notifications as $notification)
                @php $category = NotificationCategory::tryFrom($notification->data['category'] ?? '') ?? NotificationCategory::System; @endphp
                <button type="button" wire:click="open('{{ $notification->id }}')" wire:key="notif-{{ $notification->id }}"
                        class="w-full text-left flex gap-3 px-4 py-3 hover:bg-zinc-500/5 transition cursor-pointer">
                    <span class="w-9 h-9 rounded-xl bg-core-primary/10 text-core-primary flex items-center justify-center shrink-0">
                        <svg class="w-4.5 h-4.5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $category->icon() }}"/></svg>
                    </span>
                    <span class="flex-1 min-w-0">
                        <span class="flex items-center gap-2">
                            <span class="text-sm font-semibold truncate">{{ $notification->data['title'] ?? '' }}</span>
                            @if (! $notification->read_at)
                                <span class="w-2 h-2 rounded-full bg-core-primary shrink-0"></span>
                            @endif
                        </span>
                        <span class="block text-xs text-zinc-500 line-clamp-2">{{ $notification->data['body'] ?? '' }}</span>
                        <span class="block text-[10px] text-zinc-400 mt-1">{{ $notification->created_at->diffForHumans() }}</span>
                    </span>
                </button>
            @empty
                <div class="px-6 py-10 text-center">
                    <div class="w-12 h-12 mx-auto rounded-2xl bg-zinc-500/10 flex items-center justify-center text-zinc-400 mb-3">
                        <svg class="w-6 h-6" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M20 13V6a2 2 0 00-2-2H6a2 2 0 00-2 2v7m16 0v5a2 2 0 01-2 2H6a2 2 0 01-2-2v-5m16 0h-2.586a1 1 0 00-.707.293l-2.414 2.414a1 1 0 01-.707.293h-3.172a1 1 0 01-.707-.293l-2.414-2.414A1 1 0 006.586 13H4"/></svg>
                    </div>
                    <p class="text-sm font-semibold">{{ __('messages.no_notifications') }}</p>
                    <p class="text-xs text-zinc-500 mt-1">{{ __('messages.no_notifications_hint') }}</p>
                </div>
            @endforelse
        </div>

        <div class="p-3 border-t border-[var(--surface-border)] flex items-center gap-2" x-data="pushToggle">
            <button type="button" x-show="supported" @click="toggle()" :disabled="busy" class="btn btn-ghost flex-1 text-xs py-2">
                <span x-text="subscribed ? @js(__('messages.push_disable')) : @js(__('messages.push_enable'))"></span>
            </button>
            <a href="{{ route('activity') }}" wire:navigate class="btn btn-ghost flex-1 text-xs py-2">{{ __('messages.view_all_activity') }}</a>
        </div>
    </div>
</div>

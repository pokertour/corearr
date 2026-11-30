<?php

namespace App\Notifications;

use App\Enums\NotificationCategory;
use App\Models\User;
use App\Services\Notifications\VapidKeys;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;
use NotificationChannels\WebPush\WebPushMessage;

class StackAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public NotificationCategory $category,
        public string $title,
        public string $body,
        public ?string $url = null,
        public ?string $image = null,
        public ?string $tag = null,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(User $notifiable): array
    {
        if (! $notifiable->wantsNotification($this->category)) {
            return [];
        }

        $channels = ['database'];

        if ($notifiable->pushSubscriptions()->exists()) {
            app(VapidKeys::class)->configure();
            $channels[] = WebPushChannel::class;
        }

        return $channels;
    }

    public function toWebPush(User $notifiable, Notification $notification): WebPushMessage
    {
        $message = (new WebPushMessage)
            ->title($this->title)
            ->body($this->body)
            ->icon('/assets/logo/web-app-manifest-192x192.png')
            ->badge('/assets/logo/badge-96x96.png')
            ->tag($this->tag ?? $this->category->value)
            ->renotify()
            ->data(['url' => $this->url ?? route('dashboard', absolute: false), 'category' => $this->category->value])
            ->options(['TTL' => 3600, 'urgency' => 'normal']);

        if ($this->image) {
            $message->image($this->image);
        }

        return $message;
    }

    /**
     * @return array{category: string, title: string, body: string, url: string|null}
     */
    public function toArray(User $notifiable): array
    {
        return [
            'category' => $this->category->value,
            'title' => $this->title,
            'body' => $this->body,
            'url' => $this->url,
        ];
    }
}

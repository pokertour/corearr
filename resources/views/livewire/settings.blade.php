<?php

use App\Http\Controllers\ArrWebhookController;
use App\Models\ServiceSetting;
use App\Services\MediaStack\MediaStackService;
use Illuminate\Support\Facades\Cache;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

new #[Layout('components.layouts.app')] #[Title('messages.settings')] class extends Component {
    public const SERVICES = ['sonarr', 'radarr', 'qbittorrent', 'prowlarr', 'jellyseerr', 'emby', 'jellyfin'];

    /**
     * Secrets (API keys / passwords) are never sent to the browser: the form only
     * holds what the user types, and an empty secret keeps the stored one.
     *
     * @var array<string, array{base_url: string, api_key?: string, username?: string, password?: string}>
     */
    public array $services = [
        'sonarr' => ['base_url' => '', 'api_key' => ''],
        'radarr' => ['base_url' => '', 'api_key' => ''],
        'qbittorrent' => ['base_url' => '', 'username' => '', 'password' => ''],
        'prowlarr' => ['base_url' => '', 'api_key' => ''],
        'jellyseerr' => ['base_url' => '', 'api_key' => ''],
        'emby' => ['base_url' => '', 'api_key' => ''],
        'jellyfin' => ['base_url' => '', 'api_key' => ''],
    ];

    /** @var array<string, bool> */
    #[Locked]
    public array $hasSecret = [];

    public string $media_server_type = 'emby';

    public bool $showWebhookToken = false;

    public function mount(): void
    {
        $stored = ServiceSetting::all()->keyBy('service_name');

        foreach (self::SERVICES as $name) {
            $setting = $stored->get($name);
            $this->services[$name]['base_url'] = (string) ($setting?->base_url ?? '');

            if ($name === 'qbittorrent') {
                $this->services[$name]['username'] = (string) ($setting?->username ?? '');
                $this->hasSecret[$name] = filled($setting?->password);
            } else {
                $this->hasSecret[$name] = filled($setting?->api_key);
            }
        }

        $this->media_server_type = $stored->get('jellyfin')?->is_active ? 'jellyfin' : 'emby';
    }

    public function save(string $serviceName): void
    {
        $this->ensureKnownService($serviceName);

        $secretField = $serviceName === 'qbittorrent' ? 'password' : 'api_key';

        $this->validate([
            "services.$serviceName.base_url" => ['required', 'url:http,https', 'max:500'],
            "services.$serviceName.$secretField" => ['nullable', 'string', 'max:500'],
            "services.$serviceName.username" => ['nullable', 'string', 'max:255'],
        ], attributes: [
            "services.$serviceName.base_url" => __('messages.base_url_label'),
        ]);

        $data = ['base_url' => rtrim($this->services[$serviceName]['base_url'], '/'), 'is_active' => true];

        if ($serviceName === 'qbittorrent') {
            $data['username'] = $this->services[$serviceName]['username'];
        }

        if (filled($this->services[$serviceName][$secretField] ?? null)) {
            $data[$secretField] = $this->services[$serviceName][$secretField];
        }

        ServiceSetting::updateOrCreate(['service_name' => $serviceName], $data);

        if ($serviceName === 'emby') {
            ServiceSetting::where('service_name', 'jellyfin')->delete();
            $this->hasSecret['jellyfin'] = false;
        } elseif ($serviceName === 'jellyfin') {
            ServiceSetting::where('service_name', 'emby')->delete();
            $this->hasSecret['emby'] = false;
        }

        if ($serviceName === 'qbittorrent') {
            Cache::forget('corearr:qbit_session_cookie');
        }

        Cache::forget('corearr:arr_stats:v1');

        $this->hasSecret[$serviceName] = $this->hasSecret[$serviceName] || isset($data[$secretField]);
        $this->services[$serviceName][$secretField] = '';

        $this->dispatch('notify', title: __('messages.settings_saved'), message: __('messages.settings_saved_msg', ['service' => ucfirst($serviceName)]), type: 'success');
    }

    public function test(string $serviceName, MediaStackService $mediaService): void
    {
        $this->ensureKnownService($serviceName);

        $params = $this->services[$serviceName];

        if (empty($params['base_url'])) {
            $this->dispatch('notify', title: __('messages.url_missing_title'), message: __('messages.url_missing_msg'), type: 'error');

            return;
        }

        $this->validate(["services.$serviceName.base_url" => ['url:http,https', 'max:500']]);

        // Fall back to the stored secret when the field was left blank.
        $stored = ServiceSetting::where('service_name', $serviceName)->first();
        if ($serviceName === 'qbittorrent') {
            $params['password'] = filled($params['password'] ?? null) ? $params['password'] : (string) ($stored?->password ?? '');
        } else {
            $params['api_key'] = filled($params['api_key'] ?? null) ? $params['api_key'] : (string) ($stored?->api_key ?? '');
        }

        $result = $mediaService->testConnection($serviceName, $params);

        $this->dispatch(
            'notify',
            title: $result['success'] ? __('messages.connection_success_title') : __('messages.connection_fail_title'),
            message: $result['message'],
            type: $result['success'] ? 'success' : 'error',
        );
    }

    public function disconnect(string $serviceName): void
    {
        $this->ensureKnownService($serviceName);

        ServiceSetting::where('service_name', $serviceName)->delete();
        Cache::forget('corearr:arr_stats:v1');

        $this->services[$serviceName] = array_map(fn () => '', $this->services[$serviceName]);
        $this->hasSecret[$serviceName] = false;

        $this->dispatch('notify', title: __('messages.service_disconnected', ['service' => ucfirst($serviceName)]), type: 'info');
    }

    public function rotateWebhookToken(): void
    {
        ArrWebhookController::rotateToken();
        $this->showWebhookToken = true;

        $this->dispatch('notify', title: __('messages.webhook_token_rotated'), message: __('messages.webhook_token_rotated_msg'), type: 'warning');
    }

    public function webhookUrl(string $service): string
    {
        return route('webhooks.arr', ['service' => $service, 'token' => $this->showWebhookToken ? ArrWebhookController::token() : 'xxxxxxxx']);
    }

    private function ensureKnownService(string $serviceName): void
    {
        abort_unless(in_array($serviceName, self::SERVICES, true), 404);
    }
};

?>

@php
    $definitions = [
        'arr' => [
            'title' => __('messages.settings_group_arr'),
            'services' => [
                'sonarr' => ['label' => 'Sonarr', 'port' => '8989', 'color' => 'from-sky-500 to-blue-600', 'letter' => 'S'],
                'radarr' => ['label' => 'Radarr', 'port' => '7878', 'color' => 'from-amber-400 to-orange-500', 'letter' => 'R'],
                'prowlarr' => ['label' => 'Prowlarr', 'port' => '9696', 'color' => 'from-orange-400 to-rose-500', 'letter' => 'P'],
                'qbittorrent' => ['label' => 'qBittorrent', 'port' => '8080', 'color' => 'from-blue-500 to-indigo-600', 'letter' => 'qB'],
            ],
        ],
        'media' => [
            'title' => __('messages.settings_group_media'),
            'services' => [
                $media_server_type => ['label' => $media_server_type === 'jellyfin' ? 'Jellyfin' : 'Emby', 'port' => '8096', 'color' => $media_server_type === 'jellyfin' ? 'from-violet-500 to-fuchsia-500' : 'from-emerald-500 to-green-600', 'letter' => $media_server_type === 'jellyfin' ? 'J' : 'E', 'switcher' => true],
                'jellyseerr' => ['label' => 'Jellyseerr', 'port' => '5055', 'color' => 'from-indigo-500 to-purple-600', 'letter' => 'Js'],
            ],
        ],
    ];
@endphp

<div class="space-y-10">
    <div>
        <h2 class="page-title">{{ __('messages.settings_title') }}</h2>
        <p class="text-sm text-zinc-500 mt-1">{{ __('messages.settings_subtitle') }}</p>
    </div>

    @foreach ($definitions as $group)
        <section class="space-y-4">
            <h3 class="text-[11px] font-bold uppercase tracking-[0.14em] text-zinc-400">{{ $group['title'] }}</h3>
            <div class="grid grid-cols-1 xl:grid-cols-2 gap-5">
                @foreach ($group['services'] as $key => $service)
                    @php
                        $configured = filled($services[$key]['base_url'] ?? null) && ($hasSecret[$key] ?? false);
                        $secretField = $key === 'qbittorrent' ? 'password' : 'api_key';
                    @endphp
                    <div class="card p-5 sm:p-6" wire:key="service-{{ $key }}">
                        <div class="flex items-center gap-3 mb-5">
                            <x-service-logo :service="$key" />
                            <div class="flex-1 min-w-0">
                                <h4 class="font-bold">{{ $service['label'] }}</h4>
                                @if ($configured)
                                    <p class="flex items-center gap-1.5 text-xs font-semibold text-emerald-600 dark:text-emerald-400"><span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>{{ __('messages.configured') }}</p>
                                @else
                                    <p class="text-xs text-zinc-500">{{ __('messages.not_configured') }}</p>
                                @endif
                            </div>
                            @if ($service['switcher'] ?? false)
                                <div class="flex p-1 rounded-xl bg-zinc-500/10">
                                    @foreach (['emby' => 'Emby', 'jellyfin' => 'Jellyfin'] as $serverKey => $serverLabel)
                                        <button type="button" wire:click="$set('media_server_type', '{{ $serverKey }}')"
                                                @class(['flex items-center gap-1.5 px-2.5 py-1 text-xs font-semibold rounded-lg transition cursor-pointer', 'bg-[var(--surface-strong)] shadow text-core-text' => $media_server_type === $serverKey, 'text-zinc-500' => $media_server_type !== $serverKey])>
                                                    <img src="/assets/services/{{ $serverKey }}.svg" alt="" class="w-3.5 h-3.5">{{ $serverLabel }}</button>
                                    @endforeach
                                </div>
                            @endif
                        </div>

                        <form wire:submit="save('{{ $key }}')" class="space-y-4">
                            <div>
                                <label class="field-label" for="{{ $key }}-url">{{ __('messages.base_url_label') }}</label>
                                <input id="{{ $key }}-url" type="url" wire:model="services.{{ $key }}.base_url" placeholder="http://192.168.1.10:{{ $service['port'] }}" class="field font-mono text-[13px]" />
                                @error("services.$key.base_url") <p class="text-xs text-red-500 mt-1">{{ $message }}</p> @enderror
                            </div>

                            <div @class(['grid gap-4', 'sm:grid-cols-2' => $key === 'qbittorrent'])>
                                @if ($key === 'qbittorrent')
                                    <div>
                                        <label class="field-label" for="qbit-username">{{ __('messages.username_label') }}</label>
                                        <input id="qbit-username" type="text" wire:model="services.qbittorrent.username" autocomplete="off" placeholder="admin" class="field" />
                                    </div>
                                @endif
                                <div x-data="{ show: false }">
                                    <label class="field-label" for="{{ $key }}-secret">{{ $key === 'qbittorrent' ? __('messages.password_label') : __('messages.api_key_label') }}</label>
                                    <div class="relative">
                                        <input id="{{ $key }}-secret" :type="show ? 'text' : 'password'" wire:model="services.{{ $key }}.{{ $secretField }}" autocomplete="new-password"
                                               placeholder="{{ ($hasSecret[$key] ?? false) ? __('messages.secret_unchanged_placeholder') : '••••••••••••••••' }}" class="field pr-10 font-mono text-[13px]" />
                                        <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 px-3 text-zinc-400 hover:text-zinc-600 cursor-pointer" aria-label="Toggle">
                                            <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                        </button>
                                    </div>
                                </div>
                            </div>

                            <div class="flex flex-wrap items-center gap-2 pt-1">
                                <button type="submit" class="btn btn-primary" wire:loading.attr="disabled" wire:target="save('{{ $key }}')">{{ __('messages.save_button') }}</button>
                                <button type="button" wire:click="test('{{ $key }}')" wire:loading.attr="disabled" wire:target="test('{{ $key }}')" class="btn btn-ghost">
                                    <svg wire:loading wire:target="test('{{ $key }}')" class="animate-spin h-4 w-4" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"></path></svg>
                                    {{ __('messages.test_connection_button') }}
                                </button>
                                @if ($configured)
                                    <button type="button" wire:click="disconnect('{{ $key }}')" wire:confirm="{{ __('messages.disconnect_confirm', ['service' => $service['label']]) }}" class="ml-auto text-xs font-semibold text-zinc-400 hover:text-red-500 cursor-pointer">{{ __('messages.disconnect') }}</button>
                                @endif
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        </section>
    @endforeach

    {{-- Webhooks --}}
    <section class="space-y-4">
        <h3 class="text-[11px] font-bold uppercase tracking-[0.14em] text-zinc-400">{{ __('messages.settings_group_webhooks') }}</h3>
        <div class="card p-5 sm:p-6">
            <div class="flex flex-col md:flex-row md:items-start gap-5">
                <div class="w-11 h-11 rounded-2xl bg-linear-to-br from-core-primary to-core-secondary text-white flex items-center justify-center shadow-lg shrink-0">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                </div>
                <div class="flex-1 min-w-0 space-y-4">
                    <div>
                        <h4 class="font-bold">{{ __('messages.webhooks_title') }}</h4>
                        <p class="text-sm text-zinc-500 mt-1">{{ __('messages.webhooks_hint') }}</p>
                    </div>

                    @foreach (['sonarr' => 'Sonarr · Settings › Connect › Webhook', 'radarr' => 'Radarr · Settings › Connect › Webhook', 'jellyseerr' => 'Jellyseerr · Settings › Notifications › Webhook'] as $webhookService => $webhookLabel)
                        <div x-data="{ copied: false }">
                            <label class="field-label">{{ $webhookLabel }}</label>
                            <div class="flex gap-2">
                                <input type="text" readonly value="{{ $this->webhookUrl($webhookService) }}" class="field font-mono text-xs" x-ref="url" @focus="$el.select()">
                                @if ($showWebhookToken)
                                    <button type="button" class="btn btn-ghost shrink-0" @click="navigator.clipboard.writeText($refs.url.value); copied = true; setTimeout(() => copied = false, 1500)">
                                        <span x-text="copied ? '✓' : @js(__('messages.copy'))"></span>
                                    </button>
                                @endif
                            </div>
                        </div>
                    @endforeach

                    <div class="flex flex-wrap gap-2">
                        @unless ($showWebhookToken)
                            <button type="button" wire:click="$set('showWebhookToken', true)" class="btn btn-primary">{{ __('messages.webhook_reveal') }}</button>
                        @endunless
                        <button type="button" wire:click="rotateWebhookToken" wire:confirm="{{ __('messages.webhook_rotate_confirm') }}" class="btn btn-ghost">{{ __('messages.webhook_rotate') }}</button>
                    </div>
                </div>
            </div>
        </div>
    </section>
</div>

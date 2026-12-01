<?php

namespace App\Services\MediaStack;

use App\Enums\StackAction;
use App\Models\ServiceSetting;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Runs maintenance actions on the stack (library scans, RSS sync, backups...)
 * and reads back system status, health and the *arr task queues.
 */
class StackActionService
{
    private const ARR_SERVICES = ['sonarr', 'radarr', 'prowlarr'];

    public function __construct(private MediaStackService $mediaStack) {}

    /**
     * @return Collection<string, ServiceSetting>
     */
    public function configuredServices(): Collection
    {
        return ServiceSetting::where('is_active', true)->whereNotNull('base_url')->get()->keyBy('service_name');
    }

    public function isAvailable(StackAction $action, ?Collection $services = null): bool
    {
        $services ??= $this->configuredServices();

        return collect($action->requiredServices())->contains(fn (string $name) => $services->has($name));
    }

    /**
     * @return array{success: bool, message: string}
     */
    public function run(StackAction $action): array
    {
        $services = $this->configuredServices();

        if (! $this->isAvailable($action, $services)) {
            return ['success' => false, 'message' => __('messages.action_service_missing')];
        }

        try {
            $success = match (true) {
                $action->arrCommand() !== null => $this->mediaStack->triggerBgCommand($action->service(), $action->arrCommand()),
                $action === StackAction::MediaServerLibraryScan => $this->scanMediaServer($services),
                $action === StackAction::JellyseerrAvailabilitySync => $this->runJellyseerrJob($services->get('jellyseerr'), 'availability-sync'),
                $action === StackAction::JellyseerrDownloadSync => $this->runJellyseerrJob($services->get('jellyseerr'), 'download-sync'),
                $action === StackAction::QbitPauseAll => $this->mediaStack->performQbitAction('pause', 'all'),
                $action === StackAction::QbitResumeAll => $this->mediaStack->performQbitAction('resume', 'all'),
                $action === StackAction::QbitToggleSpeedLimit => $this->mediaStack->qbitPost('/api/v2/transfer/toggleSpeedLimitsMode'),
                default => false,
            };
        } catch (Throwable $exception) {
            Log::warning("Stack action {$action->value} failed: ".$exception->getMessage());
            $success = false;
        }

        if ($success) {
            Cache::forget('corearr:arr_stats:v1');
            Cache::forget('corearr:stack_overview:v1');
        }

        return [
            'success' => $success,
            'message' => $success ? __('messages.action_sent', ['action' => $action->label()]) : __('messages.action_failed', ['action' => $action->label()]),
        ];
    }

    /**
     * Version, health issues and reachability of every configured tool.
     *
     * @return array<string, array{online: bool, version: string|null, health: array<int, array{type: string, message: string}>}>
     */
    public function overview(): array
    {
        return Cache::remember('corearr:stack_overview:v1', now()->addMinute(), function () {
            $services = $this->configuredServices();

            $responses = Http::pool(function ($pool) use ($services) {
                $requests = [];

                foreach ($services as $name => $setting) {
                    $base = rtrim($setting->base_url, '/');

                    if (in_array($name, self::ARR_SERVICES, true)) {
                        $version = $name === 'prowlarr' ? 'v1' : 'v3';
                        $headers = ['X-Api-Key' => $setting->api_key];
                        $requests[] = $pool->as("$name.status")->timeout(6)->withHeaders($headers)->get("$base/api/$version/system/status");
                        $requests[] = $pool->as("$name.health")->timeout(6)->withHeaders($headers)->get("$base/api/$version/health");
                    } elseif ($name === 'jellyseerr') {
                        $requests[] = $pool->as('jellyseerr.status')->timeout(6)->withHeaders(['X-Api-Key' => $setting->api_key])->get("$base/api/v1/status");
                    } elseif (in_array($name, ['emby', 'jellyfin'], true)) {
                        $requests[] = $pool->as("$name.status")->timeout(6)->withHeaders(MediaServerService::authHeaders($name, (string) $setting->api_key))->get("$base/System/Info");
                    }
                }

                return $requests;
            });

            $ok = fn (string $key): bool => isset($responses[$key]) && $responses[$key] instanceof Response && $responses[$key]->successful();
            $overview = [];

            foreach ($services as $name => $setting) {
                if ($name === 'qbittorrent') {
                    $version = $this->mediaStack->qbitGetBody('/api/v2/app/version');
                    $overview[$name] = ['online' => $version !== null, 'version' => $version, 'health' => []];

                    continue;
                }

                $status = $ok("$name.status") ? $responses["$name.status"]->json() : null;

                $overview[$name] = [
                    'online' => $status !== null,
                    'version' => $status['version'] ?? $status['Version'] ?? null,
                    'health' => $ok("$name.health")
                        ? collect($responses["$name.health"]->json())
                            ->filter(fn ($item) => is_array($item))
                            ->map(fn (array $item) => ['type' => (string) ($item['type'] ?? 'warning'), 'message' => (string) ($item['message'] ?? '')])
                            ->values()
                            ->all()
                        : [],
                ];
            }

            return $overview;
        });
    }

    /**
     * Latest commands of the *arr apps (running, queued and finished).
     *
     * @return array<int, array{service: string, name: string, status: string, started: string|null, ended: string|null, message: string|null}>
     */
    public function recentCommands(int $limit = 15): array
    {
        $services = $this->configuredServices()->filter(fn (ServiceSetting $setting, string $name) => in_array($name, self::ARR_SERVICES, true));

        if ($services->isEmpty()) {
            return [];
        }

        $responses = Http::pool(function ($pool) use ($services) {
            return $services->map(fn (ServiceSetting $setting, string $name) => $pool->as($name)->timeout(6)
                ->withHeaders(['X-Api-Key' => $setting->api_key])
                ->get(rtrim($setting->base_url, '/').'/api/'.($name === 'prowlarr' ? 'v1' : 'v3').'/command'))
                ->values()
                ->all();
        });

        return collect($responses)
            ->filter(fn ($response) => $response instanceof Response && $response->successful())
            ->flatMap(fn (Response $response, string $service) => collect($response->json())
                ->filter(fn ($command) => is_array($command))
                ->map(fn (array $command) => [
                    'service' => $service,
                    'name' => (string) ($command['commandName'] ?? $command['name'] ?? '?'),
                    'status' => (string) ($command['status'] ?? 'unknown'),
                    'started' => $command['started'] ?? $command['queued'] ?? null,
                    'ended' => $command['ended'] ?? null,
                    'message' => $command['message'] ?? null,
                ]))
            ->sortByDesc(fn (array $command) => $command['started'] ?? '')
            ->take($limit)
            ->values()
            ->all();
    }

    public function qbitSpeedLimitEnabled(): ?bool
    {
        $mode = $this->mediaStack->qbitGetBody('/api/v2/transfer/speedLimitsMode');

        return $mode === null ? null : trim($mode) === '1';
    }

    /**
     * @param  Collection<string, ServiceSetting>  $services
     */
    private function scanMediaServer(Collection $services): bool
    {
        $setting = $services->get('jellyfin') ?? $services->get('emby');

        return Http::timeout(10)
            ->withHeaders(MediaServerService::authHeaders($setting->service_name, (string) $setting->api_key))
            ->post(rtrim($setting->base_url, '/').'/Library/Refresh')
            ->successful();
    }

    private function runJellyseerrJob(ServiceSetting $setting, string $job): bool
    {
        return Http::timeout(10)
            ->withHeaders(['X-Api-Key' => $setting->api_key])
            ->post(rtrim($setting->base_url, '/')."/api/v1/settings/jobs/$job/run")
            ->successful();
    }
}

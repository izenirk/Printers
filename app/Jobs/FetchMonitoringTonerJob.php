<?php

namespace App\Jobs;

use App\Models\Device;
use App\Services\MonitoringTonerFetchService;
use App\Services\TonerReadingFromMonitoringRecorder;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Cache;
use Throwable;

class FetchMonitoringTonerJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    /** Должен быть ≥ суммы таймаутов HTTP/SNMP внутри одного опроса. */
    public int $timeout = 20;

    public bool $failOnTimeout = true;

    public int $tries = 1;

    public function __construct(
        public int $deviceId,
        public string $ip,
        public string $model,
        public string $username,
        public string $password,
        public string $community = 'public'
    ) {}

    public function handle(MonitoringTonerFetchService $fetcher): void
    {
        try {
            $payload = $fetcher->fetch(
                $this->ip,
                $this->model,
                $this->username,
                $this->password,
                $this->community
            );
        } catch (Throwable $e) {
            $payload = [
                'toner' => null,
                'error' => $e->getMessage(),
                'device_errors' => [],
            ];
        }

        $this->persistPayload($payload);
    }

    public function failed(?Throwable $e): void
    {
        $message = 'Превышено время ожидания (20 с) или задача прервана.';
        if ($e !== null && $e->getMessage() !== '') {
            $message = $e->getMessage();
        }
        $this->persistPayload([
            'toner' => null,
            'error' => $message,
            'device_errors' => [],
        ]);
    }

    /**
     * @param  array{toner: string|null, error: string|null, device_errors: array<int, array<string, mixed>>}  $payload
     */
    private function persistPayload(array $payload): void
    {
        $payload['checked_at'] = now()->format('d.m.Y H:i');

        $cacheKey = "monitoring_toner_latest:{$this->ip}";
        Cache::put($cacheKey, $payload, now()->addSeconds((int) config('monitoring.toner_cache_ttl_seconds')));

        $device = Device::query()->find($this->deviceId);

        if ($device !== null) {
            $device->updateMonitoringTonerLastOk($payload);
        }

        TonerReadingFromMonitoringRecorder::record($device, $this->ip, $this->model, $payload);
    }
}

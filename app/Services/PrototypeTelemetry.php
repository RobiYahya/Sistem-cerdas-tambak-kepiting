<?php

namespace App\Services;

use App\Models\Jerigen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use JsonException;

class PrototypeTelemetry
{
    public const TOPIC = 'crab/test-01/telemetry';

    public const SIMULATED_TOPIC = 'crab/test-01/simulation';

    public const MANAGED_FILTER = 'crab-proto/+/telemetry';

    public function legacyVisible(): bool
    {
        if (app()->isProduction()) {
            return (bool) config('services.aquacrab.prototype_archive_enabled');
        }

        return (bool) config('services.aquacrab.prototype_enabled');
    }

    public function ingest(string $topic, string $message, bool $retained): bool
    {
        if ($retained || strlen($message) > 512 || ! in_array($topic, [self::TOPIC, self::SIMULATED_TOPIC], true)) {
            return false;
        }

        $reading = $this->decode($message);
        if ($reading === null) {
            return false;
        }

        $reading['source'] = $topic === self::TOPIC ? 'physical' : 'simulation';
        $reading['received_at'] = now();
        $readings = DB::table('prototype_sensor_readings');
        if ($reading['message_id'] === null) {
            $readings->insert($reading);
        } else {
            $readings->upsert($reading, ['source', 'message_id'], ['message_id']);
        }

        return true;
    }

    public function ingestManaged(string $topic, string $message, bool $retained): bool
    {
        if ($retained || strlen($message) > 512 || ! preg_match('~\Acrab-proto/([A-Z0-9][A-Z0-9_-]{0,31})/telemetry\z~', $topic, $unit)) {
            return false;
        }

        $reading = $this->decode($message);
        if ($reading === null || $reading['message_id'] === null) {
            return false;
        }

        return DB::transaction(function () use ($unit, $reading): bool {
            $device = Jerigen::query()->where('kode_unit', $unit[1])
                ->where('sensor_profile', 'ds18b20')->acceptingTelemetry()
                ->lockForUpdate()->first();
            if ($device === null) {
                return false;
            }

            $receivedAt = now()->utc();
            $inserted = DB::table('device_temperature_readings')->insertOrIgnore(
                ['jerigen_id' => $device->id, 'received_at' => $receivedAt] + $reading
            );
            if ($inserted > 0) {
                $device->update([
                    'last_seen_at' => $receivedAt,
                    'status_koneksi' => $reading['suhu'] === null ? 'sensor_fault' : 'online',
                    'rssi' => $reading['rssi'] ?? $device->rssi,
                ]);
            }

            return true;
        }, 3);
    }

    /** @return array{message_id: ?string, suhu: int|float|null, rssi: ?int}|null */
    private function decode(string $message): ?array
    {
        try {
            $data = json_decode($message, true, 4, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return null;
        }

        if (! is_array($data) || ! array_key_exists('suhu', $data)) {
            return null;
        }

        $status = $data['status'] ?? 'ok';
        $temperature = $data['suhu'];
        $rssi = $data['rssi'] ?? null;
        $messageId = $data['id'] ?? null;

        if ($rssi !== null && (! is_int($rssi) || $rssi < -127 || $rssi >= 0)) {
            return null;
        }
        if ($messageId !== null && (! is_string($messageId) || ! preg_match('/\A[A-Za-z0-9_-]{1,64}\z/', $messageId))) {
            return null;
        }
        if ($status === 'ok') {
            if ((! is_int($temperature) && ! is_float($temperature)) || ! is_finite($temperature)
                || $temperature < -55 || $temperature > 125 || (float) $temperature === 85.0) {
                return null;
            }
        } elseif ($status !== 'sensor_fault' || $temperature !== null) {
            return null;
        }

        return [
            'message_id' => $messageId,
            'suhu' => $temperature,
            'rssi' => $rssi,
        ];
    }

    public function deviceSnapshot(Jerigen $device): array
    {
        $readings = DB::table('device_temperature_readings')->where('jerigen_id', $device->id)
            ->latest('id')->limit(24)->get(['suhu', 'rssi', 'received_at']);
        $latest = $readings->first();
        if ($latest === null) {
            return ['online' => false, 'status' => 'offline', 'data' => null, 'history' => []];
        }

        $receivedAt = Carbon::parse($latest->received_at, 'UTC');
        $online = $device->status_aktif && $receivedAt->gt(now()->subSeconds(max(20, $device->interval_akuisisi * 3)));

        return [
            'online' => $online,
            'status' => $online ? ($latest->suhu === null ? 'sensor_fault' : 'online') : 'stale',
            'data' => [
                'kode_unit' => $device->kode_unit,
                'suhu' => $latest->suhu === null ? null : (float) $latest->suhu,
                'rssi' => $latest->rssi,
                'source' => 'physical',
                'received_at' => $receivedAt->toIso8601String(),
                'active_sensors' => $latest->suhu === null ? 0 : 1,
            ],
            'history' => $readings->reverse()->values()->map(fn (object $reading): array => [
                'suhu' => $reading->suhu === null ? null : (float) $reading->suhu,
                'received_at' => Carbon::parse($reading->received_at, 'UTC')->toIso8601String(),
            ])->all(),
        ];
    }

    public function snapshot(): array
    {
        $readings = DB::table('prototype_sensor_readings')
            ->where('source', 'physical')
            ->latest('received_at')
            ->latest('id')
            ->limit(24)
            ->get(['suhu', 'rssi', 'received_at']);
        $latest = $readings->first();
        if ($latest === null) {
            return ['online' => false, 'status' => 'offline', 'data' => null];
        }

        $receivedAt = Carbon::parse($latest->received_at);
        $archive = app()->isProduction();
        $online = ! $archive && $receivedAt->greaterThan(now()->subSeconds(20));

        return [
            'online' => $online,
            'status' => $archive ? 'archive' : ($online ? ($latest->suhu === null ? 'sensor_fault' : 'online') : 'stale'),
            'data' => [
                'kode_unit' => 'test-01',
                'suhu' => $latest->suhu === null ? null : (float) $latest->suhu,
                'rssi' => $latest->rssi,
                'source' => 'physical',
                'received_at' => $receivedAt->toIso8601String(),
            ],
            'history' => $readings->reverse()->values()->map(fn (object $reading): array => [
                'suhu' => $reading->suhu === null ? null : (float) $reading->suhu,
                'received_at' => Carbon::parse($reading->received_at)->toIso8601String(),
            ])->all(),
        ];
    }
}

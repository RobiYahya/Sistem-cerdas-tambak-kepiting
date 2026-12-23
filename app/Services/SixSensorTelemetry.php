<?php

namespace App\Services;

use App\Models\Jerigen;
use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Support\Facades\DB;
use JsonException;

class SixSensorTelemetry
{
    public const DEVICE_FILTER = 'crab/+/telemetry';

    public const SIMULATION_FILTER = 'crab-sim/+/telemetry';

    private const RANGES = [
        'ph' => [0, 14],
        'salinitas' => [0, 70],
        'do' => [0, 20],
        'suhu' => [-55, 125],
        'kekeruhan' => [0, 3000],
        'level_air' => [0, 100],
    ];

    public function ingest(string $topic, string $message, bool $retained, bool $simulation): bool
    {
        $prefix = $simulation ? 'crab-sim' : 'crab';
        if ($retained || strlen($message) > 4096
            || ! preg_match('~\A'.$prefix.'/([A-Z0-9][A-Z0-9_-]{0,31})/telemetry\z~', $topic, $unit)
            || (! $simulation && ! config('services.aquacrab.six_sensor_enabled'))) {
            return false;
        }

        try {
            $frame = json_decode($message, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }

        if (is_array($frame) && ! array_key_exists('schema_version', $frame)) {
            $frame = $this->normalizeBriefingFrame($frame);
        }
        if (! is_array($frame) || ($frame['schema_version'] ?? null) !== 1
            || ! is_string($frame['id'] ?? null) || ! preg_match('/\A[A-Za-z0-9_-]{8,64}\z/', $frame['id'])
            || ! is_string($frame['sampled_at'] ?? null) || ! is_array($frame['readings'] ?? null)
            || ! in_array($frame['status'] ?? null, ['ok', 'sensor_fault'], true)) {
            return false;
        }

        $clock = 'Y-m-d\TH:i:s\Z';
        $sampledAt = DateTimeImmutable::createFromFormat('!'.$clock, $frame['sampled_at'], new DateTimeZone('UTC'));
        if (! $sampledAt || $sampledAt->format($clock) !== $frame['sampled_at']
            || $sampledAt->getTimestamp() > now()->addMinutes(2)->getTimestamp()) {
            return false;
        }

        $readings = $frame['readings'];
        if (count($readings) !== count(self::RANGES)) {
            return false;
        }

        $missing = [];
        foreach (self::RANGES as $sensor => [$minimum, $maximum]) {
            if (! array_key_exists($sensor, $readings)) {
                return false;
            }
            $value = $readings[$sensor];
            if ($value === null) {
                $missing[] = $sensor;

                continue;
            }
            if ((! is_float($value) && ! is_int($value)) || ! is_finite($value)
                || $value < $minimum || $value > $maximum || ($sensor === 'suhu' && (float) $value === 85.0)) {
                return false;
            }
        }

        $faults = $frame['faults'] ?? [];
        if (! is_array($faults) || ! array_is_list($faults) || count(array_filter($faults, 'is_string')) !== count($faults)) {
            return false;
        }
        sort($faults);
        sort($missing);
        if ($faults !== $missing || ($frame['status'] === 'sensor_fault') !== ($missing !== [])) {
            return false;
        }

        $rssi = $frame['rssi'] ?? null;
        if ($rssi !== null && (! is_int($rssi) || $rssi < -127 || $rssi > 0)) {
            return false;
        }

        $result = DB::transaction(function () use ($simulation, $unit, $frame, $sampledAt, $readings, $faults, $rssi): bool|array {
            $device = $simulation ? null : Jerigen::query()
                ->where('kode_unit', $unit[1])->acceptingTelemetry()->lockForUpdate()->first();
            if (! $simulation && (! $device || $device->sensor_profile === 'ds18b20')) {
                return false;
            }

            $receivedAt = now()->utc();
            $recordedAt = $sampledAt->format('Y-m-d H:i:s');
            $frames = DB::table('six_sensor_frames')->where('source', 'physical')->where('unit_code', $unit[1]);
            $latestSample = $device ? (clone $frames)->max('sampled_at') : null;
            $inserted = DB::table('six_sensor_frames')->insertOrIgnore([
                'source' => $simulation ? 'simulation' : 'physical',
                'unit_code' => $unit[1],
                'message_id' => $frame['id'],
                'sampled_at' => $recordedAt,
                'received_at' => $receivedAt,
                'status' => $frame['status'],
                'readings' => json_encode($readings, JSON_THROW_ON_ERROR),
                'faults' => json_encode($faults, JSON_THROW_ON_ERROR),
                'rssi' => $rssi,
            ]);
            if (! $inserted || ! $device) {
                return true;
            }

            $fresh = ($latestSample === null || $recordedAt > $latestSample)
                && $sampledAt->getTimestamp() >= now()->subSeconds(max(30, 2 * $device->interval_akuisisi))->timestamp;
            if ($fresh) {
                $device->status_koneksi = $faults === [] ? 'online' : 'sensor_fault';
                $device->last_seen_at = $receivedAt;
                $device->offline_alert_at = null;
                if ($rssi !== null) {
                    $device->rssi = $rssi;
                }
                $device->save();
            }

            if ($device->registered_at === null || $faults !== [] || array_diff(array_keys(self::RANGES), $device->installed_sensors ?? array_keys(self::RANGES)) !== []) {
                return true;
            }

            $previous = $frames->whereBetween('sampled_at', [
                $sampledAt->modify('-'.(2 * max(30, $device->interval_akuisisi)).' seconds')->format('Y-m-d H:i:s'),
                $sampledAt->modify('-1 second')->format('Y-m-d H:i:s'),
            ])->latest('sampled_at')->latest('id')->first(['readings', 'status', 'sampled_at']);
            $previousReadings = $previous?->status === 'ok' ? json_decode($previous->readings, true, flags: JSON_THROW_ON_ERROR) : null;
            $previousDo = $previousReadings['do'] ?? null;
            $fuzzy = app(FuzzyMamdaniService::class);
            $lowDo = $device->fuzzy_config['do']['Rendah'] ?? FuzzyMamdaniService::defaultInputConfig()['do']['sets']['Rendah'];
            $evaluation = $fuzzy->evaluate($readings, $device->fuzzy_config, $previousDo !== null && $fuzzy->trapmf($previousDo, $lowDo) > 0.8);
            if (! $evaluation['valid']) {
                return true;
            }

            $log = $device->sensorLogs()->create([
                'source' => 'physical',
                'recorded_at' => $recordedAt,
                'nilai_ph' => $readings['ph'],
                'salinitas_ppt' => $readings['salinitas'],
                'do_mgl' => $readings['do'],
                'suhu_c' => $readings['suhu'],
                'turbiditas_ntu' => $readings['kekeruhan'],
                'level_air' => $readings['level_air'],
                'rssi' => $rssi,
                'ik' => $evaluation['ik'],
                'io' => $evaluation['io'],
                'if_fisik' => $evaluation['if_fisik'],
                'skor_fuzzy' => $evaluation['skor'],
                'status_fuzzy' => $evaluation['status'],
                'aturan_aktif' => array_column($evaluation['active_rules'], 'id'),
                'aksi_ringkas' => $evaluation['aksi_ringkas'],
            ]);

            app(ActuatorControl::class)->recordAutomaticDecision($device, $log, $evaluation);
            if (! $fresh) {
                return true;
            }

            $previousStatus = $previous?->status === 'ok'
                ? $device->sensorLogs()->where('source', 'physical')->where('recorded_at', $previous->sampled_at)
                    ->latest('id')->value('status_fuzzy')
                : null;

            return [$device, $evaluation, $previousStatus, $previousReadings];
        }, 3);

        if (! is_array($result)) {
            return $result;
        }

        [$device, $evaluation, $previousStatus, $previousReadings] = $result;
        app(MqttAlertService::class)->evaluateAndDispatchWaterAlert($device, $evaluation, false, $readings, $previousStatus, $previousReadings);

        return true;
    }

    private function normalizeBriefingFrame(array $frame): ?array
    {
        $timestamp = $frame['ts'] ?? null;
        if (! is_int($timestamp) || $timestamp <= 0 || $timestamp > now()->addMinutes(2)->timestamp) {
            return null;
        }

        $aliases = [
            'ph' => 'ph', 'do' => 'do', 'salinitas' => 'sal',
            'suhu' => 'suhu', 'kekeruhan' => 'ntu', 'level_air' => 'level',
        ];
        $readings = [];
        foreach ($aliases as $sensor => $key) {
            if (! isset($frame[$key])) {
                return null;
            }
            $readings[$sensor] = $frame[$key];
        }

        return [
            'schema_version' => 1,
            'id' => 'briefing-'.$timestamp,
            'sampled_at' => gmdate('Y-m-d\TH:i:s\Z', $timestamp),
            'status' => 'ok',
            'readings' => $readings,
            'rssi' => $frame['rssi'] ?? null,
        ];
    }
}

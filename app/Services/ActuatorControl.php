<?php

namespace App\Services;

use App\Models\Jerigen;
use App\Models\KontrolLog;
use App\Models\SensorLog;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ActuatorControl
{
    public const ACTUATORS = ['aerator', 'pompa_sirkulasi', 'dosing_pump', 'solenoid_valve'];

    public function __construct(private AquaCrabMqtt $connection, private MqttAlertService $mqtt) {}

    public function canCommand(Jerigen $device): bool
    {
        $threshold = now()->subSeconds(max(30, 2 * $device->interval_akuisisi));
        $permitted = config('services.aquacrab.mqtt_actuation_enabled')
            && config('services.aquacrab.mqtt_publish_enabled')
            && config('services.aquacrab.six_sensor_enabled')
            && ! config('services.aquacrab.prototype_enabled')
            && $this->connection->hasMutualTlsConfiguration()
            && in_array($device->kode_unit, config('services.aquacrab.commissioned_units', []), true)
            && $device->status_aktif && $device->registered_at !== null && $device->retired_at === null
            && $device->sensor_profile === 'six_sensor'
            && array_diff(array_keys(FuzzyMamdaniService::defaultInputConfig()), $device->installed_sensors ?? []) === []
            && $device->status_koneksi === 'online'
            && ($device->last_seen_at?->gte($threshold) ?? false);

        if (! $permitted) {
            return false;
        }

        $frame = DB::table('six_sensor_frames')->where('source', 'physical')->where('unit_code', $device->kode_unit)
            ->latest('sampled_at')->latest('id')->first(['status', 'sampled_at']);
        if ($frame?->status !== 'ok') {
            return false;
        }

        $sampledAt = Carbon::parse($frame->sampled_at, 'UTC');

        return $sampledAt->gte($threshold) && ($device->latestSensorLog?->recorded_at?->equalTo($sampledAt) ?? false);
    }

    public function request(Jerigen $device, User $operator, string $actuator, string $action, int $seconds): KontrolLog
    {
        $command = DB::transaction(function () use ($device, $operator, $actuator, $action, $seconds): KontrolLog {
            $device = Jerigen::lockForUpdate()->findOrFail($device->id);
            abort_unless($this->canCommand($device), 409, 'Kontrol aktuator terkunci sampai commissioning selesai.');
            abort_if($actuator !== 'mode' && $action !== 'off' && $device->mode_kontrol !== 'manual', 409, 'Sakelar mode manual belum dikonfirmasi perangkat.');
            abort_if($device->kontrolLogs()->where('trigger_sumber', 'manual')->where('outcome', 'pending')
                ->where('expires_at', '>', now())->exists(), 409, 'Masih ada perintah yang menunggu perangkat.');

            return $device->kontrolLogs()->create([
                'executed_at' => now(),
                'aktuator' => $actuator,
                'aksi' => $action,
                'durasi' => $seconds,
                'trigger_sumber' => 'manual',
                'operator' => Str::limit($operator->name, 75, ''),
                'mqtt_topic' => "crab/{$device->kode_unit}/actuator/cmd",
                'qos' => 2,
                'outcome' => 'pending',
                'event_key' => (string) Str::ulid(),
                'expires_at' => now()->addSeconds(30),
            ]);
        }, attempts: 3);

        $published = $this->mqtt->publishMqtt($device, 'actuator/cmd', [
            'command_id' => $command->event_key,
            'aktuator' => $command->aktuator,
            'aksi' => $command->aksi,
            'durasi' => $command->durasi,
            'issued_at' => $command->executed_at->timestamp,
            'expires_at' => $command->expires_at->timestamp,
        ], 2);
        if ($published->mode !== 'live') {
            KontrolLog::whereKey($command->id)->where('outcome', 'pending')
                ->update(['catatan' => 'Konfirmasi broker belum diterima. Verifikasi ACK perangkat.']);
        }

        return $command->refresh();
    }

    public function recordAutomaticDecision(Jerigen $unit, SensorLog $log, array $evaluation): void
    {
        $unit->kontrolLogs()->create([
            'executed_at' => $log->recorded_at,
            'skor_fuzzy' => $evaluation['skor'],
            'status_fuzzy' => $evaluation['status'],
            'aturan_aktif' => implode(',', array_column($evaluation['active_rules'], 'id')),
            'aktuator' => 'keputusan',
            'aksi' => 'inferensi',
            'trigger_sumber' => 'fuzzy',
            'outcome' => 'decision',
            'event_key' => 'sensor-'.$log->id,
            'catatan' => $evaluation['aksi_ringkas'],
        ]);
    }

    public function acknowledge(Jerigen $device, array $payload): bool
    {
        $outcome = DB::transaction(function () use ($device, $payload): ?KontrolLog {
            $device = Jerigen::lockForUpdate()->findOrFail($device->id);
            $command = $device->kontrolLogs()->where('trigger_sumber', 'manual')
                ->where('event_key', $payload['command_id'])->lockForUpdate()->first();
            if (! $command || $command->aktuator !== $payload['actuator']) {
                return null;
            }
            if ($command->outcome !== 'pending') {
                return $command;
            }
            if ($command->expires_at->lt(now())) {
                return null;
            }

            $result = $payload['result'];
            if ($result === 'applied' && $command->aktuator === 'mode' && ($payload['mode'] ?? null) !== $command->aksi) {
                $result = 'failed';
            }
            if ($result === 'applied' && $command->aktuator !== 'mode' && ($payload['active'] ?? null) !== ($command->aksi !== 'off')) {
                $result = 'failed';
            }
            if ($result === 'applied') {
                if ($command->aktuator === 'mode') {
                    $device->mode_kontrol = $payload['mode'];
                } else {
                    $states = $device->actuator_states ?? [];
                    $states[$command->aktuator] = ['aktif' => $payload['active'], 'acknowledged_at' => now()->toIso8601String()];
                    $device->actuator_states = $states;
                }
                $device->save();
            }

            $command->update([
                'outcome' => $result,
                'executed_at' => $result === 'applied' ? now() : $command->executed_at,
                'catatan' => $payload['reason'] ?? null,
            ]);

            return $command;
        }, attempts: 3);

        if ($outcome?->wasChanged('outcome') && $outcome->outcome === 'failed') {
            $this->dispatchFailure($device, $outcome);
        }

        return $outcome !== null;
    }

    public function expireUnacknowledged(): int
    {
        $count = 0;
        KontrolLog::with('jerigen')->where('outcome', 'pending')->where('expires_at', '<=', now())
            ->eachById(function (KontrolLog $command) use (&$count): void {
                if (KontrolLog::whereKey($command->id)->where('outcome', 'pending')->update(['outcome' => 'timeout'])) {
                    $this->dispatchFailure($command->jerigen, $command);
                    $count++;
                }
            });

        return $count;
    }

    private function dispatchFailure(Jerigen $device, KontrolLog $command): void
    {
        $this->mqtt->dispatchAlert(
            $device, 'kritis', 'Kegagalan konfirmasi '.$command->aktuator, $command->event_key,
            'Periksa perangkat dan status aktuator secara langsung sebelum mengulangi perintah.', 'actuator_failure',
        );
    }
}

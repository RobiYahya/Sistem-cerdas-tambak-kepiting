<?php

namespace App\Services;

use App\Models\Jerigen;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use JsonException;

class DeviceMqttMessages
{
    public const TOPICS = ['fuzzy' => 1, 'actuator/state' => 1, 'alert' => 2, 'status' => 1];

    public function __construct(private ActuatorControl $actuators, private MqttAlertService $mqtt) {}

    public function ingest(string $topic, string $message, bool $retained): bool
    {
        if (strlen($message) > 8192 || ! config('services.aquacrab.six_sensor_enabled')
            || ! preg_match('~\Acrab/([A-Z0-9][A-Z0-9_-]{0,31})/(fuzzy|actuator/state|alert|status)\z~', $topic, $parts)
            || ($retained && $parts[2] !== 'status')) {
            return false;
        }
        try {
            $fields = json_decode($message, true, 8, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            return false;
        }
        if (! is_array($fields)) {
            return false;
        }

        $subTopic = $parts[2];
        $validator = Validator::make($fields, match ($subTopic) {
            'status' => [
                'status' => 'required|in:online,offline',
                'uptime' => 'nullable|integer|between:0,4294967295',
                'versi_firmware' => 'nullable|string|max:40',
                'battery_percent' => 'nullable|integer|between:0,100',
                'ts' => 'nullable|integer',
            ],
            'fuzzy' => [
                'ik' => 'required|numeric|between:0,100',
                'io' => 'required|numeric|between:0,100',
                'if' => 'required|numeric|between:0,100',
                'skor' => 'required|numeric|between:0,100',
                'status' => 'required|in:Buruk,Kurang Baik,Baik,Sangat Baik',
                'aturan_aktif' => 'present|array|max:68',
                'aturan_aktif.*' => ['required', 'string', 'regex:/\A(?:R(?:[1-9]|[1-4][0-9]|5[0-4])|A(?:[1-9]|1[0-4]))\z/'],
            ],
            'actuator/state' => [
                'command_id' => 'nullable|string|regex:/\A[0-9A-HJKMNP-TV-Z]{26}\z/',
                'actuator' => 'required_with:command_id|in:aerator,pompa_sirkulasi,dosing_pump,solenoid_valve,mode',
                'result' => 'required_with:command_id|in:applied,rejected,failed',
                'mode' => 'nullable|in:auto,manual',
                'active' => 'nullable|boolean',
                'valve' => 'nullable|boolean',
                'aerator' => 'nullable|boolean',
                'sirkulasi' => 'nullable|boolean',
                'dosing' => 'nullable|boolean',
                'reason' => 'nullable|string|max:255',
                'ts' => 'nullable|integer',
            ],
            'alert' => [
                'tipe' => 'required|string|max:50',
                'prioritas' => 'required|in:rendah,sedang,tinggi,kritis',
                'pesan' => 'required|string|max:400',
                'nilai_pemicu' => 'required|string|max:255',
                'ts' => 'required',
            ],
        });
        if ($validator->fails()) {
            return false;
        }
        $payload = $validator->validated();
        if (isset($payload['ts']) && $subTopic !== 'alert') {
            $payload['ts'] = (int) $payload['ts'];
            if ($payload['ts'] <= 0 || $payload['ts'] > now()->addMinutes(2)->timestamp) {
                return false;
            }
        }
        $device = Jerigen::where('kode_unit', $parts[1])->registered()->where('status_aktif', true)
            ->where('sensor_profile', 'six_sensor')->first();
        if (! $device) {
            return false;
        }
        if ($subTopic === 'status' && ! $this->recordStatus($device, $payload, $retained)) {
            return false;
        }
        if ($subTopic === 'actuator/state' && ! $this->recordState($device, $payload)) {
            return false;
        }
        if ($subTopic === 'alert' && $payload['tipe'] === 'actuator_failure' && $payload['prioritas'] === 'kritis') {
            $this->mqtt->dispatchAlert($device, 'kritis', 'Kegagalan aktuator dilaporkan perangkat',
                $payload['nilai_pemicu'], $payload['pesan'].' Periksa aktuator secara langsung.', 'actuator_failure');
        }
        $this->mqtt->publishMqtt($device, $subTopic, $payload, self::TOPICS[$subTopic], 'subscribe');

        return true;
    }

    private function recordStatus(Jerigen $device, array $payload, bool $retained): bool
    {
        $online = $payload['status'] === 'online';
        $timestamp = $payload['ts'] ?? null;
        if ($retained && ($online || ! is_int($timestamp))) {
            return false;
        }

        return DB::transaction(function () use ($device, $payload, $online, $timestamp): bool {
            $device = Jerigen::lockForUpdate()->findOrFail($device->id);
            if (is_int($timestamp) && $timestamp < ($device->last_seen_at?->timestamp ?? 0)) {
                return false;
            }
            $device->status_koneksi = $online ? 'online' : 'offline';
            if ($online) {
                $device->last_seen_at = now();
                $device->offline_alert_at = null;
                $device->uptime_detik = $payload['uptime'] ?? $device->uptime_detik;
                $device->firmware_version = $payload['versi_firmware'] ?? $device->firmware_version;
                $device->battery_percent = $payload['battery_percent'] ?? $device->battery_percent;
            }
            $device->save();

            return true;
        }, attempts: 3);
    }

    private function recordState(Jerigen $device, array $payload): bool
    {
        if (! empty($payload['command_id'])) {
            if (isset($payload['active'])) {
                $payload['active'] = (bool) $payload['active'];
            }

            return $this->actuators->acknowledge($device, $payload);
        }

        $keys = ['valve' => 'solenoid_valve', 'aerator' => 'aerator',
            'sirkulasi' => 'pompa_sirkulasi', 'dosing' => 'dosing_pump'];
        foreach (array_keys($keys) as $key) {
            if (! array_key_exists($key, $payload) || $payload[$key] === null) {
                return false;
            }
        }
        if (! isset($payload['mode'])) {
            return false;
        }

        return DB::transaction(function () use ($device, $payload, $keys): bool {
            $device = Jerigen::lockForUpdate()->findOrFail($device->id);
            $states = $device->actuator_states ?? [];
            $at = now();
            if (isset($payload['ts'])) {
                $at->setTimestamp($payload['ts']);
            }
            foreach ($states as $state) {
                if (isset($state['acknowledged_at']) && $at->lt($state['acknowledged_at'])) {
                    return false;
                }
            }
            foreach ($keys as $key => $actuator) {
                $active = (bool) $payload[$key];
                if (($states[$actuator]['aktif'] ?? null) === $active) {
                    continue;
                }
                $device->kontrolLogs()->create([
                    'executed_at' => $at, 'aktuator' => $actuator,
                    'aksi' => $active ? 'on' : 'off', 'outcome' => 'applied',
                    'trigger_sumber' => 'fuzzy', 'catatan' => 'Umpan balik status perangkat',
                    'mqtt_topic' => "crab/{$device->kode_unit}/actuator/state", 'qos' => 1,
                ]);
                $states[$actuator] = ['aktif' => $active, 'acknowledged_at' => $at->toIso8601String()];
            }
            $device->actuator_states = $states;
            $device->mode_kontrol = $payload['mode'];
            $device->save();

            return true;
        }, attempts: 3);
    }
}

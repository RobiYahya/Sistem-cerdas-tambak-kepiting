<?php

namespace App\Services;

use App\Models\Jerigen;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DeviceProvisioning
{
    public const SENSORS = [
        'suhu' => 'Suhu DS18B20',
        'ph' => 'pH',
        'salinitas' => 'Salinitas',
        'do' => 'Oksigen terlarut (DO)',
        'kekeruhan' => 'Kekeruhan',
        'level_air' => 'Level air',
    ];

    public function __construct(private PrototypeTelemetry $prototype) {}

    public function configuration(Jerigen $device): array
    {
        $host = config('devices.broker_host');
        $port = (int) config('devices.broker_port');
        $tls = (bool) config('devices.broker_tls');
        $prototype = $device->sensor_profile === 'ds18b20';
        $base = ($prototype ? 'crab-proto/' : 'crab/').$device->kode_unit;
        $configured = is_string($host) && filter_var($host, FILTER_VALIDATE_DOMAIN, FILTER_FLAG_HOSTNAME)
            && ! preg_match('/\A(?:localhost\.?\z|127\.|0\.0\.0\.0\z)/i', $host)
            && preg_match('/\A[A-Za-z0-9.-]+\z/', $host)
            && preg_match('/\A[A-Z0-9][A-Z0-9_-]{0,31}\z/', $device->kode_unit)
            && $port > 0 && $port <= 65535 && $tls;

        $sensors = $device->installed_sensors ?? [];
        $bridge = $device->sensor_profile === 'six_sensor' && $sensors !== []
            && array_diff($sensors, ['ph', 'kekeruhan']) === [];

        return [
            'firmware_project' => $prototype ? 'esp32-ds18b20' : ($bridge ? 'esp32-stm32' : null),
            'device_id' => $device->kode_unit,
            'broker_host' => $configured ? $host : null,
            'broker_port' => $configured ? $port : null,
            'transport' => 'mTLS',
            'identity' => $device->kode_unit,
            'telemetry' => $base.'/telemetry',
            'certificate_registration' => $configured && $this->clientCaFile() !== null,
            'acquisition_seconds' => (int) $device->interval_akuisisi,
        ];
    }

    public function firmwareHeader(Jerigen $device, array $configuration): string
    {
        return <<<CPP
            #pragma once
            // AquaCrab firmware/{$configuration['firmware_project']}/include/aquacrab_local.h
            // Isi Wi-Fi pada komputer teknisi. Simpan file ini di luar Git.
            #define AQUACRAB_MANAGED_DEVICE 1
            #define AQUACRAB_MQTT_TLS 1

            constexpr char WIFI_NETWORK[] = "";
            constexpr char WIFI_KEY[] = "";
            constexpr char BROKER_HOST[] = "{$configuration['broker_host']}";
            constexpr uint16_t BROKER_PORT = {$configuration['broker_port']};
            constexpr char BROKER_USER[] = "{$configuration['identity']}";
            constexpr char BROKER_KEY[] = "";
            constexpr char DEVICE_CODE[] = "{$device->kode_unit}";
            constexpr uint32_t ACQUISITION_INTERVAL_MS = {$configuration['acquisition_seconds']} * 1000UL;

            CPP;
    }

    public function status(Jerigen $device): array
    {
        $snapshot = match ($device->sensor_profile) {
            'ds18b20' => $this->prototype->deviceSnapshot($device),
            'six_sensor' => $this->sixSensorSnapshot($device),
            default => $this->legacySnapshot($device),
        };
        $data = $snapshot['data'];
        $receivedAt = $data ? Carbon::parse($data['received_at']) : null;
        $lastContact = $device->last_seen_at && ($receivedAt === null || $device->last_seen_at->gt($receivedAt)) ? $device->last_seen_at : $receivedAt;
        $afterConfiguration = $receivedAt !== null
            && ($device->configuration_issued_at === null || $receivedAt->greaterThan($device->configuration_issued_at));
        $state = match (true) {
            $device->retired_at !== null => 'retired',
            ! $device->status_aktif => 'disabled',
            $device->sensor_profile === 'six_sensor' && $device->status_koneksi === 'offline' && $lastContact !== null => 'offline',
            $afterConfiguration && $snapshot['status'] === 'offline' => 'offline',
            $afterConfiguration && $snapshot['status'] === 'online' => 'online',
            $afterConfiguration && $snapshot['status'] === 'sensor_fault' => 'sensor_fault',
            $afterConfiguration && $receivedAt->lt(now()->subSeconds(max(120, $device->interval_akuisisi * 6))) => 'offline',
            $afterConfiguration => 'stale',
            $device->configuration_issued_at !== null => 'waiting',
            default => 'unconfigured',
        };

        return [
            'state' => $state,
            'label' => match ($state) {
                'retired' => 'Diarsipkan',
                'disabled' => 'Dinonaktifkan',
                'online' => 'Online',
                'sensor_fault' => 'Sensor bermasalah',
                'stale' => 'Data kedaluwarsa',
                'offline' => 'Offline',
                'waiting' => 'Menunggu koneksi',
                'unconfigured' => 'Belum dikonfigurasi',
            },
            'telemetry_received' => $afterConfiguration,
            'connection_verified' => in_array($state, ['online', 'sensor_fault'], true),
            'data_valid' => $state === 'online',
            'registration_ready' => $state === 'online' && $device->device_certificate_fingerprint !== null
                && $device->configuration_issued_at !== null,
            'active_sensors' => in_array($state, ['online', 'sensor_fault'], true) ? $data['active_sensors'] : 0,
            'last_seen' => $lastContact?->copy()->setTimezone('Asia/Jakarta')->format('d/m/Y H:i:s T'),
            'rssi' => $data['rssi'] ?? null,
            'heartbeat_received' => null,
            'firmware' => $data['firmware'] ?? ($device->sensor_profile === 'six_sensor' ? $device->firmware_version : null),
            'uptime_seconds' => $data['uptime_seconds'] ?? ($device->uptime_detik === 11580 ? null : $device->uptime_detik),
            'battery_percent' => $device->battery_percent,
            'commissioning' => $device->sensor_profile === 'ds18b20' ? 'Pemantauan suhu' : 'Belum dikomisioning',
        ];
    }

    public function certificateFingerprint(Jerigen $device, string $pem): string
    {
        $ca = $this->clientCaFile();
        if ($ca === null) {
            throw ValidationException::withMessages(['certificate' => 'CA klien broker belum dikonfigurasi pada server AquaCrab.']);
        }
        if (! preg_match('/\A\s*-----BEGIN CERTIFICATE-----\s+[a-zA-Z0-9+\/=\r\n]+-----END CERTIFICATE-----\s*\z/', $pem)) {
            throw ValidationException::withMessages(['certificate' => 'Unggah satu sertifikat publik PEM. Simpan private key di komputer teknisi.']);
        }

        $certificate = @openssl_x509_read($pem);
        $subject = $certificate === false ? false : openssl_x509_parse($certificate);
        if ($subject === false || ($subject['subject']['CN'] ?? null) !== $device->kode_unit
            || ! str_contains($subject['extensions']['extendedKeyUsage'] ?? '', 'TLS Web Client Authentication')
            || str_contains($subject['extensions']['basicConstraints'] ?? '', 'CA:TRUE')
            || openssl_x509_checkpurpose($certificate, X509_PURPOSE_SSL_CLIENT, [$ca]) !== true) {
            throw ValidationException::withMessages(['certificate' => 'Sertifikat harus masih berlaku, ditandatangani CA klien broker dan berisi penggunaan clientAuth untuk kode perangkat ini.']);
        }

        return openssl_x509_fingerprint($certificate, 'sha256');
    }

    private function clientCaFile(): ?string
    {
        $path = config('devices.client_ca_file');

        return is_string($path) && is_file($path) && is_readable($path) && extension_loaded('openssl') ? $path : null;
    }

    private function sixSensorSnapshot(Jerigen $device): array
    {
        $frame = DB::table('six_sensor_frames')->where('source', 'physical')
            ->where('unit_code', $device->kode_unit)->orderByDesc('sampled_at')->orderByDesc('id')
            ->first(['status', 'readings', 'rssi', 'sampled_at', 'received_at']);
        if ($frame === null) {
            return ['data' => null, 'status' => 'offline'];
        }

        $fresh = Carbon::parse($frame->sampled_at, 'UTC')->gt(now()->subSeconds(max(60, $device->interval_akuisisi * 3)))
            && Carbon::parse($frame->received_at, 'UTC')->gt(now()->subSeconds(max(60, $device->interval_akuisisi * 3)));
        $readings = json_decode($frame->readings, true, flags: JSON_THROW_ON_ERROR);
        $installed = $device->installed_sensors ?? array_keys(self::SENSORS);
        $available = array_filter(array_intersect_key($readings, array_flip($installed)), fn (mixed $value): bool => $value !== null);

        return [
            'status' => $fresh ? (count($available) === count($installed) ? 'online' : 'sensor_fault') : 'stale',
            'data' => [
                'received_at' => Carbon::parse($frame->received_at, 'UTC')->toIso8601String(),
                'rssi' => $frame->rssi,
                'active_sensors' => count($available),
            ],
        ];
    }

    private function legacySnapshot(Jerigen $device): array
    {
        $latest = $device->sensorLogs()->where('source', 'physical')->latest('recorded_at')->first();
        if ($latest === null) {
            return ['data' => null, 'status' => 'offline'];
        }

        $fresh = $latest->recorded_at->gt(now()->subSeconds(max(60, $device->interval_akuisisi * 3)));
        $count = count(array_filter([
            $latest->nilai_ph, $latest->salinitas_ppt, $latest->do_mgl, $latest->suhu_c,
            $latest->turbiditas_ntu, $latest->level_air,
        ], fn (mixed $reading): bool => $reading !== null));

        return [
            'status' => $device->status_koneksi === 'offline' ? 'offline' : ($fresh ? 'online' : 'stale'),
            'data' => [
                'received_at' => $latest->recorded_at->toIso8601String(),
                'active_sensors' => $count,
                'rssi' => $device->rssi < 0 ? $device->rssi : null,
                'firmware' => $device->firmware_version ?: null,
                'uptime_seconds' => $device->uptime_detik,
            ],
        ];
    }
}

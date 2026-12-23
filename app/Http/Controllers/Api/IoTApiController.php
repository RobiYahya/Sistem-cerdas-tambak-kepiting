<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Jerigen;
use App\Models\KontrolLog;
use App\Models\SensorLog;
use App\Services\ActuatorControl;
use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IoTApiController extends Controller
{
    /**
     * Autentikasi antarmuka lama untuk pengujian node.
     */
    protected function authenticateNode(Request $request, string $kodeUnit): Jerigen
    {
        if (app()->isProduction() || config('services.aquacrab.prototype_enabled') || ! config('services.aquacrab.six_sensor_enabled')) {
            abort(response()->json(['ok' => false, 'message' => 'Antarmuka enam sensor belum diaktifkan.'], 503));
        }

        $jerigen = Jerigen::where('kode_unit', $kodeUnit)->registered()->where('status_aktif', true)->first();
        $providedToken = trim((string) ($request->header('X-API-Token') ?: $request->bearerToken()));
        $minimumLength = app()->environment('testing') ? 1 : 32;
        if (! $jerigen || strlen($providedToken) < $minimumLength || ! hash_equals($jerigen->api_token, $providedToken)) {
            abort(response()->json(['ok' => false, 'message' => 'Token perangkat tidak valid.'], 401));
        }

        return $jerigen;
    }

    /**
     * Ingesti telemetri 6 sensor + hasil inferensi Edge ESP32 (crab/{unit}/telemetry & crab/{unit}/fuzzy).
     * Mendeteksi sensor fault (mis. DS18B20 -127°C / 85°C, pH lepas), 2 siklus hipoksia (A7),
     * serta mengembalikan perintah aktuator & konfigurasi terkini ke ESP32.
     */
    public function ingestTelemetry(
        Request $request,
        string $kodeUnit,
        FuzzyMamdaniService $fuzzy,
        MqttAlertService $mqtt
    ): JsonResponse {
        $jerigen = $this->authenticateNode($request, $kodeUnit);

        $raw = $request->validate([
            'ph' => 'required|numeric',
            'salinitas' => 'required|numeric',
            'do' => 'required|numeric',
            'suhu' => 'required|numeric',
            'kekeruhan' => 'required|numeric',
            'level_air' => 'required|numeric',
            'rssi' => 'nullable|integer|between:-120,0',
            'uptime_detik' => 'nullable|integer|min:0',
            'firmware_version' => 'nullable|string|max:40',
            'edge_fuzzy' => 'nullable|array:ik,io,if,skor,status,aturan_aktif',
            'edge_fuzzy.ik' => 'nullable|numeric|between:0,100',
            'edge_fuzzy.io' => 'nullable|numeric|between:0,100',
            'edge_fuzzy.if' => 'nullable|numeric|between:0,100',
            'edge_fuzzy.skor' => 'nullable|numeric|between:0,100',
            'edge_fuzzy.status' => 'nullable|in:Buruk,Kurang Baik,Baik,Sangat Baik',
            'edge_fuzzy.aturan_aktif' => 'nullable|array|max:68',
            'edge_fuzzy.aturan_aktif.*' => 'required|string|regex:/\A(?:R(?:[1-9]|[1-4][0-9]|5[0-4])|A(?:[1-9]|1[0-4]))\z/',
        ]);
        // Mode uji sensor tunggal: sensor yang tidak dikirim diisi nilai normal bawaan
        $kunciSensor = ['ph', 'salinitas', 'do', 'suhu', 'kekeruhan', 'level_air'];
        $nilaiNormal = ['ph' => 7.80, 'salinitas' => 26.4, 'do' => 6.10,
                        'suhu' => 28.6, 'kekeruhan' => 18.0, 'level_air' => 82.0];

        if (collect($kunciSensor)->every(fn ($k) => ! isset($raw[$k]))) {
            return response()->json(['ok' => false, 'message' => 'Kirim minimal satu nilai sensor.'], 422);
        }
        foreach ($kunciSensor as $k) {
            $raw[$k] = $raw[$k] ?? $nilaiNormal[$k];
        }
        
        // 1. Deteksi Kerusakan / Probe Sensor Terlepas (IoT Sensor Fault Guard)
        $faults = [];
        if ((float) $raw['suhu'] <= -50.0 || (float) $raw['suhu'] >= 84.5) {
            $faults[] = "DS18B20 fault ({$raw['suhu']} °C)";
        }
        if ((float) $raw['ph'] < 2.0 || (float) $raw['ph'] > 13.5) {
            $faults[] = "Probe pH-4502C di luar batas wajar ({$raw['ph']})";
        }
        if ((float) $raw['do'] < 0.0 || (float) $raw['do'] > 20.0) {
            $faults[] = "Probe Gravity DO anomali ({$raw['do']} mg/L)";
        }
        if ((float) $raw['salinitas'] < 0 || (float) $raw['salinitas'] > 70
            || (float) $raw['kekeruhan'] < 0 || (float) $raw['kekeruhan'] > 3000) {
            $faults[] = 'Salinitas atau kekeruhan di luar rentang kontrak sensor.';
        }
        if ((float) $raw['level_air'] < 0.0 || (float) $raw['level_air'] > 105.0) {
            $faults[] = "Ultrasonik JSN-SR04T anomali ({$raw['level_air']}%)";
        }

        if (! empty($faults)) {
            $mqtt->publishMqtt($jerigen, 'telemetry/fault', [
                'faults' => $faults,
            ], 1, 'subscribe');

            return response()->json([
                'ok' => false,
                'sensor_fault' => true,
                'faults' => $faults,
                'safe_mode' => 'ACTUATOR_HOLD',
            ], 422);
        }

        // 2. Periksa siklus sebelumnya untuk deteksi Hipoksia 2 siklus berturut-turut (Aturan A7)
        $prevLog = $jerigen->sensorLogs()
            ->where('source', 'physical')
            ->whereBetween('recorded_at', [now()->subSeconds(2 * max(30, (int) $jerigen->interval_akuisisi)), now()])
            ->latest('recorded_at')
            ->first();
        $lowDoSet = $jerigen->fuzzy_config['do']['Rendah'] ?? FuzzyMamdaniService::defaultInputConfig()['do']['sets']['Rendah'];
        $prevLowDo = $prevLog !== null && $fuzzy->trapmf((float) $prevLog->do_mgl, $lowDoSet) > 0.8;

        $res = $fuzzy->evaluate($raw, $jerigen->fuzzy_config, $prevLowDo);
        if (! $res['valid']) {
            return response()->json(['ok' => false, 'safe_mode' => 'ACTUATOR_HOLD', 'message' => 'Konfigurasi fuzzy tidak mencakup pembacaan ini.'], 422);
        }
        $ruleCodes = $raw['edge_fuzzy']['aturan_aktif'] ?? array_values(array_map(fn ($r) => $r['id'], $res['active_rules']));

        $log = SensorLog::create([
            'source' => 'physical',
            'jerigen_id' => $jerigen->id,
            'recorded_at' => now(),
            'nilai_ph' => $raw['ph'],
            'salinitas_ppt' => $raw['salinitas'],
            'suhu_c' => $raw['suhu'],
            'do_mgl' => $raw['do'],
            'turbiditas_ntu' => $raw['kekeruhan'],
            'level_air' => $raw['level_air'],
            'rssi' => $raw['rssi'] ?? $jerigen->rssi,
            'ik' => $raw['edge_fuzzy']['ik'] ?? $res['ik'],
            'io' => $raw['edge_fuzzy']['io'] ?? $res['io'],
            'if_fisik' => $raw['edge_fuzzy']['if'] ?? $res['if_fisik'],
            'skor_fuzzy' => $raw['edge_fuzzy']['skor'] ?? $res['skor'],
            'status_fuzzy' => $raw['edge_fuzzy']['status'] ?? $res['status'],
            'aturan_aktif' => $ruleCodes,
            'aksi_ringkas' => $res['aksi_ringkas'],
        ]);

        $jerigen->status_koneksi = 'online';
        $jerigen->rssi = $raw['rssi'] ?? $jerigen->rssi;
        $jerigen->uptime_detik = $raw['uptime_detik'] ?? $jerigen->uptime_detik;
        if (! empty($raw['firmware_version'])) {
            $jerigen->firmware_version = $raw['firmware_version'];
        }
        $jerigen->last_seen_at = now();
        $jerigen->offline_alert_at = null;
        $jerigen->save();

        $mqtt->publishMqtt($jerigen, 'telemetry', array_merge($res['crisp'], [
            'rssi' => $jerigen->rssi,
            'ts' => now()->timestamp,
        ]), 1, 'subscribe');

        $mqtt->publishMqtt($jerigen, 'fuzzy', [
            'ik' => $log->ik,
            'io' => $log->io,
            'if' => $log->if_fisik,
            'skor' => $log->skor_fuzzy,
            'status' => $log->status_fuzzy,
            'aturan_aktif' => $ruleCodes,
        ], 1, 'subscribe');

        // 3. Evaluasi 4-Tier Alert sesuai Tabel 5.2 PDF (Hal. 20)
        app(ActuatorControl::class)->recordAutomaticDecision($jerigen, $log, $res);
        $mqtt->evaluateAndDispatchWaterAlert($jerigen, $res, false, $raw, $prevLog?->status_fuzzy, $prevLog ? $this->sensorInputs($prevLog) : null);

        return response()->json([
            'ok' => true,
            'kode_unit' => $jerigen->kode_unit,
            'log_id' => $log->id,
            'mode_kontrol' => 'monitor',
            'ska' => [
                'skor' => $res['skor'],
                'status' => $res['status'],
                'ik' => $res['ik'],
                'io' => $res['io'],
                'if' => $res['if_fisik'],
                'interlocks' => $res['interlocks'],
            ],
            'actuators' => [],
        ]);
    }

    /**
     * Endpoint Heartbeat / LWT Status (crab/{unit}/status — QoS 1).
     */
    public function heartbeat(Request $request, string $kodeUnit, MqttAlertService $mqtt): JsonResponse
    {
        $jerigen = $this->authenticateNode($request, $kodeUnit);

        $data = $request->validate([
            'rssi' => 'nullable|integer|between:-120,0',
            'uptime_detik' => 'nullable|integer|min:0',
            'firmware_version' => 'nullable|string|max:40',
        ]);

        $jerigen->update([
            'status_koneksi' => 'online',
            'rssi' => $data['rssi'] ?? $jerigen->rssi,
            'uptime_detik' => $data['uptime_detik'] ?? $jerigen->uptime_detik,
            'firmware_version' => $data['firmware_version'] ?? $jerigen->firmware_version,
            'last_seen_at' => now(),
        ]);

        $mqtt->publishMqtt($jerigen, 'status', [
            'online' => true,
            'rssi' => $jerigen->rssi,
            'uptime' => $jerigen->uptime_detik,
            'firmware' => $jerigen->firmware_version,
            'ts' => now()->timestamp,
        ], 1, 'subscribe');

        return response()->json([
            'ok' => true,
            'status_koneksi' => 'online',
            'interval_akuisisi' => $jerigen->interval_akuisisi,
            'interval_heartbeat' => $jerigen->interval_heartbeat,
        ]);
    }

    /**
     * Konfirmasi status fisik relay aktuator dari ESP32 (crab/{unit}/actuator/state — QoS 1).
     */
    public function ackActuator(Request $request, string $kodeUnit, MqttAlertService $mqtt): JsonResponse
    {
        $jerigen = $this->authenticateNode($request, $kodeUnit);

        $data = $request->validate([
            'aktuator' => 'required|in:aerator,pompa_sirkulasi,dosing_pump,solenoid_valve',
            'aktif' => 'required|boolean',
            'durasi' => 'nullable|integer|min:0',
            'aturan' => 'nullable|string|max:60',
        ]);

        $key = $data['aktuator'];
        $states = $jerigen->actuator_states ?: [];
        $states[$key]['aktif'] = (bool) $data['aktif'];
        $states[$key]['acknowledged_at'] = now()->toIso8601String();
        $states[$key]['konfirmasi'] = 'ACK Fisik ESP32: '.($data['aktif'] ? 'ON' : 'OFF').' ('.now()->format('H:i:s').')';
        $jerigen->actuator_states = $states;
        $jerigen->last_seen_at = now();
        $jerigen->offline_alert_at = null;
        $jerigen->status_koneksi = 'online';
        $jerigen->save();

        KontrolLog::create([
            'jerigen_id' => $jerigen->id,
            'executed_at' => now(),
            'skor_fuzzy' => $jerigen->latestSensorLog?->skor_fuzzy,
            'status_fuzzy' => $jerigen->latestSensorLog?->status_fuzzy,
            'aturan_aktif' => $data['aturan'] ?? 'ESP32 Relay ACK',
            'aktuator' => $key,
            'aksi' => $data['aktif'] ? 'RELAY ACK ON' : 'RELAY ACK OFF',
            'durasi' => $data['durasi'] ?? 0,
            'trigger_sumber' => $jerigen->mode_kontrol === 'auto' ? 'fuzzy' : 'manual',
            'operator' => 'esp32_edge_node',
            'mqtt_topic' => "crab/{$jerigen->kode_unit}/actuator/state",
            'qos' => 1,
            'catatan' => 'Konfirmasi eksekusi relay optocoupler 4-kanal dari ESP32',
        ]);

        $mqtt->publishMqtt($jerigen, 'actuator/state', $data, 1, 'subscribe');

        return response()->json(['ok' => true, 'actuator_states' => $jerigen->actuator_states]);
    }

    /**
     * Sinkronisasi konfigurasi Fuzzy [a,b,c,d], Kalibrasi 2-Titik, & Mode Kontrol untuk ESP32.
     */
    public function syncConfig(Request $request, string $kodeUnit): JsonResponse
    {
        $jerigen = $this->authenticateNode($request, $kodeUnit);

        return response()->json([
            'ok' => true,
            'kode_unit' => $jerigen->kode_unit,
            'mode_kontrol' => 'monitor',
            'interval_akuisisi' => $jerigen->interval_akuisisi,
            'interval_heartbeat' => $jerigen->interval_heartbeat,
            'fuzzy_config' => $jerigen->fuzzy_config ?: FuzzyMamdaniService::defaultInputConfig(),
            'kalibrasi_config' => $jerigen->kalibrasi_config ?: [],
            'actuator_states' => [],
            'server_time' => now()->toIso8601String(),
        ]);
    }
}

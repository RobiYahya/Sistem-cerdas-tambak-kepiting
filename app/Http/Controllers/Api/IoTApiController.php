<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Jerigen;
use App\Models\KontrolLog;
use App\Models\SensorLog;
use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class IoTApiController extends Controller
{
    /**
     * Autentikasi node ESP32 menggunakan API Token unik per wadah (CRAB-TOKEN-XXXX).
     */
    protected function authenticateNode(Request $request, string $kodeUnit): Jerigen
    {
        $jerigen = Jerigen::where('kode_unit', $kodeUnit)->firstOrFail();

        $providedToken = trim((string) (
            $request->header('X-API-Token')
            ?: $request->bearerToken()
            ?: $request->input('api_token', '')
        ));

        if ($providedToken === '' || ! hash_equals((string) $jerigen->api_token, $providedToken)) {
            abort(response()->json([
                'ok'      => false,
                'message' => 'Unauthorized IoT Node: API Token tidak valid untuk unit ' . $kodeUnit,
            ], 401));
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
            'ph'        => 'nullable|numeric',
            'salinitas' => 'nullable|numeric',
            'do'        => 'nullable|numeric',
            'suhu'      => 'nullable|numeric',
            'kekeruhan' => 'nullable|numeric',
            'level_air' => 'nullable|numeric',
            'rssi'             => 'nullable|integer|between:-120,0',
            'uptime_detik'     => 'nullable|integer|min:0',
            'firmware_version' => 'nullable|string|max:40',
            'edge_fuzzy'       => 'nullable|array',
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
        if ((float) $raw['level_air'] < 0.0 || (float) $raw['level_air'] > 105.0) {
            $faults[] = "Ultrasonik JSN-SR04T anomali ({$raw['level_air']}%)";
        }

        if (! empty($faults)) {
            $mqtt->dispatchAlert(
                $jerigen,
                'kritis',
                'Anomali / Kerusakan Probe Sensor Terdeteksi',
                implode(', ', $faults),
                "Node {$jerigen->kode_unit} melaporkan pembacaan probe tidak wajar (" . implode('; ', $faults) . "). Aktuator dikunci aman untuk mencegah over-koreksi.",
                'sensor_fault'
            );

            return response()->json([
                'ok'           => false,
                'sensor_fault' => true,
                'faults'       => $faults,
                'safe_mode'    => 'ACTUATOR_HOLD',
            ], 422);
        }

        // 2. Periksa siklus sebelumnya untuk deteksi Hipoksia 2 siklus berturut-turut (Aturan A7)
        $prevLog = $jerigen->latestSensorLog;
        $doSets = $jerigen->fuzzy_config['do'] ?? FuzzyMamdaniService::defaultInputConfig()['do']['sets'];
        $prevLowDo = $prevLog !== null && $fuzzy->trapmf((float) $prevLog->do_mgl, $doSets['Rendah']) > 0.8;

        $res = $fuzzy->evaluate($raw, $jerigen->fuzzy_config, $prevLowDo);
        $ruleCodes = $raw['edge_fuzzy']['aturan_aktif'] ?? array_values(array_map(fn ($r) => $r['id'], $res['active_rules']));

        $log = SensorLog::create([
            'jerigen_id'     => $jerigen->id,
            'recorded_at'    => now(),
            'nilai_ph'       => $res['crisp']['ph'],
            'salinitas_ppt'  => $res['crisp']['salinitas'],
            'suhu_c'         => $res['crisp']['suhu'],
            'do_mgl'         => $res['crisp']['do'],
            'turbiditas_ntu' => $res['crisp']['kekeruhan'],
            'level_air'      => $res['crisp']['level_air'],
            'rssi'           => $raw['rssi'] ?? ($jerigen->rssi ?? -67),
            'ik'             => $raw['edge_fuzzy']['ik'] ?? $res['ik'],
            'io'             => $raw['edge_fuzzy']['io'] ?? $res['io'],
            'if_fisik'       => $raw['edge_fuzzy']['if'] ?? $res['if_fisik'],
            'skor_fuzzy'     => $raw['edge_fuzzy']['skor'] ?? $res['skor'],
            'status_fuzzy'   => $raw['edge_fuzzy']['status'] ?? $res['status'],
            'aturan_aktif'   => $ruleCodes,
            'aksi_ringkas'   => $res['aksi_ringkas'],
        ]);

        if ($jerigen->mode_kontrol === 'auto') {
            $actStates = $jerigen->actuator_states ?: [];
            foreach ($res['actuators'] as $k => $st) {
                $actStates[$k]['mode'] = 'auto';
                $actStates[$k]['aktif'] = $st['aktif'];
                $actStates[$k]['siklus'] = $st['siklus'];
                $actStates[$k]['konfirmasi'] = 'Edge ESP32 Autopilot: ' . ($st['aktif'] ? 'AKTIF' : 'STANDBY') . ' (' . now()->format('H:i') . ' WIB)';
            }
            $jerigen->actuator_states = $actStates;
        }

        $jerigen->status_koneksi = 'online';
        $jerigen->rssi = $raw['rssi'] ?? $jerigen->rssi;
        $jerigen->uptime_detik = $raw['uptime_detik'] ?? (($jerigen->uptime_detik ?? 3600) + ($jerigen->interval_akuisisi ?? 300));
        if (! empty($raw['firmware_version'])) {
            $jerigen->firmware_version = $raw['firmware_version'];
        }
        $jerigen->last_seen_at = now();
        $jerigen->save();

        $mqtt->publishMqtt($jerigen, 'telemetry', array_merge($res['crisp'], [
            'rssi' => $jerigen->rssi,
            'ts'   => now()->timestamp,
        ]), 1, 'subscribe');

        $mqtt->publishMqtt($jerigen, 'fuzzy', [
            'ik'           => $log->ik,
            'io'           => $log->io,
            'if'           => $log->if_fisik,
            'skor'         => $log->skor_fuzzy,
            'status'       => $log->status_fuzzy,
            'aturan_aktif' => $ruleCodes,
        ], 1, 'subscribe');

        // 3. Evaluasi 4-Tier Alert sesuai Tabel 5.2 PDF (Hal. 20)
        $mqtt->evaluateAndDispatchWaterAlert($jerigen, $res);

        return response()->json([
            'ok'           => true,
            'kode_unit'    => $jerigen->kode_unit,
            'log_id'       => $log->id,
            'mode_kontrol' => $jerigen->mode_kontrol,
            'ska'          => [
                'skor'       => $res['skor'],
                'status'     => $res['status'],
                'ik'         => $res['ik'],
                'io'         => $res['io'],
                'if'         => $res['if_fisik'],
                'interlocks' => $res['interlocks'],
            ],
            'actuators'    => $jerigen->actuator_states,
        ]);
    }

    /**
     * Endpoint Heartbeat / LWT Status (crab/{unit}/status — QoS 1).
     */
    public function heartbeat(Request $request, string $kodeUnit, MqttAlertService $mqtt): JsonResponse
    {
        $jerigen = $this->authenticateNode($request, $kodeUnit);

        $data = $request->validate([
            'rssi'             => 'nullable|integer|between:-120,0',
            'uptime_detik'     => 'nullable|integer|min:0',
            'firmware_version' => 'nullable|string|max:40',
        ]);

        $jerigen->update([
            'status_koneksi'   => 'online',
            'rssi'             => $data['rssi'] ?? $jerigen->rssi,
            'uptime_detik'     => $data['uptime_detik'] ?? $jerigen->uptime_detik,
            'firmware_version' => $data['firmware_version'] ?? $jerigen->firmware_version,
            'last_seen_at'     => now(),
        ]);

        $mqtt->publishMqtt($jerigen, 'status', [
            'online'   => true,
            'rssi'     => $jerigen->rssi,
            'uptime'   => $jerigen->uptime_detik,
            'firmware' => $jerigen->firmware_version,
            'ts'       => now()->timestamp,
        ], 1, 'subscribe');

        return response()->json([
            'ok'                 => true,
            'status_koneksi'     => 'online',
            'interval_akuisisi'  => $jerigen->interval_akuisisi,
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
            'aktif'    => 'required|boolean',
            'durasi'   => 'nullable|integer|min:0',
            'aturan'   => 'nullable|string|max:60',
        ]);

        $key = $data['aktuator'];
        $states = $jerigen->actuator_states ?: [];
        $states[$key]['aktif'] = (bool) $data['aktif'];
        $states[$key]['konfirmasi'] = 'ACK Fisik ESP32: ' . ($data['aktif'] ? 'ON' : 'OFF') . ' (' . now()->format('H:i:s') . ')';
        $jerigen->actuator_states = $states;
        $jerigen->last_seen_at = now();
        $jerigen->status_koneksi = 'online';
        $jerigen->save();

        KontrolLog::create([
            'jerigen_id'     => $jerigen->id,
            'executed_at'    => now(),
            'skor_fuzzy'     => $jerigen->latestSensorLog?->skor_fuzzy ?? 78.0,
            'status_fuzzy'   => $jerigen->latestSensorLog?->status_fuzzy ?? 'Baik',
            'aturan_aktif'   => $data['aturan'] ?? 'ESP32 Relay ACK',
            'aktuator'       => $key,
            'aksi'           => $data['aktif'] ? 'RELAY ACK ON' : 'RELAY ACK OFF',
            'durasi'         => $data['durasi'] ?? 0,
            'trigger_sumber' => $jerigen->mode_kontrol === 'auto' ? 'fuzzy' : 'manual',
            'operator'       => 'esp32_edge_node',
            'mqtt_topic'     => "crab/{$jerigen->kode_unit}/actuator/state",
            'qos'            => 1,
            'catatan'        => 'Konfirmasi eksekusi relay optocoupler 4-kanal dari ESP32',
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
            'ok'                 => true,
            'kode_unit'          => $jerigen->kode_unit,
            'mode_kontrol'       => $jerigen->mode_kontrol,
            'interval_akuisisi'  => $jerigen->interval_akuisisi,
            'interval_heartbeat' => $jerigen->interval_heartbeat,
            'fuzzy_config'       => $jerigen->fuzzy_config ?: FuzzyMamdaniService::defaultInputConfig(),
            'kalibrasi_config'   => $jerigen->kalibrasi_config ?: [],
            'actuator_states'    => $jerigen->actuator_states ?: [],
            'server_time'        => now()->toIso8601String(),
        ]);
    }
}

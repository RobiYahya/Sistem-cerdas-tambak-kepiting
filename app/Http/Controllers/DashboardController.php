<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\Kepiting;
use App\Models\Nelayan;
use App\Models\SensorLog;
use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function index(Request $request, FuzzyMamdaniService $fuzzy)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $hasDeviceParam = $request->has('device') && $request->query('device') !== '';
        $shared = $this->buildSharedContext($request, $hasDeviceParam);

        if (! $hasDeviceParam) {
            session()->forget('selected_device_id');
            $shared['selectedDevice'] = null;
            $shared['selectedModel'] = null;
        }

        $devices = $shared['devices'];
        $totalDevices = count($devices);
        $onlineCount = collect($devices)->where('status', 'online')->count();
        $offlineCount = $totalDevices - $onlineCount;

        $optimalCount = collect($devices)->filter(fn ($d) => ($d['indeks'] ?? 0) >= 70)->count();
        $warningCount = $totalDevices - $optimalCount;

        $avgQualityRaw = $totalDevices > 0
            ? collect($devices)->avg(fn ($d) => (float) ($d['indeks'] ?? 0))
            : 0.0;
        $avgQuality = number_format($avgQualityRaw, 1, ',', '.');

        $selectedDevice = $shared['selectedDevice'];
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];

        $kualitas = [
            'status' => 'BAIK',
            'indeks' => 78.6,
            'sub'    => [
                ['label' => 'Indeks Kimia (IK)',   'nilai' => 76],
                ['label' => 'Indeks Osmotik (IO)', 'nilai' => 81],
                ['label' => 'Indeks Fisik (IF)',   'nilai' => 85],
            ],
        ];
        $sixParameters = [];
        $aktuators = [];
        $telemetriTrend = ['labels' => [], 'datasets' => []];
        $activeWarning = null;

        if ($selectedModel && $selectedDevice) {
            $log = $selectedModel->latestSensorLog;
            $inputs = [
                'ph'        => $log ? (float) $log->nilai_ph : 7.80,
                'salinitas' => $log ? (float) $log->salinitas_ppt : 26.4,
                'do'        => $log ? (float) $log->do_mgl : 6.10,
                'suhu'      => $log ? (float) $log->suhu_c : 32.4,
                'kekeruhan' => $log ? (float) $log->turbiditas_ntu : 18.0,
                'level_air' => $log ? (float) $log->level_air : 82.0,
            ];

            $eval = $fuzzy->evaluate($inputs, $selectedModel->fuzzy_config);

            $kualitas = [
                'status' => strtoupper($eval['status']),
                'indeks' => $eval['skor'],
                'sub'    => [
                    ['label' => 'Indeks Kimia (IK)',   'nilai' => round($eval['ik'])],
                    ['label' => 'Indeks Osmotik (IO)', 'nilai' => round($eval['io'])],
                    ['label' => 'Indeks Fisik (IF)',   'nilai' => round($eval['if_fisik'])],
                ],
            ];

            $selectedDevice['indeks'] = $eval['skor'];
            $selectedDevice['kualitas'] = strtoupper($eval['status']);

            $sixParameters = [
                ['id' => 'ph',        'label' => 'pH',        'nilai' => number_format($inputs['ph'], 2, ',', '.'),        'satuan' => '',     'fuzzy' => $eval['fuzz_summary']['ph']],
                ['id' => 'do',        'label' => 'DO',        'nilai' => number_format($inputs['do'], 2, ',', '.'),        'satuan' => 'mg/L', 'fuzzy' => $eval['fuzz_summary']['do']],
                ['id' => 'salinitas', 'label' => 'Salinitas', 'nilai' => number_format($inputs['salinitas'], 1, ',', '.'), 'satuan' => 'ppt',  'fuzzy' => $eval['fuzz_summary']['salinitas']],
                ['id' => 'suhu',      'label' => 'Suhu',      'nilai' => number_format($inputs['suhu'], 1, ',', '.'),      'satuan' => '°C',   'fuzzy' => $eval['fuzz_summary']['suhu']],
                ['id' => 'kekeruhan', 'label' => 'Kekeruhan', 'nilai' => number_format($inputs['kekeruhan'], 0, ',', '.'), 'satuan' => 'NTU',  'fuzzy' => $eval['fuzz_summary']['kekeruhan']],
                ['id' => 'level',     'label' => 'Level Air', 'nilai' => number_format($inputs['level_air'], 0, ',', '.'), 'satuan' => '%',    'fuzzy' => $eval['fuzz_summary']['level_air']],
            ];

            $actStates = $selectedModel->actuator_states ?: [];
            $aktuators = [
                [
                    'id'    => 'solenoid-valve',
                    'nama'  => 'Solenoid Valve',
                    'sub'   => ($actStates['solenoid_valve']['aktif'] ?? false)
                        ? 'Regulasi Salinitas & Air Masuk (Aktif)'
                        : 'Regulasi Salinitas & Air Masuk (Standby)',
                    'state' => ($actStates['solenoid_valve']['aktif'] ?? false) ? 'ON' : 'OFF',
                ],
                [
                    'id'    => 'aerator',
                    'nama'  => 'Aerator',
                    'sub'   => ($actStates['aerator']['aktif'] ?? true)
                        ? 'Injeksi Oksigen Terlarut 12V (Aktif)'
                        : 'Injeksi Oksigen Terlarut 12V (Standby)',
                    'state' => ($actStates['aerator']['aktif'] ?? true) ? 'ON' : 'OFF',
                ],
                [
                    'id'    => 'dosing-pump',
                    'nama'  => 'Dosing Pump',
                    'sub'   => ($actStates['dosing_pump']['aktif'] ?? false)
                        ? 'Injeksi Buffer pH 2 ml/siklus (Aktif)'
                        : 'Injeksi Buffer pH 2 ml/siklus (Aturan A5)',
                    'state' => ($actStates['dosing_pump']['aktif'] ?? false) ? 'ON' : 'OFF',
                ],
                [
                    'id'    => 'pompa-sirkulasi',
                    'nama'  => 'Pompa Sirkulasi',
                    'sub'   => ($actStates['pompa_sirkulasi']['aktif'] ?? true)
                        ? 'Resirkulasi & Homogenisasi 20L (Aktif)'
                        : 'Resirkulasi & Homogenisasi 20L (Standby)',
                    'state' => ($actStates['pompa_sirkulasi']['aktif'] ?? true) ? 'ON' : 'OFF',
                ],
            ];

            // Peringatan kontekstual dinamis sesuai kondisi sensor terkini
            if ($inputs['suhu'] > 32.0) {
                $activeWarning = [
                    'judul' => "Peringatan Suhu Permukaan {$selectedDevice['nama']}: " . number_format($inputs['suhu'], 1, ',', '.') . "°C",
                    'pesan' => 'Suhu melewati ambang batas optimal (31,0°C). Aerator dan Pompa Sirkulasi dipicu otomatis oleh sistem inferensi fuzzy (Aturan A8) untuk mengimbangi penurunan kelarutan oksigen.',
                ];
            } elseif ($inputs['do'] < 5.0) {
                $activeWarning = [
                    'judul' => "Peringatan Oksigen Terlarut {$selectedDevice['nama']}: " . number_format($inputs['do'], 2, ',', '.') . " mg/L",
                    'pesan' => 'Kadar DO berada di bawah ambang optimal 5,0 mg/L. Relay Aerator 12V diaktifkan berkelanjutan oleh mesin inferensi fuzzy (Aturan A6/A7).',
                ];
            } elseif ($inputs['ph'] > 8.5 || $inputs['ph'] < 7.0) {
                $activeWarning = [
                    'judul' => "Peringatan Derajat Keasaman (pH) {$selectedDevice['nama']}: " . number_format($inputs['ph'], 2, ',', '.'),
                    'pesan' => 'Nilai pH keluar dari rentang optimal Scylla serrata (7,5–8,5). Sistem mengevaluasi koreksi pH terkendali dengan penguncian salinitas (Aturan A3/A4/A5).',
                ];
            }

            // Ambil 8 titik tren 24 jam terakhir dari database
            $historyLogs = SensorLog::where('jerigen_id', $selectedModel->id)
                ->orderByDesc('recorded_at')
                ->limit(13)
                ->get()
                ->reverse()
                ->values();

            $labels = $historyLogs->map(function ($row, $idx) use ($historyLogs) {
                return $idx === $historyLogs->count() - 1 ? 'Sekarang' : $row->recorded_at->format('H:i');
            })->all();

            $telemetriTrend = [
                'labels'   => $labels,
                'datasets' => [
                    [
                        'id'          => 'ph',
                        'label'       => 'pH (' . number_format($inputs['ph'], 2, ',', '.') . ')',
                        'data'        => $historyLogs->map(fn ($r) => round((float) $r->nilai_ph, 2))->all(),
                        'borderColor' => '#00b884',
                    ],
                    [
                        'id'          => 'do',
                        'label'       => 'DO (' . number_format($inputs['do'], 2, ',', '.') . ' mg/L)',
                        'data'        => $historyLogs->map(fn ($r) => round((float) $r->do_mgl, 2))->all(),
                        'borderColor' => '#007fbe',
                    ],
                    [
                        'id'          => 'salinitas',
                        'label'       => 'Salinitas (' . number_format($inputs['salinitas'], 1, ',', '.') . ' ppt)',
                        'data'        => $historyLogs->map(fn ($r) => round((float) $r->salinitas_ppt, 1))->all(),
                        'borderColor' => '#8b5cf6',
                    ],
                    [
                        'id'          => 'suhu',
                        'label'       => 'Suhu (' . number_format($inputs['suhu'], 1, ',', '.') . ' °C)',
                        'data'        => $historyLogs->map(fn ($r) => round((float) $r->suhu_c, 1))->all(),
                        'borderColor' => '#f97316',
                    ],
                    [
                        'id'          => 'kekeruhan',
                        'label'       => 'Kekeruhan (' . number_format($inputs['kekeruhan'], 0, ',', '.') . ' NTU)',
                        'data'        => $historyLogs->map(fn ($r) => round((float) $r->turbiditas_ntu, 0))->all(),
                        'borderColor' => '#d49400',
                    ],
                    [
                        'id'          => 'level',
                        'label'       => 'Level Air (' . number_format($inputs['level_air'], 0, ',', '.') . '%)',
                        'data'        => $historyLogs->map(fn ($r) => round((float) $r->level_air, 0))->all(),
                        'borderColor' => '#00a7c5',
                    ],
                ],
            ];
        }

        return view('dashboard', array_merge($shared, compact(
            'totalDevices', 'onlineCount', 'offlineCount',
            'optimalCount', 'warningCount', 'avgQuality',
            'kualitas', 'sixParameters', 'aktuators', 'telemetriTrend', 'activeWarning'
        )));
    }

    public function storeDevice(Request $request, FuzzyMamdaniService $fuzzy)
    {
        if (! $this->isTeknisi()) {
            return redirect()->back()->with('pesan_warning', 'Akses ditolak: Hanya Teknisi/Admin yang dapat mendaftarkan node wadah baru.');
        }

        $request->validate([
            'nama'   => 'required|string|max:120',
            'lokasi' => 'nullable|string|max:150',
        ]);

        $nextNum = ((int) Jerigen::max('nomor_unit')) + 1;
        $letter = chr(64 + min($nextNum, 26));
        $kodeUnit = "AQ-BOX-{$letter}{$nextNum}";
        $token = 'CRAB-TOKEN-' . strtoupper(substr(md5(uniqid((string) $nextNum, true)), 0, 4));

        $nelayan = Nelayan::first();
        $defaultSets = [];
        foreach (FuzzyMamdaniService::defaultInputConfig() as $k => $m) {
            $defaultSets[$k] = $m['sets'];
        }

        $templateJerigen = Jerigen::first();

        $jerigen = Jerigen::create([
            'kode_unit'          => $kodeUnit,
            'nomor_unit'         => $nextNum,
            'nama'               => $request->input('nama'),
            'tipe'               => 'Bioreaktor Mini 20L',
            'lokasi'             => $request->input('lokasi') ?: 'Sektor Utama — Rak Bioreaktor',
            'kapasitas'          => 20,
            'status_aktif'       => true,
            'status_koneksi'     => 'online',
            'api_token'          => $token,
            'rssi'               => -67,
            'uptime_detik'       => 3600,
            'firmware_version'   => 'v2.4.1-esp32',
            'mode_kontrol'       => 'auto',
            'interval_akuisisi'  => 300,
            'interval_heartbeat' => 60,
            'fuzzy_config'       => $defaultSets,
            'kalibrasi_config'   => $templateJerigen?->kalibrasi_config,
            'actuator_states'    => $templateJerigen?->actuator_states,
            'last_seen_at'       => now(),
            'nelayan_id'         => $nelayan?->id,
        ]);

        Kepiting::create([
            'jerigen_id'    => $jerigen->id,
            'spesies'       => 'Scylla serrata',
            'tanggal_masuk' => now()->toDateString(),
            'berat_awal'    => 180.0,
            'status'        => 'aktif',
        ]);

        $sample = ['ph' => 7.95, 'salinitas' => 26.8, 'do' => 6.20, 'suhu' => 29.2, 'kekeruhan' => 16.0, 'level_air' => 80.0];
        $res = $fuzzy->evaluate($sample);

        SensorLog::create([
            'jerigen_id'     => $jerigen->id,
            'recorded_at'    => now(),
            'nilai_ph'       => $sample['ph'],
            'salinitas_ppt'  => $sample['salinitas'],
            'suhu_c'         => $sample['suhu'],
            'do_mgl'         => $sample['do'],
            'turbiditas_ntu' => $sample['kekeruhan'],
            'level_air'      => $sample['level_air'],
            'rssi'           => -67,
            'ik'             => $res['ik'],
            'io'             => $res['io'],
            'if_fisik'       => $res['if_fisik'],
            'skor_fuzzy'     => $res['skor'],
            'status_fuzzy'   => $res['status'],
            'aturan_aktif'   => array_map(fn ($r) => $r['id'], $res['active_rules']),
            'aksi_ringkas'   => $res['aksi_ringkas'],
        ]);

        return redirect()->route('dashboard')->with('pesan_sukses', "Wadah {$jerigen->nama} ({$jerigen->kode_unit}) berhasil didaftarkan! API Token: {$token}");
    }

    public function updateDevice(Request $request, string $id)
    {
        if (! $this->isTeknisi()) {
            return redirect()->back()->with('pesan_warning', 'Akses ditolak: Hanya Teknisi/Admin yang dapat mengubah informasi wadah.');
        }

        $request->validate([
            'nama'   => 'required|string|max:120',
            'lokasi' => 'nullable|string|max:150',
        ]);

        $jerigen = Jerigen::where('kode_unit', $id)->firstOrFail();
        $jerigen->update([
            'nama'   => $request->input('nama'),
            'lokasi' => $request->input('lokasi') ?: $jerigen->lokasi,
        ]);

        return redirect()->back()->with('pesan_sukses', "Informasi wadah {$id} berhasil diperbarui.");
    }

    public function destroyDevice(string $id)
    {
        if (! $this->isTeknisi()) {
            return redirect()->back()->with('pesan_warning', 'Akses ditolak: Hanya Teknisi/Admin yang dapat menghapus wadah.');
        }

        $jerigen = Jerigen::where('kode_unit', $id)->firstOrFail();
        $jerigen->delete();

        return redirect()->route('dashboard')->with('pesan_sukses', "Wadah {$id} telah dihapus dari sistem.");
    }

    /**
     * Endpoint simulasi telemetri MQTT crab/{unit}/telemetry + crab/{unit}/fuzzy.
     */
    public function simulateTelemetry(Request $request, string $kodeUnit, FuzzyMamdaniService $fuzzy, MqttAlertService $mqtt)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $jerigen = Jerigen::where('kode_unit', $kodeUnit)->firstOrFail();

        $validated = $request->validate([
            'ph'        => 'required|numeric|between:5,11',
            'salinitas' => 'required|numeric|between:0,40',
            'do'        => 'required|numeric|between:0,12',
            'suhu'      => 'required|numeric|between:20,40',
            'kekeruhan' => 'required|numeric|between:0,300',
            'level_air' => 'required|numeric|between:0,100',
        ]);

        $prevLog = $jerigen->latestSensorLog;
        $doSets = $jerigen->fuzzy_config['do'] ?? FuzzyMamdaniService::defaultInputConfig()['do']['sets'];
        $prevLowDo = $prevLog !== null && $fuzzy->trapmf((float) $prevLog->do_mgl, $doSets['Rendah']) > 0.8;

        $res = $fuzzy->evaluate($validated, $jerigen->fuzzy_config, $prevLowDo);
        $ruleCodes = array_values(array_map(fn ($r) => $r['id'], $res['active_rules']));

        SensorLog::create([
            'jerigen_id'     => $jerigen->id,
            'recorded_at'    => now(),
            'nilai_ph'       => $validated['ph'],
            'salinitas_ppt'  => $validated['salinitas'],
            'suhu_c'         => $validated['suhu'],
            'do_mgl'         => $validated['do'],
            'turbiditas_ntu' => $validated['kekeruhan'],
            'level_air'      => $validated['level_air'],
            'rssi'           => $jerigen->rssi ?? -68,
            'ik'             => $res['ik'],
            'io'             => $res['io'],
            'if_fisik'       => $res['if_fisik'],
            'skor_fuzzy'     => $res['skor'],
            'status_fuzzy'   => $res['status'],
            'aturan_aktif'   => $ruleCodes,
            'aksi_ringkas'   => $res['aksi_ringkas'],
        ]);

        if ($jerigen->mode_kontrol === 'auto') {
            $actStates = $jerigen->actuator_states ?: [];
            foreach ($res['actuators'] as $k => $st) {
                $actStates[$k]['aktif'] = $st['aktif'];
                $actStates[$k]['siklus'] = $st['siklus'];
                $actStates[$k]['konfirmasi'] = 'Dikonfirmasi ESP32: ' . ($st['aktif'] ? 'AKTIF' : 'STANDBY') . ' (Baru saja)';
            }
            $jerigen->actuator_states = $actStates;
        }
        $jerigen->status_koneksi = 'online';
        $jerigen->last_seen_at = now();
        $jerigen->save();

        $mqtt->publishMqtt($jerigen, 'telemetry', array_merge($validated, ['rssi' => $jerigen->rssi, 'ts' => now()->timestamp]), 1, 'subscribe');
        $mqtt->publishMqtt($jerigen, 'fuzzy', [
            'ik'           => $res['ik'],
            'io'           => $res['io'],
            'if'           => $res['if_fisik'],
            'skor'         => $res['skor'],
            'status'       => $res['status'],
            'aturan_aktif' => $ruleCodes,
        ], 1, 'subscribe');

        $mqtt->evaluateAndDispatchWaterAlert($jerigen, $res);

        return redirect()->back()->with('pesan_sukses', "Telemetri {$kodeUnit} diperbarui! Skor Centroid z* = " . number_format($res['skor'], 1, ',', '.') . " ({$res['status']}) · {$res['aksi_ringkas']}");
    }
}

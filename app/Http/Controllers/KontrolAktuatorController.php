<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Models\KontrolLog;
use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use Illuminate\Http\Request;

class KontrolAktuatorController extends Controller
{
    public function index(Request $request, FuzzyMamdaniService $fuzzy)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];

        if (! $selectedModel) {
            return redirect()->route('dashboard')->with('pesan_warning', 'Pilih wadah budidaya terlebih dahulu.');
        }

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

        $modeOtomatis = ($selectedModel->mode_kontrol ?? 'auto') === 'auto';
        $saved = $selectedModel->actuator_states ?: [];

        $catalog = [
            'aerator' => [
                'id'        => 'aerator',
                'kode_alat' => 'ACT-AER-01 • Aerasi Oksigen (DO)',
                'nama'      => 'Aerator',
                'icon'      => 'bi-wind',
                'daya'      => 350,
                'deskripsi' => 'Menyuplai injeksi oksigen terlarut 12V ke dalam jerigen bioreaktor 20L untuk mencegah stres dan hipoksia kepiting bakau (Scylla serrata).',
                'default_aturan' => 'Otomatis (Aturan A6/A8): DO < 5,0 mg/L atau Suhu > 32,0 °C',
            ],
            'pompa_sirkulasi' => [
                'id'        => 'pompa_sirkulasi',
                'kode_alat' => 'ACT-PMP-02 • Sirkulasi & Biofilter',
                'nama'      => 'Pompa Sirkulasi',
                'icon'      => 'bi-water',
                'daya'      => 250,
                'deskripsi' => 'Mengalirkan air wadah menuju sistem biofilter untuk penguraian amonia dan penyaringan partikel sedimen.',
                'default_aturan' => 'Otomatis (Aturan A8/A11): Resirkulasi biofilter rutin & kekeruhan > 40 NTU',
            ],
            'dosing_pump' => [
                'id'        => 'dosing_pump',
                'kode_alat' => 'ACT-DSP-03 • Koreksi pH & Buffer',
                'nama'      => 'Dosing Pump',
                'icon'      => 'bi-droplet-half',
                'daya'      => 60,
                'deskripsi' => 'Pompa mikro peristaltik 12V untuk injeksi cairan buffer penstabil pH bioreaktor 20L (maks 2 mL/siklus, maks 3 siklus/hari).',
                'default_aturan' => 'Otomatis (Aturan A4/A5): pH < 6,8 atau koreksi pH saat valve terkunci (jeda ≥ 30 menit)',
            ],
            'solenoid_valve' => [
                'id'        => 'solenoid_valve',
                'kode_alat' => 'ACT-VLV-04 • Regulasi Air & Salinitas',
                'nama'      => 'Solenoid Valve',
                'icon'      => 'bi-sliders2-vertical',
                'daya'      => 40,
                'deskripsi' => 'Katup solenoid elektrik 12V NC pengatur penambahan air tawar terkendali saat koreksi pH basa atau salinitas tinggi.',
                'default_aturan' => 'Otomatis (Aturan A3/A9/A12): Koreksi air tawar bila salinitas ≥ 22 ppt (Terdeteksi ' . number_format($inputs['salinitas'], 1, ',', '.') . ' ppt)',
            ],
        ];

        $aktuatorCards = [];
        $activeUnitsCount = 0;
        $totalWattActive = 0;
        $maxSystemWatt = 700; // 350 + 250 + 60 + 40

        foreach ($catalog as $key => $meta) {
            $st = $saved[$key] ?? [];
            $isAktif = (bool) ($st['aktif'] ?? ($eval['actuators'][$key]['aktif'] ?? false));
            $modeUnit = $modeOtomatis ? 'auto' : ($st['mode'] ?? 'manual');

            if ($isAktif) {
                $activeUnitsCount++;
                $totalWattActive += $meta['daya'];
            }

            $aktuatorCards[] = [
                'id'         => $key,
                'nama'       => $meta['nama'],
                'kode_alat'  => $meta['kode_alat'],
                'icon'       => $meta['icon'],
                'aktif'      => $isAktif,
                'mode'       => $modeUnit,
                'daya'       => $meta['daya'],
                'siklus'     => $st['siklus'] ?? ($isAktif ? '100% (Aktif)' : '0% (Standby)'),
                'aturan'     => $st['aturan'] ?? $meta['default_aturan'],
                'deskripsi'  => $meta['deskripsi'],
                'konfirmasi' => $st['konfirmasi'] ?? ($isAktif ? 'Dikonfirmasi ESP32: AKTIF' : 'Standby · Terkunci aman'),
            ];
        }

        $bebanPersen = min(100, (int) round(($totalWattActive / $maxSystemWatt) * 100));
        $autoUnitsCount = $modeOtomatis ? 4 : 0;
        $manualUnitsCount = $modeOtomatis ? 0 : 4;

        $recentLogs = KontrolLog::where('jerigen_id', $selectedModel->id)
            ->orderByDesc('executed_at')
            ->limit(8)
            ->get();

        return view('kontrol-aktuator', array_merge($shared, compact(
            'modeOtomatis', 'aktuatorCards', 'activeUnitsCount', 'totalWattActive',
            'bebanPersen', 'autoUnitsCount', 'manualUnitsCount', 'eval', 'recentLogs'
        )));
    }

    public function updateMode(Request $request, FuzzyMamdaniService $fuzzy, MqttAlertService $mqtt)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $request->validate([
            'kode_unit' => 'required|string',
            'mode'      => 'required|in:auto,manual',
        ]);

        $jerigen = Jerigen::where('kode_unit', $request->input('kode_unit'))->firstOrFail();
        $newMode = $request->input('mode');
        $jerigen->mode_kontrol = $newMode;

        $states = $jerigen->actuator_states ?: [];
        if ($newMode === 'auto') {
            $log = $jerigen->latestSensorLog;
            $eval = $fuzzy->evaluate([
                'ph'        => $log?->nilai_ph ?? 7.80,
                'salinitas' => $log?->salinitas_ppt ?? 26.4,
                'do'        => $log?->do_mgl ?? 6.10,
                'suhu'      => $log?->suhu_c ?? 32.4,
                'kekeruhan' => $log?->turbiditas_ntu ?? 18.0,
                'level_air' => $log?->level_air ?? 82.0,
            ], $jerigen->fuzzy_config);

            foreach ($eval['actuators'] as $k => $st) {
                $states[$k]['mode'] = 'auto';
                $states[$k]['aktif'] = $st['aktif'];
                $states[$k]['siklus'] = $st['siklus'];
                $states[$k]['konfirmasi'] = 'Autopilot Fuzzy aktif · ' . $st['catatan'];
            }
        } else {
            foreach (['aerator', 'pompa_sirkulasi', 'dosing_pump', 'solenoid_valve'] as $k) {
                $states[$k]['mode'] = 'manual';
            }
        }

        $jerigen->actuator_states = $states;
        $jerigen->save();

        KontrolLog::create([
            'jerigen_id'     => $jerigen->id,
            'executed_at'    => now(),
            'skor_fuzzy'     => $jerigen->latestSensorLog?->skor_fuzzy ?? 78.6,
            'status_fuzzy'   => $jerigen->latestSensorLog?->status_fuzzy ?? 'Baik',
            'aturan_aktif'   => $newMode === 'auto' ? 'Autopilot Fuzzy' : 'Override Manual',
            'aktuator'       => 'Seluruh Aktuator (Mode)',
            'aksi'           => $newMode === 'auto' ? 'MODE OTOMATIS AKTIF' : 'MODE MANUAL OPERATOR',
            'durasi'         => 0,
            'trigger_sumber' => 'manual',
            'operator'       => session('username', 'operator_tambak'),
            'mqtt_topic'     => "crab/{$jerigen->kode_unit}/actuator/cmd",
            'qos'            => 2,
            'catatan'        => "Pengalihan mode kendali ke " . strtoupper($newMode),
        ]);

        $mqtt->publishMqtt($jerigen, 'actuator/cmd', [
            'aktuator'       => 'mode',
            'aksi'           => $newMode,
            'durasi'         => 0,
            'token_pengguna' => session('username', 'operator_tambak'),
        ], 2);

        $msg = $newMode === 'auto'
            ? "Mode Otomatis (Autopilot Fuzzy) diaktifkan kembali pada {$jerigen->kode_unit} (QoS 2)."
            : "Mode Manual Operator aktif pada {$jerigen->kode_unit}. Anda kini dapat mengendalikan tiap sakelar aktuator secara individual.";

        return redirect()->route('kontrol-aktuator', ['device' => $jerigen->kode_unit])->with('pesan_sukses', $msg);
    }

    public function toggleActuator(Request $request, MqttAlertService $mqtt)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $request->validate([
            'kode_unit' => 'required|string',
            'aktuator'  => 'required|in:aerator,pompa_sirkulasi,dosing_pump,solenoid_valve',
            'state'     => 'required|in:on,off',
        ]);

        $jerigen = Jerigen::where('kode_unit', $request->input('kode_unit'))->firstOrFail();
        $aktKey = $request->input('aktuator');
        $turnOn = $request->input('state') === 'on';

        // Safety Interlock Check (Hal. 15-16 PDF):
        $latest = $jerigen->latestSensorLog;
        if ($aktKey === 'solenoid_valve' && $turnOn && $latest) {
            if ($latest->salinitas_ppt < 22.0) {
                return redirect()->back()->with('pesan_warning', 'Safety Interlock A4/A10 Aktif: Solenoid Valve dikunci karena salinitas saat ini < 22 ppt (' . number_format($latest->salinitas_ppt, 1, ',', '.') . ' ppt).');
            }
            if ($latest->level_air > 92.0) {
                return redirect()->back()->with('pesan_warning', 'Safety Interlock A13 Aktif: Solenoid Valve dikunci untuk mencegah luapan karena level air > 92%.');
            }
        }

        if ($aktKey === 'dosing_pump' && $turnOn) {
            if ($lockMsg = $this->checkDosingSafetyInterlock($jerigen)) {
                return redirect()->back()->with('pesan_warning', $lockMsg);
            }
        }

        $jerigen->mode_kontrol = 'manual';
        $states = $jerigen->actuator_states ?: [];
        $states[$aktKey]['mode'] = 'manual';
        $states[$aktKey]['aktif'] = $turnOn;
        $states[$aktKey]['siklus'] = $turnOn ? '100% (Manual ON)' : '0% (Manual OFF)';
        $states[$aktKey]['konfirmasi'] = 'Perintah Manual QoS 2: ' . ($turnOn ? 'AKTIF' : 'OFF') . ' (' . now()->format('H:i') . ' WIB)';
        $jerigen->actuator_states = $states;
        $jerigen->save();

        $names = [
            'aerator'         => 'Aerator',
            'pompa_sirkulasi' => 'Pompa Sirkulasi',
            'dosing_pump'     => 'Dosing Pump',
            'solenoid_valve'  => 'Solenoid Valve',
        ];

        KontrolLog::create([
            'jerigen_id'     => $jerigen->id,
            'executed_at'    => now(),
            'skor_fuzzy'     => $latest?->skor_fuzzy ?? 78.6,
            'status_fuzzy'   => $latest?->status_fuzzy ?? 'Baik',
            'aturan_aktif'   => 'Manual Override',
            'aktuator'       => $names[$aktKey] ?? $aktKey,
            'aksi'           => $turnOn ? 'MANUAL ON' : 'MANUAL OFF',
            'durasi'         => $turnOn ? 300 : 0,
            'trigger_sumber' => 'manual',
            'operator'       => session('username', 'operator_tambak'),
            'mqtt_topic'     => "crab/{$jerigen->kode_unit}/actuator/cmd",
            'qos'            => 2,
            'catatan'        => 'Intervensi manual operator melalui panel kontrol web',
        ]);

        $mqtt->publishMqtt($jerigen, 'actuator/cmd', [
            'aktuator'       => $aktKey,
            'aksi'           => $turnOn ? 'ON' : 'OFF',
            'durasi'         => $turnOn ? 300 : 0,
            'token_pengguna' => session('username', 'operator_tambak'),
        ], 2);

        if ($request->wantsJson()) {
            return response()->json(['ok' => true, 'state' => $turnOn ? 'ON' : 'OFF']);
        }

        return redirect()->route('kontrol-aktuator', ['device' => $jerigen->kode_unit])
            ->with('pesan_sukses', "Perintah {$names[$aktKey]} → " . ($turnOn ? 'ON' : 'OFF') . " diantrekan ke topik crab/{$jerigen->kode_unit}/actuator/cmd (QoS 2).");
    }

    public function instantDosing(Request $request, MqttAlertService $mqtt)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $request->validate(['kode_unit' => 'required|string']);
        $jerigen = Jerigen::where('kode_unit', $request->input('kode_unit'))->firstOrFail();

        if ($lockMsg = $this->checkDosingSafetyInterlock($jerigen)) {
            return redirect()->back()->with('pesan_warning', $lockMsg);
        }

        $states = $jerigen->actuator_states ?: [];
        $states['dosing_pump']['aktif'] = true;
        $states['dosing_pump']['siklus'] = 'Injeksi Terukur 2 mL';
        $states['dosing_pump']['konfirmasi'] = 'Injeksi Dosing 2 mL dieksekusi (' . now()->format('H:i') . ' WIB)';
        $jerigen->actuator_states = $states;
        $jerigen->save();

        KontrolLog::create([
            'jerigen_id'     => $jerigen->id,
            'executed_at'    => now(),
            'skor_fuzzy'     => $jerigen->latestSensorLog?->skor_fuzzy ?? 78.6,
            'status_fuzzy'   => $jerigen->latestSensorLog?->status_fuzzy ?? 'Baik',
            'aturan_aktif'   => 'A5 Dosing Terukur',
            'aktuator'       => 'Dosing Pump',
            'aksi'           => 'INJEKSI BUFFER 2 ML',
            'durasi'         => 8,
            'trigger_sumber' => 'manual',
            'operator'       => session('username', 'operator_tambak'),
            'mqtt_topic'     => "crab/{$jerigen->kode_unit}/actuator/cmd",
            'qos'            => 2,
            'catatan'        => 'Injeksi buffer pH instan 2 mL (batas aman maks 3 dosis/hari)',
        ]);

        $mqtt->publishMqtt($jerigen, 'actuator/cmd', [
            'aktuator'       => 'dosing_pump',
            'aksi'           => 'DOSE_2ML',
            'durasi'         => 8,
            'token_pengguna' => session('username', 'operator_tambak'),
        ], 2);

        return redirect()->route('kontrol-aktuator', ['device' => $jerigen->kode_unit])
            ->with('pesan_sukses', "Injeksi Dosing Instan (2 mL buffer pH) berhasil dikirim ke {$jerigen->kode_unit} via MQTT QoS 2.");
    }

    /**
     * Proteksi Hardware Aturan A5 (Hal. 15 PDF):
     * Maksimum 2 mL/siklus, jeda minimum 30 menit antar dosis, dan maksimum 3 siklus dalam 24 jam.
     */
    protected function checkDosingSafetyInterlock(Jerigen $jerigen): ?string
    {
        $recent30m = KontrolLog::where('jerigen_id', $jerigen->id)
            ->where('aktuator', 'Dosing Pump')
            ->whereIn('aksi', ['INJEKSI BUFFER 2 ML', 'MANUAL ON'])
            ->where('executed_at', '>=', now()->subMinutes(30))
            ->orderByDesc('executed_at')
            ->first();

        if ($recent30m) {
            $waitMin = max(1, 30 - (int) $recent30m->executed_at->diffInMinutes(now()));
            return "Safety Interlock A5 Aktif: Jeda minimum antar injeksi buffer pH adalah 30 menit untuk mencegah lonjakan kimiawi pada jerigen 20L (tunggu ±{$waitMin} menit lagi).";
        }

        $countToday = KontrolLog::where('jerigen_id', $jerigen->id)
            ->where('aktuator', 'Dosing Pump')
            ->whereIn('aksi', ['INJEKSI BUFFER 2 ML', 'MANUAL ON'])
            ->where('executed_at', '>=', now()->subHours(24))
            ->count();

        if ($countToday >= 3) {
            return 'Safety Interlock A5 Aktif: Batas maksimum 3 siklus injeksi buffer (total 6 mL / 24 jam) telah tercapai pada wadah ini.';
        }

        return null;
    }
}

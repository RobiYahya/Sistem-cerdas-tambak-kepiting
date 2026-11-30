<?php

namespace App\Http\Controllers;

use App\Models\Jerigen;
use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use Illuminate\Http\Request;

class PengaturanFuzzyController extends Controller
{
    public function index(Request $request, MqttAlertService $mqtt)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        if (! $this->isTeknisi()) {
            $url = $shared['selectedDevice']
                ? route('dashboard', ['device' => $shared['selectedDevice']['id']])
                : route('dashboard');
            return redirect($url)->with('pesan_warning', 'Akses dibatasi: Konfigurasi ambang fuzzy & sistem MQTT hanya dapat diakses oleh Teknisi/Admin (UC10).');
        }

        /** @var Jerigen|null $selectedModel */
        $selectedModel = $shared['selectedModel'];

        $defaultMeta = FuzzyMamdaniService::defaultInputConfig();
        $savedFuzzy = $selectedModel?->fuzzy_config ?: [];

        $fuzzyParams = [];
        foreach ($defaultMeta as $paramKey => $meta) {
            $sets = [];
            foreach ($meta['sets'] as $term => $abcd) {
                $vals = $savedFuzzy[$paramKey][$term] ?? $abcd;
                $sets[$term] = array_values(array_map('floatval', $vals));
            }
            $fuzzyParams[$paramKey] = [
                'label' => $meta['label'] . ' (' . $meta['unit'] . ')',
                'key'   => $paramKey,
                'sets'  => $sets,
            ];
        }

        $intervalAkuisisi = $selectedModel?->interval_akuisisi ?? 300;
        $intervalHeartbeat = $selectedModel?->interval_heartbeat ?? 60;
        $dispatchLive = $mqtt->isLiveDispatchEnabled();

        return view('pengaturan-fuzzy', array_merge($shared, compact(
            'fuzzyParams', 'intervalAkuisisi', 'intervalHeartbeat', 'dispatchLive'
        )));
    }

    public function saveFuzzyConfig(Request $request, MqttAlertService $mqtt)
    {
        if (! $this->isTeknisi()) {
            return redirect()->back()->with('pesan_warning', 'Hanya Teknisi yang diizinkan mengirim perubahan konfigurasi.');
        }

        $validated = $request->validate([
            'kode_unit'          => 'required|string',
            'interval_akuisisi'  => 'required|integer|between:30,3600',
            'interval_heartbeat' => 'required|integer|between:15,900',
            'sets'               => 'required|array',
        ]);

        $jerigen = Jerigen::where('kode_unit', $validated['kode_unit'])->firstOrFail();
        $defaultMeta = FuzzyMamdaniService::defaultInputConfig();
        $newSets = [];

        foreach ($defaultMeta as $paramKey => $meta) {
            $newSets[$paramKey] = [];
            foreach ($meta['sets'] as $term => $defaultAbcd) {
                $raw = $validated['sets'][$paramKey][$term] ?? $defaultAbcd;
                $a = (float) ($raw['a'] ?? $raw[0] ?? $defaultAbcd[0]);
                $b = (float) ($raw['b'] ?? $raw[1] ?? $defaultAbcd[1]);
                $c = (float) ($raw['c'] ?? $raw[2] ?? $defaultAbcd[2]);
                $d = (float) ($raw['d'] ?? $raw[3] ?? $defaultAbcd[3]);

                if (! ($a <= $b && $b <= $c && $c <= $d)) {
                    return redirect()->back()->withInput()->with(
                        'pesan_warning',
                        "Validasi batas monoton gagal pada parameter {$paramKey} himpunan '{$term}': wajib memenuhi a ≤ b ≤ c ≤ d (diterima [{$a}, {$b}, {$c}, {$d}])."
                    );
                }

                $newSets[$paramKey][$term] = [$a, $b, $c, $d];
            }
        }

        $jerigen->update([
            'interval_akuisisi'  => (int) $validated['interval_akuisisi'],
            'interval_heartbeat' => (int) $validated['interval_heartbeat'],
            'fuzzy_config'       => $newSets,
        ]);

        $modeLabel = $mqtt->isLiveDispatchEnabled() ? 'LIVE TLS 8883' : 'MOCK MODE';
        $mqtt->publishMqtt($jerigen, 'config', [
            'interval_akuisisi'  => (int) $validated['interval_akuisisi'],
            'interval_heartbeat' => (int) $validated['interval_heartbeat'],
            'membership_sets'    => $newSets,
            'updated_by'         => session('username', 'operator_tambak'),
            'ts'                 => now()->toIso8601String(),
        ], 2);

        return redirect()->route('pengaturan', ['device' => $jerigen->kode_unit])
            ->with('pesan_sukses', "Konfigurasi fuzzy & interval telemetri {$jerigen->kode_unit} berhasil divalidasi dan diantrekan ke topik crab/{$jerigen->kode_unit}/config (QoS 2 — {$modeLabel}).");
    }

    public function saveTelemetryConfig(Request $request, MqttAlertService $mqtt)
    {
        return $this->saveFuzzyConfig($request, $mqtt);
    }

    public function sendTestAlert(Request $request, MqttAlertService $mqtt)
    {
        if (! $this->isTeknisi()) {
            return redirect()->back()->with('pesan_warning', 'Hanya Teknisi yang diizinkan menjalankan uji dispatcher notifikasi.');
        }

        $validated = $request->validate([
            'kode_unit' => 'required|string',
            'prioritas' => 'required|in:kritis,tinggi,sedang,rendah',
        ]);

        $jerigen = Jerigen::where('kode_unit', $validated['kode_unit'])->firstOrFail();
        $prio = $validated['prioritas'];
        $modeLabel = $mqtt->isLiveDispatchEnabled() ? 'LIVE DISPATCH' : 'MOCK / LOG MODE';

        $titles = [
            'kritis' => 'Uji Notifikasi Kritis — Eskalasi WA, Telegram & Panggilan Bot',
            'tinggi' => 'Uji Notifikasi Tinggi — Pengulangan 10 Menit WA & Telegram',
            'sedang' => 'Uji Notifikasi Sedang — Ringkasan Aksi Otomatis Telegram',
            'rendah' => 'Uji Notifikasi Rendah — Pencatatan Riwayat Push In-App',
        ];

        $notif = $mqtt->dispatchAlert(
            $jerigen,
            $prio,
            $titles[$prio],
            'Uji Dispatcher Manual (' . strtoupper($prio) . ') • Alert QoS 2',
            "Pesan uji routing notifikasi tingkat " . strtoupper($prio) . " pada {$jerigen->nama} berhasil diproses melalui {$modeLabel}.",
            'test_dispatcher'
        );

        return redirect()->route('pengaturan', ['device' => $jerigen->kode_unit])
            ->with('pesan_sukses', "Uji notifikasi " . strtoupper($prio) . " diproses: {$notif->info_pengiriman}");
    }
}

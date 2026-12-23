<?php

namespace App\Http\Controllers;

use App\Services\FuzzyMamdaniService;
use App\Services\PrototypeTelemetry;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class InferensiFuzzyController extends Controller
{
    public function index(Request $request, FuzzyMamdaniService $fuzzy, PrototypeTelemetry $prototype): View|RedirectResponse
    {
        $legacyAvailable = $this->isTeknisi() && $prototype->legacyVisible();
        $legacyRequested = $request->boolean('legacy');
        abort_if($legacyRequested && (! $legacyAvailable || $request->has('device')), 404);
        $shared = $this->buildSharedContext($request, ! $legacyRequested);
        $device = $shared['selectedModel'];
        if ($device === null && ! $legacyRequested) {
            return redirect()->route('perangkat.index');
        }

        $logs = $device?->sensorLogs()->where('source', 'physical')
            ->latest('recorded_at')->latest('id')->limit(24)->get() ?? collect();
        $log = $logs->first();
        $inputs = $this->sensorInputs($log);
        $parameters = FuzzyMamdaniService::defaultInputConfig();
        $history = $logs->reverse()->values()->map(fn ($reading): array => [
            'value' => $reading->skor_fuzzy,
            'time' => $reading->recorded_at->toIso8601String(),
        ]);
        $historyLabel = 'Skor kualitas air';
        $historyUnit = '/100';
        $sampleAt = $log?->recorded_at;
        $legacy = $legacyRequested;

        $latestStatus = $device ? $this->deviceTelemetryStatus($device) : null;
        if ($legacy || $device?->sensor_profile === 'ds18b20') {
            $snapshot = $legacy ? $prototype->snapshot() : $prototype->deviceSnapshot($device);
            $inputs = $this->sensorInputs(null);
            $inputs['suhu'] = $snapshot['data']['suhu'] ?? null;
            $sampleAt = isset($snapshot['data']['received_at']) ? Carbon::parse($snapshot['data']['received_at']) : null;
            $latestStatus = $snapshot['status'];
            $history = collect($snapshot['history'] ?? [])->map(fn (array $reading): array => [
                'value' => $reading['suhu'],
                'time' => $reading['received_at'],
            ]);
            $historyLabel = 'Suhu air';
            $historyUnit = '°C';
        } elseif ($device !== null) {
            $latestFrame = DB::table('six_sensor_frames')->where('source', 'physical')->where('unit_code', $device->kode_unit)
                ->latest('sampled_at')->latest('id')->first();
            if ($latestFrame !== null && ($sampleAt === null || Carbon::parse($latestFrame->sampled_at, 'UTC')->gte($sampleAt))) {
                $sampleAt = Carbon::parse($latestFrame->sampled_at, 'UTC');
                $inputs = json_decode($latestFrame->readings, true, flags: JSON_THROW_ON_ERROR);
                if ($latestFrame->status === 'sensor_fault') {
                    $latestStatus = 'sensor_fault';
                }
            }
        }

        $fresh = $sampleAt?->gt(now()->subSeconds(max(60, (int) $device?->interval_akuisisi * 3))) ?? false;
        $complete = ! in_array(null, $inputs, true)
            && ($device?->installed_sensors === null || count($device->installed_sensors) === count($parameters));
        $previous = $logs->get(1);
        $lowDoSet = $device?->fuzzy_config['do']['Rendah'] ?? $parameters['do']['sets']['Rendah'];
        $prevLowDo = $sampleAt !== null && $previous?->do_mgl !== null
            && $previous->recorded_at->gt($sampleAt->copy()->subSeconds(2 * max(30, (int) $device?->interval_akuisisi)))
            && $fuzzy->trapmf($previous->do_mgl, $lowDoSet) > 0.8;
        $eval = $fresh && $complete && $latestStatus === 'online'
            ? $fuzzy->evaluate($inputs, $device->fuzzy_config, $prevLowDo)
            : null;
        $fuzzyAvailable = $eval['valid'] ?? false;
        $summary = compact('inputs', 'parameters', 'history', 'historyLabel', 'historyUnit', 'latestStatus', 'fuzzyAvailable', 'legacy', 'legacyAvailable', 'sampleAt', 'fresh', 'complete');

        if (! $fuzzyAvailable) {
            return view('inferensi-fuzzy', array_merge($shared, $summary));
        }

        // Siapkan 6 kartu Tahap 1 lengkap dengan geometri poligon trapesium SVG [a,b,c,d]
        $fuzzCards = [];
        $formatDecimals = [
            'ph' => 2,
            'salinitas' => 1,
            'do' => 2,
            'suhu' => 1,
            'kekeruhan' => 0,
            'level_air' => 0,
        ];

        foreach ($eval['config'] as $key => $meta) {
            $min = (float) $meta['min'];
            $max = (float) $meta['max'];
            $span = max(0.001, $max - $min);

            $polygons = [];
            $colors = [
                0 => ['stroke' => '#ef4444', 'fill' => 'rgba(239,68,68,0.12)'],
                1 => ['stroke' => '#10b981', 'fill' => 'rgba(16,185,129,0.12)'],
                2 => ['stroke' => '#f59e0b', 'fill' => 'rgba(245,158,11,0.12)'],
            ];

            $setRows = [];
            $i = 0;
            foreach ($meta['sets'] as $term => $abcd) {
                [$a, $b, $c, $d] = $abcd;
                $xMap = fn (float $v) => round(14 + (max($min, min($max, $v)) - $min) / $span * 310, 1);

                $xa = $xMap($a);
                $xb = $xMap($b);
                $xc = $xMap($c);
                $xd = $xMap($d);

                $ya = ($a == $b) ? 10 : 56;
                $yd = ($c == $d) ? 10 : 56;

                $pts = "{$xa},56 {$xa},{$ya} {$xb},10 {$xc},10 {$xd},{$yd} {$xd},56";
                $col = $colors[$i % 3];
                $polygons[] = [
                    'points' => $pts,
                    'stroke' => $col['stroke'],
                    'fill' => $col['fill'],
                ];

                $deg = $eval['mu'][$key][$term] ?? 0.0;
                $abcdStr = implode(', ', array_map(fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.'), $abcd));

                $setRows[] = [
                    'term' => $term,
                    'abcd' => "[{$abcdStr}]",
                    'mu' => $deg,
                    'mu_fmt' => number_format($deg, 2, ',', '.'),
                    'pct' => round($deg * 100, 1),
                    'bar_col' => $i === 0 ? '#ef4444' : ($i === 1 ? '#12a847' : '#f59e0b'),
                ];
                $i++;
            }

            $val = $eval['crisp'][$key];
            $markerX = round(14 + (max($min, min($max, $val)) - $min) / $span * 310, 1);

            $fuzzCards[] = [
                'key' => $key,
                'label' => $meta['label'],
                'nilai' => number_format($val, $formatDecimals[$key] ?? 1, ',', '.'),
                'satuan' => $meta['unit'],
                'marker_x' => $markerX,
                'polygons' => $polygons,
                'sets' => $setRows,
            ];
        }

        // Tahap 2: Sub-FIS
        $subSistem = [
            [
                'kode' => 'FIS-1 (IK)',
                'nama' => 'Indeks Kimiawi (IK)',
                'subtitle' => 'pH + Oksigen Terlarut (DO) — 9 Aturan (R1–R9)',
                'nilai' => $eval['ik'],
                'format' => number_format($eval['ik'], 1, ',', '.'),
            ],
            [
                'kode' => 'FIS-2 (IO)',
                'nama' => 'Indeks Osmotik (IO)',
                'subtitle' => 'Salinitas + Suhu Air — 9 Aturan (R10–R18)',
                'nilai' => $eval['io'],
                'format' => number_format($eval['io'], 1, ',', '.'),
            ],
            [
                'kode' => 'FIS-3 (IF)',
                'nama' => 'Indeks Fisik (IF)',
                'subtitle' => 'Kekeruhan + Level Air — 9 Aturan (R19–R27)',
                'nilai' => $eval['if_fisik'],
                'format' => number_format($eval['if_fisik'], 1, ',', '.'),
            ],
        ];

        // Tahap 4: Agregasi & Centroid
        $agregasi = [
            'skor' => $eval['skor'],
            'format' => number_format($eval['skor'], 1, ',', '.'),
            'status' => $eval['status'],
            'curve' => $eval['curve'],
        ];

        $aturanAktif = $this->paginateCollection(collect($eval['active_rules']), 8, 'rules_page', 'pager-rules');

        // Safety Interlocks (Aturan A4, A5, A8, A10, A13) sesuai Figma & Hal. 15-16 PDF
        $safetyInterlocks = [
            [
                'kode' => 'A4',
                'judul' => 'Proteksi Dosing pH & Penguncian Salinitas',
                'kondisi' => 'Kondisi: SKA Kurang Baik, μ(pH Basa) > 0,5, namun salinitas < 22 ppt.',
                'aksi' => 'Kunci Solenoid Valve tetap OFF agar salinitas tidak anjlok; gunakan Dosing Pump buffer terukur.',
            ],
            [
                'kode' => 'A5',
                'judul' => 'Siklus Terbatas Dosing Buffer pH',
                'kondisi' => 'Kondisi: pH menyimpang asam (μ > 0,5) dan jeda minimum ≥ 30 menit terpenuhi.',
                'aksi' => 'Aktifkan Dosing Pump maksimal 2 mL/siklus, batas maksimum 3 siklus/hari.',
            ],
            [
                'kode' => 'A8',
                'judul' => 'Kompensasi Kelarutan Oksigen & Termal',
                'kondisi' => 'Kondisi: Suhu meningkat (> 32 °C / μ Panas > 0,5) menurunkan kelarutan O₂.',
                'aksi' => 'Aktifkan Aerator + Pompa Sirkulasi 12V simultan tanpa menambah air tawar.',
            ],
            [
                'kode' => 'A10',
                'judul' => 'Proteksi Penguncian Salinitas Rendah',
                'kondisi' => 'Kondisi: Sensor SEN0244 mendeteksi μ(Salinitas Rendah) > 0,6 (< 15 ppt).',
                'aksi' => 'Kunci seluruh masukan air tawar Solenoid Valve & kirim notifikasi tambah air laut manual.',
            ],
            [
                'kode' => 'A13',
                'judul' => 'Proteksi Luapan & Darurat SKA Buruk',
                'kondisi' => 'Kondisi: Ultrasonik JSN-SR04T mendeteksi μ(Level Penuh) > 0,8 atau SKA < 30 (A14).',
                'aksi' => 'Kunci masukan air Solenoid Valve, aktifkan Aerator darurat, kirim alert QoS 2 (crab/{unit}/alert).',
            ],
        ];

        return view('inferensi-fuzzy', array_merge($shared, $summary, compact(
            'fuzzCards', 'subSistem', 'aturanAktif', 'agregasi', 'safetyInterlocks', 'eval'
        )));
    }
}

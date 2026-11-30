<?php

namespace App\Http\Controllers;

use App\Services\FuzzyMamdaniService;
use Illuminate\Http\Request;

class InferensiFuzzyController extends Controller
{
    public function index(Request $request, FuzzyMamdaniService $fuzzy)
    {
        if (! session('is_logged_in', false)) {
            return redirect()->route('login');
        }

        $shared = $this->buildSharedContext($request, true);
        $selectedModel = $shared['selectedModel'];
        $selectedDevice = $shared['selectedDevice'];

        $log = $selectedModel?->latestSensorLog;
        $inputs = [
            'ph'        => $log ? (float) $log->nilai_ph : 7.80,
            'salinitas' => $log ? (float) $log->salinitas_ppt : 22.4,
            'do'        => $log ? (float) $log->do_mgl : 6.10,
            'suhu'      => $log ? (float) $log->suhu_c : 28.6,
            'kekeruhan' => $log ? (float) $log->turbiditas_ntu : 18.0,
            'level_air' => $log ? (float) $log->level_air : 82.0,
        ];

        $eval = $fuzzy->evaluate($inputs, $selectedModel?->fuzzy_config);

        // Siapkan 6 kartu Tahap 1 lengkap dengan geometri poligon trapesium SVG [a,b,c,d]
        $fuzzCards = [];
        $formatDecimals = [
            'ph'        => 2,
            'salinitas' => 1,
            'do'        => 2,
            'suhu'      => 1,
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
                    'fill'   => $col['fill'],
                ];

                $deg = $eval['mu'][$key][$term] ?? 0.0;
                $abcdStr = implode(', ', array_map(fn ($n) => rtrim(rtrim(number_format((float) $n, 2, '.', ''), '0'), '.'), $abcd));

                $setRows[] = [
                    'term'     => $term,
                    'abcd'     => "[{$abcdStr}]",
                    'mu'       => $deg,
                    'mu_fmt'   => number_format($deg, 2, ',', '.'),
                    'pct'      => round($deg * 100, 1),
                    'bar_col'  => $i === 0 ? '#ef4444' : ($i === 1 ? '#12a847' : '#f59e0b'),
                ];
                $i++;
            }

            $val = $inputs[$key];
            $markerX = round(14 + (max($min, min($max, $val)) - $min) / $span * 310, 1);

            $fuzzCards[] = [
                'key'      => $key,
                'label'    => $meta['label'],
                'nilai'    => number_format($val, $formatDecimals[$key] ?? 1, ',', '.'),
                'satuan'   => $meta['unit'],
                'marker_x' => $markerX,
                'polygons' => $polygons,
                'sets'     => $setRows,
            ];
        }

        // Tahap 2: Sub-FIS
        $subSistem = [
            [
                'kode'     => 'FIS-1 (IK)',
                'nama'     => 'Indeks Kimiawi (IK)',
                'subtitle' => 'pH + Oksigen Terlarut (DO) — 9 Aturan (R1–R9)',
                'nilai'    => $eval['ik'],
                'format'   => number_format($eval['ik'], 1, ',', '.'),
            ],
            [
                'kode'     => 'FIS-2 (IO)',
                'nama'     => 'Indeks Osmotik (IO)',
                'subtitle' => 'Salinitas + Suhu Air — 9 Aturan (R10–R18)',
                'nilai'    => $eval['io'],
                'format'   => number_format($eval['io'], 1, ',', '.'),
            ],
            [
                'kode'     => 'FIS-3 (IF)',
                'nama'     => 'Indeks Fisik (IF)',
                'subtitle' => 'Kekeruhan + Level Air — 9 Aturan (R19–R27)',
                'nilai'    => $eval['if_fisik'],
                'format'   => number_format($eval['if_fisik'], 1, ',', '.'),
            ],
        ];

        // Tahap 4: Agregasi & Centroid
        $agregasi = [
            'skor'   => $eval['skor'],
            'format' => number_format($eval['skor'], 1, ',', '.'),
            'status' => $eval['status'],
            'curve'  => $eval['curve'],
        ];

        $aturanAktif = $eval['active_rules'];

        // Safety Interlocks (Aturan A4, A5, A8, A10, A13) sesuai Figma & Hal. 15-16 PDF
        $safetyInterlocks = [
            [
                'kode'    => 'A4',
                'judul'   => 'Proteksi Dosing pH & Penguncian Salinitas',
                'kondisi' => 'Kondisi: SKA Kurang Baik, μ(pH Basa) > 0,5, namun salinitas < 22 ppt.',
                'aksi'    => 'Kunci Solenoid Valve tetap OFF agar salinitas tidak anjlok; gunakan Dosing Pump buffer terukur.',
            ],
            [
                'kode'    => 'A5',
                'judul'   => 'Siklus Terbatas Dosing Buffer pH',
                'kondisi' => 'Kondisi: pH menyimpang asam (μ > 0,5) dan jeda minimum ≥ 30 menit terpenuhi.',
                'aksi'    => 'Aktifkan Dosing Pump maksimal 2 mL/siklus, batas maksimum 3 siklus/hari.',
            ],
            [
                'kode'    => 'A8',
                'judul'   => 'Kompensasi Kelarutan Oksigen & Termal',
                'kondisi' => 'Kondisi: Suhu meningkat (> 32 °C / μ Panas > 0,5) menurunkan kelarutan O₂.',
                'aksi'    => 'Aktifkan Aerator + Pompa Sirkulasi 12V simultan tanpa menambah air tawar.',
            ],
            [
                'kode'    => 'A10',
                'judul'   => 'Proteksi Penguncian Salinitas Rendah',
                'kondisi' => 'Kondisi: Sensor SEN0244 mendeteksi μ(Salinitas Rendah) > 0,6 (< 15 ppt).',
                'aksi'    => 'Kunci seluruh masukan air tawar Solenoid Valve & kirim notifikasi tambah air laut manual.',
            ],
            [
                'kode'    => 'A13',
                'judul'   => 'Proteksi Luapan & Darurat SKA Buruk',
                'kondisi' => 'Kondisi: Ultrasonik JSN-SR04T mendeteksi μ(Level Penuh) > 0,8 atau SKA < 30 (A14).',
                'aksi'    => 'Kunci masukan air Solenoid Valve, aktifkan Aerator darurat, kirim alert QoS 2 (crab/{unit}/alert).',
            ],
        ];

        return view('inferensi-fuzzy', array_merge($shared, compact(
            'fuzzCards', 'subSistem', 'aturanAktif', 'agregasi', 'safetyInterlocks'
        )));
    }
}

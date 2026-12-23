<?php

namespace App\Services;

class FuzzyMamdaniService
{
    /** @return array<string, array{float, float, bool}> */
    public static function optimalRanges(): array
    {
        return [
            'ph' => [7.5, 8.5, true],
            'do' => [5.0, 8.0, true],
            'salinitas' => [25.0, 30.0, true],
            'suhu' => [28.0, 32.0, true],
            'kekeruhan' => [0.0, 50.0, false],
            'level_air' => [65.0, 90.0, true],
        ];
    }

    /**
     * Default parameter fungsi keanggotaan trapesium [a, b, c, d]
     * sesuai Tabel Parameter Fungsi Keanggotaan Variabel Masukan (Hal. 9-10 PDF).
     */
    public static function defaultInputConfig(): array
    {
        return [
            'ph' => [
                'label' => 'pH Air (Sensor pH-4502C)',
                'short' => 'pH',
                'unit' => 'pH',
                'min' => 5.0,
                'max' => 11.0,
                'optimal' => '7,5 – 8,5',
                'sets' => [
                    'Asam' => [5.0, 5.0, 6.8, 7.5],
                    'Normal' => [7.2, 7.6, 8.4, 8.7],
                    'Basa' => [8.4, 9.0, 11.0, 11.0],
                ],
            ],
            'salinitas' => [
                'label' => 'Salinitas (SEN0244 EC/TDS)',
                'short' => 'Salinitas',
                'unit' => 'ppt',
                'min' => 0.0,
                'max' => 40.0,
                'optimal' => '25 – 30 ppt',
                'sets' => [
                    'Rendah' => [0.0, 0.0, 10.0, 20.0],
                    'Optimal' => [15.0, 22.0, 30.0, 33.0],
                    'Tinggi' => [30.0, 35.0, 40.0, 40.0],
                ],
            ],
            'do' => [
                'label' => 'Oksigen Terlarut / DO (Gravity DO)',
                'short' => 'DO',
                'unit' => 'mg/L',
                'min' => 0.0,
                'max' => 12.0,
                'optimal' => '5 – 8 mg/L',
                'sets' => [
                    'Rendah' => [0.0, 0.0, 3.0, 5.0],
                    'Cukup' => [4.0, 5.0, 8.0, 9.0],
                    'Tinggi' => [8.0, 9.0, 12.0, 12.0],
                ],
            ],
            'suhu' => [
                'label' => 'Suhu Air (DS18B20 Waterproof)',
                'short' => 'Suhu',
                'unit' => '°C',
                'min' => 20.0,
                'max' => 40.0,
                'optimal' => '28 – 32 °C',
                'sets' => [
                    'Dingin' => [20.0, 20.0, 25.0, 28.0],
                    'Optimal' => [26.0, 28.0, 32.0, 33.0],
                    'Panas' => [32.0, 34.0, 40.0, 40.0],
                ],
            ],
            'kekeruhan' => [
                'label' => 'Kekeruhan (SEN0189 Turbidity)',
                'short' => 'Kekeruhan',
                'unit' => 'NTU',
                'min' => 0.0,
                'max' => 300.0,
                'optimal' => '< 50 NTU',
                'sets' => [
                    'Jernih' => [0.0, 0.0, 30.0, 60.0],
                    'Keruh' => [40.0, 80.0, 150.0, 180.0],
                    'Sangat Keruh' => [150.0, 200.0, 300.0, 300.0],
                ],
            ],
            'level_air' => [
                'label' => 'Level Air (JSN-SR04T Ultrasonik)',
                'short' => 'Level Air',
                'unit' => '%',
                'min' => 0.0,
                'max' => 100.0,
                'optimal' => '65 – 90 %',
                'sets' => [
                    'Rendah' => [0.0, 0.0, 40.0, 60.0],
                    'Normal' => [50.0, 65.0, 90.0, 95.0],
                    'Penuh' => [90.0, 95.0, 100.0, 100.0],
                ],
            ],
        ];
    }

    /**
     * Fungsi keanggotaan keluaran FIS Tingkat-1 (IK, IO, IF) [0..100] (Hal. 11 PDF).
     */
    public static function subFisOutputSets(): array
    {
        return [
            'Buruk' => [0.0, 0.0, 25.0, 45.0],
            'Sedang' => [30.0, 48.0, 62.0, 80.0],
            'Baik' => [65.0, 80.0, 100.0, 100.0],
        ];
    }

    /**
     * Fungsi keanggotaan keluaran FIS Tingkat-2 (Status Kualitas Air / SKA) [0..100] (Hal. 12 PDF).
     */
    public static function skaOutputSets(): array
    {
        return [
            'Buruk' => [0.0, 0.0, 15.0, 30.0],
            'Kurang Baik' => [20.0, 35.0, 45.0, 55.0],
            'Baik' => [45.0, 58.0, 72.0, 82.0],
            'Sangat Baik' => [75.0, 88.0, 100.0, 100.0],
        ];
    }

    /**
     * Evaluasi derajat keanggotaan trapesium μ(x; a, b, c, d).
     */
    public function trapmf(float $x, array $params): float
    {
        [$a, $b, $c, $d] = array_map('floatval', $params);

        // Bahu kiri (left-shoulder): a == b
        if ($a == $b && $x <= $c) {
            return 1.0;
        }
        // Bahu kanan (right-shoulder): c == d
        if ($c == $d && $x >= $b) {
            return 1.0;
        }

        if ($x <= $a || $x >= $d) {
            return 0.0;
        }
        if ($x >= $b && $x <= $c) {
            return 1.0;
        }
        if ($x > $a && $x < $b) {
            return ($b - $a) > 0 ? max(0.0, min(1.0, ($x - $a) / ($b - $a))) : 1.0;
        }
        if ($x > $c && $x < $d) {
            return ($d - $c) > 0 ? max(0.0, min(1.0, ($d - $x) / ($d - $c))) : 1.0;
        }

        return 0.0;
    }

    /**
     * Basis Aturan FIS-1 (Indeks Kimiawi: pH + DO, R1-R9) — Hal. 12-13 PDF.
     */
    public static function rulesFis1(): array
    {
        return [
            ['id' => 'R1', 'ph' => 'Asam',   'do' => 'Rendah', 'out' => 'Buruk'],
            ['id' => 'R2', 'ph' => 'Asam',   'do' => 'Cukup',  'out' => 'Buruk'],
            ['id' => 'R3', 'ph' => 'Asam',   'do' => 'Tinggi', 'out' => 'Sedang'],
            ['id' => 'R4', 'ph' => 'Normal', 'do' => 'Rendah', 'out' => 'Sedang'],
            ['id' => 'R5', 'ph' => 'Normal', 'do' => 'Cukup',  'out' => 'Baik'],
            ['id' => 'R6', 'ph' => 'Normal', 'do' => 'Tinggi', 'out' => 'Baik'],
            ['id' => 'R7', 'ph' => 'Basa',   'do' => 'Rendah', 'out' => 'Buruk'],
            ['id' => 'R8', 'ph' => 'Basa',   'do' => 'Cukup',  'out' => 'Sedang'],
            ['id' => 'R9', 'ph' => 'Basa',   'do' => 'Tinggi', 'out' => 'Sedang'],
        ];
    }

    /**
     * Basis Aturan FIS-2 (Indeks Osmotik: Salinitas + Suhu, R10-R18) — Hal. 13 PDF.
     */
    public static function rulesFis2(): array
    {
        return [
            ['id' => 'R10', 'salinitas' => 'Rendah',  'suhu' => 'Dingin',  'out' => 'Buruk'],
            ['id' => 'R11', 'salinitas' => 'Rendah',  'suhu' => 'Optimal', 'out' => 'Buruk'],
            ['id' => 'R12', 'salinitas' => 'Rendah',  'suhu' => 'Panas',   'out' => 'Buruk'],
            ['id' => 'R13', 'salinitas' => 'Optimal', 'suhu' => 'Dingin',  'out' => 'Sedang'],
            ['id' => 'R14', 'salinitas' => 'Optimal', 'suhu' => 'Optimal', 'out' => 'Baik'],
            ['id' => 'R15', 'salinitas' => 'Optimal', 'suhu' => 'Panas',   'out' => 'Sedang'],
            ['id' => 'R16', 'salinitas' => 'Tinggi',  'suhu' => 'Dingin',  'out' => 'Buruk'],
            ['id' => 'R17', 'salinitas' => 'Tinggi',  'suhu' => 'Optimal', 'out' => 'Sedang'],
            ['id' => 'R18', 'salinitas' => 'Tinggi',  'suhu' => 'Panas',   'out' => 'Buruk'],
        ];
    }

    /**
     * Basis Aturan FIS-3 (Indeks Fisik: Kekeruhan + Level Air, R19-R27) — Hal. 13-14 PDF.
     */
    public static function rulesFis3(): array
    {
        return [
            ['id' => 'R19', 'kekeruhan' => 'Jernih',       'level_air' => 'Rendah', 'out' => 'Sedang'],
            ['id' => 'R20', 'kekeruhan' => 'Jernih',       'level_air' => 'Normal', 'out' => 'Baik'],
            ['id' => 'R21', 'kekeruhan' => 'Jernih',       'level_air' => 'Penuh',  'out' => 'Baik'],
            ['id' => 'R22', 'kekeruhan' => 'Keruh',        'level_air' => 'Rendah', 'out' => 'Buruk'],
            ['id' => 'R23', 'kekeruhan' => 'Keruh',        'level_air' => 'Normal', 'out' => 'Sedang'],
            ['id' => 'R24', 'kekeruhan' => 'Keruh',        'level_air' => 'Penuh',  'out' => 'Sedang'],
            ['id' => 'R25', 'kekeruhan' => 'Sangat Keruh', 'level_air' => 'Rendah', 'out' => 'Buruk'],
            ['id' => 'R26', 'kekeruhan' => 'Sangat Keruh', 'level_air' => 'Normal', 'out' => 'Buruk'],
            ['id' => 'R27', 'kekeruhan' => 'Sangat Keruh', 'level_air' => 'Penuh',  'out' => 'Buruk'],
        ];
    }

    /**
     * Basis Aturan FIS-4 (Agregasi Status Kualitas Air: IK + IO + IF, R28-R54) — Hal. 14-15 PDF.
     */
    public static function rulesFis4(): array
    {
        return [
            ['id' => 'R28', 'ik' => 'Buruk',  'io' => 'Buruk',  'if' => 'Buruk',  'out' => 'Buruk',       'bobot' => 0],
            ['id' => 'R29', 'ik' => 'Buruk',  'io' => 'Buruk',  'if' => 'Sedang', 'out' => 'Buruk',       'bobot' => 1],
            ['id' => 'R30', 'ik' => 'Buruk',  'io' => 'Buruk',  'if' => 'Baik',   'out' => 'Buruk',       'bobot' => 2],
            ['id' => 'R31', 'ik' => 'Buruk',  'io' => 'Sedang', 'if' => 'Buruk',  'out' => 'Buruk',       'bobot' => 2],
            ['id' => 'R32', 'ik' => 'Buruk',  'io' => 'Sedang', 'if' => 'Sedang', 'out' => 'Buruk',       'bobot' => 3],
            ['id' => 'R33', 'ik' => 'Buruk',  'io' => 'Sedang', 'if' => 'Baik',   'out' => 'Kurang Baik', 'bobot' => 4],
            ['id' => 'R34', 'ik' => 'Buruk',  'io' => 'Baik',   'if' => 'Buruk',  'out' => 'Kurang Baik', 'bobot' => 4],
            ['id' => 'R35', 'ik' => 'Buruk',  'io' => 'Baik',   'if' => 'Sedang', 'out' => 'Kurang Baik', 'bobot' => 5],
            ['id' => 'R36', 'ik' => 'Buruk',  'io' => 'Baik',   'if' => 'Baik',   'out' => 'Kurang Baik', 'bobot' => 6],
            ['id' => 'R37', 'ik' => 'Sedang', 'io' => 'Buruk',  'if' => 'Buruk',  'out' => 'Buruk',       'bobot' => 2],
            ['id' => 'R38', 'ik' => 'Sedang', 'io' => 'Buruk',  'if' => 'Sedang', 'out' => 'Buruk',       'bobot' => 3],
            ['id' => 'R39', 'ik' => 'Sedang', 'io' => 'Buruk',  'if' => 'Baik',   'out' => 'Kurang Baik', 'bobot' => 4],
            ['id' => 'R40', 'ik' => 'Sedang', 'io' => 'Sedang', 'if' => 'Buruk',  'out' => 'Kurang Baik', 'bobot' => 4],
            ['id' => 'R41', 'ik' => 'Sedang', 'io' => 'Sedang', 'if' => 'Sedang', 'out' => 'Kurang Baik', 'bobot' => 5],
            ['id' => 'R42', 'ik' => 'Sedang', 'io' => 'Sedang', 'if' => 'Baik',   'out' => 'Kurang Baik', 'bobot' => 6],
            ['id' => 'R43', 'ik' => 'Sedang', 'io' => 'Baik',   'if' => 'Buruk',  'out' => 'Kurang Baik', 'bobot' => 6],
            ['id' => 'R44', 'ik' => 'Sedang', 'io' => 'Baik',   'if' => 'Sedang', 'out' => 'Baik',        'bobot' => 7],
            ['id' => 'R45', 'ik' => 'Sedang', 'io' => 'Baik',   'if' => 'Baik',   'out' => 'Baik',        'bobot' => 8],
            ['id' => 'R46', 'ik' => 'Baik',   'io' => 'Buruk',  'if' => 'Buruk',  'out' => 'Kurang Baik', 'bobot' => 4],
            ['id' => 'R47', 'ik' => 'Baik',   'io' => 'Buruk',  'if' => 'Sedang', 'out' => 'Kurang Baik', 'bobot' => 5],
            ['id' => 'R48', 'ik' => 'Baik',   'io' => 'Buruk',  'if' => 'Baik',   'out' => 'Kurang Baik', 'bobot' => 6],
            ['id' => 'R49', 'ik' => 'Baik',   'io' => 'Sedang', 'if' => 'Buruk',  'out' => 'Kurang Baik', 'bobot' => 6],
            ['id' => 'R50', 'ik' => 'Baik',   'io' => 'Sedang', 'if' => 'Sedang', 'out' => 'Baik',        'bobot' => 7],
            ['id' => 'R51', 'ik' => 'Baik',   'io' => 'Sedang', 'if' => 'Baik',   'out' => 'Baik',        'bobot' => 8],
            ['id' => 'R52', 'ik' => 'Baik',   'io' => 'Baik',   'if' => 'Buruk',  'out' => 'Baik',        'bobot' => 8],
            ['id' => 'R53', 'ik' => 'Baik',   'io' => 'Baik',   'if' => 'Sedang', 'out' => 'Baik',        'bobot' => 9],
            ['id' => 'R54', 'ik' => 'Baik',   'io' => 'Baik',   'if' => 'Baik',   'out' => 'Sangat Baik', 'bobot' => 10],
        ];
    }

    /**
     * Defuzzifikasi Centroid of Area (CoA) pada rentang [0..100].
     */
    public function defuzzifyCentroid(array $clippedConsequents, array $outputSets, float $step = 0.5): array
    {
        if (! is_finite($step) || $step < 0.01 || $step > 100.0) {
            throw new \InvalidArgumentException('Centroid step must be between 0.01 and 100.');
        }

        $num = 0.0;
        $den = 0.0;
        $curve = [];

        for ($z = 0.0; $z <= 100.0001; $z += $step) {
            $muAgg = 0.0;
            foreach ($outputSets as $term => $params) {
                $alpha = $clippedConsequents[$term] ?? 0.0;
                if ($alpha > 0.0) {
                    $muZ = min($alpha, $this->trapmf($z, $params));
                    if ($muZ > $muAgg) {
                        $muAgg = $muZ;
                    }
                }
            }
            $num += $z * $muAgg;
            $den += $muAgg;

            if (fmod($z, 2.0) == 0.0) {
                $curve[] = ['z' => round($z, 1), 'mu' => round($muAgg, 4)];
            }
        }

        $centroid = $den > 0.0 ? round($num / $den, 1) : 50.0;

        return [
            'centroid' => $centroid,
            'curve' => $curve,
            'valid' => $den > 0.0,
        ];
    }

    /**
     * Klasifikasi label Status Kualitas Air (SKA) berdasarkan skor Centroid z*.
     */
    public function classifySka(float $score): string
    {
        if ($score < 30.0) {
            return 'Buruk';
        }
        if ($score < 55.0) {
            return 'Kurang Baik';
        }
        if ($score < 82.0) {
            return 'Baik';
        }

        return 'Sangat Baik';
    }

    /**
     * Evaluasi lengkap 4 tahap Mamdani Hierarkis (54 aturan inferensi + 14 aturan aksi A1-A14).
     */
    public function evaluate(array $inputs, ?array $customSets = null, bool $prevLowDo = false): array
    {
        $config = self::defaultInputConfig();
        if ($customSets) {
            foreach ($customSets as $paramKey => $sets) {
                if (isset($config[$paramKey]['sets']) && is_array($sets)) {
                    foreach ($sets as $setName => $abcd) {
                        if (isset($config[$paramKey]['sets'][$setName]) && is_array($abcd) && count($abcd) === 4
                            && count(array_filter($abcd, 'is_numeric')) === 4) {
                            $values = array_values(array_map('floatval', $abcd));
                            if (count(array_filter($values, 'is_finite')) === 4
                                && $values[0] <= $values[1] && $values[1] <= $values[2] && $values[2] <= $values[3]) {
                                $config[$paramKey]['sets'][$setName] = $values;
                            }
                        }
                    }
                }
            }
        }

        $crisp = [
            'ph' => max(5.0, min(11.0, (float) ($inputs['ph'] ?? 7.80))),
            'salinitas' => max(0.0, min(40.0, (float) ($inputs['salinitas'] ?? 26.4))),
            'do' => max(0.0, min(12.0, (float) ($inputs['do'] ?? 6.10))),
            'suhu' => max(20.0, min(40.0, (float) ($inputs['suhu'] ?? 28.6))),
            'kekeruhan' => max(0.0, min(300.0, (float) ($inputs['kekeruhan'] ?? 18.0))),
            'level_air' => max(0.0, min(100.0, (float) ($inputs['level_air'] ?? 82.0))),
        ];

        // ===== TAHAP 1: FUZZIFIKASI =====
        $mu = [];
        $fuzzSummary = [];
        foreach ($config as $key => $meta) {
            $mu[$key] = [];
            $activeParts = [];
            foreach ($meta['sets'] as $term => $abcd) {
                $deg = $this->trapmf($crisp[$key], $abcd);
                $mu[$key][$term] = $deg;
                if ($deg > 0) {
                    $activeParts[] = $term.' '.number_format($deg, 2, ',', '.');
                }
            }
            $fuzzSummary[$key] = implode(' · ', $activeParts) ?: 'Di luar rentang';
        }

        $subOutSets = self::subFisOutputSets();
        $activeRules = [];

        // ===== TAHAP 2A: FIS-1 (Indeks Kimiawi: pH + DO) =====
        $clipIk = ['Buruk' => 0.0, 'Sedang' => 0.0, 'Baik' => 0.0];
        foreach (self::rulesFis1() as $r) {
            $alpha = min($mu['ph'][$r['ph']] ?? 0.0, $mu['do'][$r['do']] ?? 0.0);
            if ($alpha > 0.0) {
                $clipIk[$r['out']] = max($clipIk[$r['out']], $alpha);
                $activeRules[] = [
                    'id' => $r['id'],
                    'kelompok' => 'FIS-1 Kimiawi (R1–R9)',
                    'anteseden' => "pH {$r['ph']} ∧ DO {$r['do']}",
                    'alpha' => round($alpha, 3),
                    'konsekuen' => "IK = {$r['out']}",
                ];
            }
        }
        $ikRes = $this->defuzzifyCentroid($clipIk, $subOutSets);
        $ikScore = $ikRes['centroid'];

        // ===== TAHAP 2B: FIS-2 (Indeks Osmotik: Salinitas + Suhu) =====
        $clipIo = ['Buruk' => 0.0, 'Sedang' => 0.0, 'Baik' => 0.0];
        foreach (self::rulesFis2() as $r) {
            $alpha = min($mu['salinitas'][$r['salinitas']] ?? 0.0, $mu['suhu'][$r['suhu']] ?? 0.0);
            if ($alpha > 0.0) {
                $clipIo[$r['out']] = max($clipIo[$r['out']], $alpha);
                $activeRules[] = [
                    'id' => $r['id'],
                    'kelompok' => 'FIS-2 Osmotik (R10–R18)',
                    'anteseden' => "Salinitas {$r['salinitas']} ∧ Suhu {$r['suhu']}",
                    'alpha' => round($alpha, 3),
                    'konsekuen' => "IO = {$r['out']}",
                ];
            }
        }
        $ioRes = $this->defuzzifyCentroid($clipIo, $subOutSets);
        $ioScore = $ioRes['centroid'];

        // ===== TAHAP 2C: FIS-3 (Indeks Fisik: Kekeruhan + Level Air) =====
        $clipIf = ['Buruk' => 0.0, 'Sedang' => 0.0, 'Baik' => 0.0];
        foreach (self::rulesFis3() as $r) {
            $alpha = min($mu['kekeruhan'][$r['kekeruhan']] ?? 0.0, $mu['level_air'][$r['level_air']] ?? 0.0);
            if ($alpha > 0.0) {
                $clipIf[$r['out']] = max($clipIf[$r['out']], $alpha);
                $activeRules[] = [
                    'id' => $r['id'],
                    'kelompok' => 'FIS-3 Fisik (R19–R27)',
                    'anteseden' => "Kekeruhan {$r['kekeruhan']} ∧ Level Air {$r['level_air']}",
                    'alpha' => round($alpha, 3),
                    'konsekuen' => "IF = {$r['out']}",
                ];
            }
        }
        $ifRes = $this->defuzzifyCentroid($clipIf, $subOutSets);
        $ifScore = $ifRes['centroid'];

        // ===== TAHAP 4: FIS-4 (Agregasi Status Kualitas Air, R28-R54) =====
        $muIk = [];
        $muIo = [];
        $muIf = [];
        foreach ($subOutSets as $term => $params) {
            $muIk[$term] = round($this->trapmf($ikScore, $params), 3);
            $muIo[$term] = round($this->trapmf($ioScore, $params), 3);
            $muIf[$term] = round($this->trapmf($ifScore, $params), 3);
        }

        // Kaidah utama SKPPL berlaku ketika Buruk dominan pada IK dan IO, termasuk nilai seri.
        $bothPoor = $muIk['Buruk'] > 0 && $muIk['Buruk'] === max($muIk)
            && $muIo['Buruk'] > 0 && $muIo['Buruk'] === max($muIo);
        $skaOutSets = self::skaOutputSets();
        $clipSka = ['Buruk' => 0.0, 'Kurang Baik' => 0.0, 'Baik' => 0.0, 'Sangat Baik' => 0.0];
        foreach (self::rulesFis4() as $r) {
            if ($bothPoor && ($r['ik'] !== 'Buruk' || $r['io'] !== 'Buruk')) {
                continue;
            }
            $alpha = min($muIk[$r['ik']] ?? 0.0, $muIo[$r['io']] ?? 0.0, $muIf[$r['if']] ?? 0.0);
            if ($alpha > 0.0) {
                $clipSka[$r['out']] = max($clipSka[$r['out']], $alpha);
                $activeRules[] = [
                    'id' => $r['id'],
                    'kelompok' => 'Basis Kualitas R28–R54',
                    'anteseden' => "IK {$r['ik']} ∧ IO {$r['io']} ∧ IF {$r['if']}",
                    'alpha' => round($alpha, 3),
                    'konsekuen' => "SKA = {$r['out']} (FIS-4 Centroid)",
                ];
            }
        }

        $skaRes = $this->defuzzifyCentroid($clipSka, $skaOutSets);
        $skaScore = $skaRes['centroid'];
        $valid = $ikRes['valid'] && $ioRes['valid'] && $ifRes['valid'] && $skaRes['valid'];
        $skaStatus = $valid ? $this->classifySka($skaScore) : 'Tidak valid';

        // ===== EVALUASI 14 ATURAN AKSI AKTUATOR (A1–A14) + SAFETY INTERLOCKS (Hal. 15-16 PDF) =====
        $actuatorEval = $this->evaluateActuatorRules($crisp, $mu, $skaScore, $skaStatus, $prevLowDo);
        foreach ($actuatorEval['rules'] as $ar) {
            $activeRules[] = $ar;
        }

        return [
            'crisp' => $crisp,
            'config' => $config,
            'mu' => $mu,
            'fuzz_summary' => $fuzzSummary,
            'ik' => $ikScore,
            'io' => $ioScore,
            'if_fisik' => $ifScore,
            'skor' => $skaScore,
            'status' => $skaStatus,
            'valid' => $valid,
            'clip_ska' => $clipSka,
            'curve' => $skaRes['curve'],
            'active_rules' => $activeRules,
            'actuators' => $actuatorEval['states'],
            'aksi_ringkas' => $actuatorEval['summary'],
            'interlocks' => $actuatorEval['interlocks'],
        ];
    }

    /**
     * Evaluasi berjenjang Basis Aturan Aksi Aktuator A1–A14 (Hal. 15-16 PDF):
     * Aturan pengaman (A4, A10, A13) diperiksa lebih dahulu dan mengunci masukan air tawar/valve bila aktif.
     */
    public function evaluateActuatorRules(array $crisp, array $mu, float $skaScore, string $skaStatus, bool $prevLowDo = false): array
    {
        $rules = [];
        $valveLocked = false;
        $interlocks = [
            'A4' => false,
            'A10' => false,
            'A13' => false,
        ];

        $states = [
            'solenoid_valve' => ['aktif' => false, 'siklus' => 'Tertutup (0%)', 'catatan' => 'Standby · Katup terkunci tertutup aman', 'rule' => 'Standby'],
            'aerator' => ['aktif' => false, 'siklus' => 'Standby',       'catatan' => 'Standby · Siklus pemeliharaan',         'rule' => 'Standby'],
            'pompa_sirkulasi' => ['aktif' => false, 'siklus' => '0% (Standby)',  'catatan' => 'Standby · Resirkulasi biofilter siap',  'rule' => 'Standby'],
            'dosing_pump' => ['aktif' => false, 'siklus' => '0% (Standby)',  'catatan' => 'Standby · Maks 2 mL/siklus, jeda 30m',  'rule' => 'Standby'],
        ];

        if ($skaStatus === 'Tidak valid') {
            return ['states' => $states, 'rules' => [], 'summary' => 'Inferensi tidak valid', 'interlocks' => $interlocks];
        }

        // 1. Evaluasi Aturan Pengaman Berlapis Lebih Dahulu (A4, A10, A13)
        if ($mu['level_air']['Penuh'] > 0.8) {
            $valveLocked = true;
            $interlocks['A13'] = true;
            $states['solenoid_valve']['catatan'] = 'Terkunci (Aturan A13) · Risiko luapan air';
            $states['solenoid_valve']['rule'] = 'A13';
            $rules[] = [
                'id' => 'A13',
                'kelompok' => 'Pengaman A1–A14',
                'anteseden' => 'μ(Level Penuh) > 0,8',
                'alpha' => $mu['level_air']['Penuh'],
                'konsekuen' => 'Seluruh masukan air terkunci + Notifikasi risiko luapan',
            ];
        }

        if ($mu['salinitas']['Rendah'] > 0.6) {
            $valveLocked = true;
            $interlocks['A10'] = true;
            if (! $interlocks['A13']) {
                $states['solenoid_valve']['catatan'] = 'Terkunci (Aturan A10) · Penguncian salinitas rendah';
                $states['solenoid_valve']['rule'] = 'A10';
            }
            $rules[] = [
                'id' => 'A10',
                'kelompok' => 'Pengaman A1–A14',
                'anteseden' => 'μ(Salinitas Rendah) > 0,6',
                'alpha' => $mu['salinitas']['Rendah'],
                'konsekuen' => 'Masukan air tawar terkunci + Notifikasi tambah air laut manual',
            ];
        }

        if ($skaStatus === 'Kurang Baik' && $mu['ph']['Basa'] > 0.5 && $crisp['salinitas'] < 22.0) {
            $valveLocked = true;
            $interlocks['A4'] = true;
            if (! $interlocks['A13'] && ! $interlocks['A10']) {
                $states['solenoid_valve']['catatan'] = 'Terkunci (Aturan A4) · Salinitas < 22 ppt';
                $states['solenoid_valve']['rule'] = 'A4';
            }
            $states['dosing_pump'] = [
                'aktif' => true,
                'siklus' => 'Dosis Buffer Terukur',
                'catatan' => 'Aktif (Aturan A4) · Alternatif saat Solenoid Valve terkunci',
                'rule' => 'A4',
            ];
            $rules[] = [
                'id' => 'A4',
                'kelompok' => 'Pengaman A1–A14',
                'anteseden' => 'SKA Kurang Baik ∧ μ(pH Basa) > 0,5 ∧ Salinitas < 22 ppt',
                'alpha' => $mu['ph']['Basa'],
                'konsekuen' => 'Solenoid Valve terkunci; Dosing Pump aktif terukur',
            ];
        }

        // 2. Evaluasi Aturan Koreksi Spesifik Parameter (A3, A5, A6, A7, A8, A9, A11, A12)
        if ($skaStatus === 'Kurang Baik' && $mu['ph']['Basa'] > 0.5 && $crisp['salinitas'] >= 22.0 && ! $valveLocked) {
            $states['solenoid_valve'] = [
                'aktif' => true,
                'siklus' => 'Buka 10–15 detik (maks 750 mL)',
                'catatan' => 'Aktif (Aturan A3) · Koreksi pH basa via air tawar',
                'rule' => 'A3',
            ];
            $rules[] = [
                'id' => 'A3',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'SKA Kurang Baik ∧ μ(pH Basa) > 0,5 ∧ Salinitas ≥ 22 ppt',
                'alpha' => $mu['ph']['Basa'],
                'konsekuen' => 'Solenoid Valve buka 10–15 detik (maks 750 mL/siklus)',
            ];
        }

        if ($mu['ph']['Asam'] > 0.5) {
            $states['dosing_pump'] = [
                'aktif' => true,
                'siklus' => '2 mL/siklus (Maks 3x/hari)',
                'catatan' => 'Aktif (Aturan A5) · Injeksi buffer kapur bertahap, jeda min 30m',
                'rule' => 'A5',
            ];
            $rules[] = [
                'id' => 'A5',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'μ(pH Asam) > 0,5',
                'alpha' => $mu['ph']['Asam'],
                'konsekuen' => 'Dosing Pump dosis bertahap 2 mL/siklus (jeda ≥ 30 menit)',
            ];
        }

        if ($mu['do']['Rendah'] > 0.8 && $prevLowDo) {
            $states['aerator'] = [
                'aktif' => true,
                'siklus' => '100% Kontinu (Darurat DO)',
                'catatan' => 'Aktif (Aturan A7) · Hipoksia 2 siklus berturut-turut',
                'rule' => 'A7',
            ];
            $states['pompa_sirkulasi'] = [
                'aktif' => true,
                'siklus' => '100% (Aktif Simultan)',
                'catatan' => 'Aktif (Aturan A7) · Sirkulasi darurat DO rendah',
                'rule' => 'A7',
            ];
            $rules[] = [
                'id' => 'A7',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'μ(DO Rendah) > 0,8 selama 2 siklus',
                'alpha' => $mu['do']['Rendah'],
                'konsekuen' => 'Aerator ON + Pompa Sirkulasi ON + Notifikasi Prioritas Tinggi',
            ];
        }

        if ($mu['do']['Rendah'] > 0.4) {
            if ($states['aerator']['rule'] !== 'A7') {
                $states['aerator'] = [
                    'aktif' => true,
                    'siklus' => 'Kontinu hingga DO ≥ 5 mg/L',
                    'catatan' => 'Aktif (Aturan A6) · Suplai oksigen berkelanjutan (maks 60m)',
                    'rule' => 'A6',
                ];
            }
            $rules[] = [
                'id' => 'A6',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'μ(DO Rendah) > 0,4',
                'alpha' => $mu['do']['Rendah'],
                'konsekuen' => 'Aerator aktif berkelanjutan hingga DO ≥ 5 mg/L',
            ];
        }

        if ($mu['suhu']['Panas'] > 0.5) {
            if (! $valveLocked) {
                $valveLocked = true;
                $states['solenoid_valve'] = [
                    'aktif' => false,
                    'siklus' => 'Tertutup (0%)',
                    'catatan' => 'Kompensasi termal tanpa masukan air tawar',
                    'rule' => 'A8',
                ];
            }
            if (! in_array($states['aerator']['rule'], ['A6', 'A7'], true)) {
                $states['aerator'] = [
                    'aktif' => true,
                    'siklus' => 'Aktif (Kompensasi Termal)',
                    'catatan' => 'Aktif (Aturan A8)',
                    'rule' => 'A8',
                ];
            }
            if ($states['pompa_sirkulasi']['rule'] !== 'A7') {
                $states['pompa_sirkulasi'] = [
                    'aktif' => true,
                    'siklus' => '100% (Aktif)',
                    'catatan' => 'Aktif (Aturan A8)',
                    'rule' => 'A8',
                ];
            }
            $rules[] = [
                'id' => 'A8',
                'kelompok' => 'Basis Kontrol A1-A14',
                'anteseden' => 'Keanggotaan Suhu Panas > 0,5',
                'alpha' => $mu['suhu']['Panas'],
                'konsekuen' => 'Tingkatkan aerasi dan sirkulasi tanpa membuka katup air tawar',
            ];
        }

        if ($mu['salinitas']['Tinggi'] > 0.6 && ! $valveLocked) {
            $states['solenoid_valve'] = [
                'aktif' => true,
                'siklus' => 'Bertahap maks 250 mL/siklus',
                'catatan' => 'Aktif (Aturan A9) · Pengenceran hingga salinitas ≤ 33 ppt',
                'rule' => 'A9',
            ];
            $rules[] = [
                'id' => 'A9',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'μ(Salinitas Tinggi) > 0,6',
                'alpha' => $mu['salinitas']['Tinggi'],
                'konsekuen' => 'Solenoid Valve buka bertahap hingga salinitas ≤ 33 ppt',
            ];
        }

        if ($mu['kekeruhan']['Keruh'] > 0.5) {
            if (! $states['pompa_sirkulasi']['aktif']) {
                $states['pompa_sirkulasi'] = [
                    'aktif' => true,
                    'siklus' => '5 menit / 30 menit (Maks 6x/hari)',
                    'catatan' => 'Aktif (Aturan A11)',
                    'rule' => 'A11',
                ];
            }
            $rules[] = [
                'id' => 'A11',
                'kelompok' => 'Basis Kontrol A1-A14',
                'anteseden' => 'Keanggotaan Kekeruhan Keruh > 0,5',
                'alpha' => $mu['kekeruhan']['Keruh'],
                'konsekuen' => 'Pompa sirkulasi aktif 5 menit tiap 30 menit',
            ];
        }

        if ($mu['level_air']['Rendah'] > 0.5 && ! $valveLocked && $crisp['salinitas'] >= 22.0 && ! $states['solenoid_valve']['aktif']) {
            $states['solenoid_valve'] = [
                'aktif' => true,
                'siklus' => 'Isi hingga level normal',
                'catatan' => 'Aktif (Aturan A12) · Pengisian level air terkendali',
                'rule' => 'A12',
            ];
            $rules[] = [
                'id' => 'A12',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'μ(Level Rendah) > 0,5 ∧ Salinitas aman',
                'alpha' => $mu['level_air']['Rendah'],
                'konsekuen' => 'Solenoid Valve isi hingga level normal',
            ];
        }

        // 3. Evaluasi Aturan Tingkat SKA Global (A1, A2, A14)
        if ($skaStatus === 'Buruk') {
            $states['aerator']['aktif'] = true;
            $states['aerator']['siklus'] = '100% Darurat (A14)';
            $states['aerator']['rule'] = 'A14';
            $states['pompa_sirkulasi']['aktif'] = true;
            $states['pompa_sirkulasi']['siklus'] = '100% Darurat (A14)';
            $states['pompa_sirkulasi']['rule'] = 'A14';
            $rules[] = [
                'id' => 'A14',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'SKA = Buruk (z* < 30)',
                'alpha' => 1.0,
                'konsekuen' => 'Aksi gabungan darurat + notifikasi prioritas Tinggi',
            ];
        } elseif ($skaStatus === 'Sangat Baik') {
            if (! $states['aerator']['aktif']) {
                $states['aerator'] = [
                    'aktif' => false,
                    'siklus' => 'Idle (10 mnt / 2 jam)',
                    'catatan' => 'Hemat energi (Aturan A1) · Aerator 10 menit tiap 2 jam',
                    'rule' => 'A1',
                ];
            }
            $rules[] = [
                'id' => 'A1',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'SKA = Sangat Baik (z* ≥ 82)',
                'alpha' => 1.0,
                'konsekuen' => 'Seluruh aktuator idle; Aerator 10 menit tiap 2 jam',
            ];
        } elseif ($skaStatus === 'Baik') {
            if (! $states['aerator']['aktif']) {
                $states['aerator'] = [
                    'aktif' => true,
                    'siklus' => 'Siklus 15 menit/jam',
                    'catatan' => 'Aktif (Aturan A2) · Pemeliharaan aerasi rutin 15 mnt/jam',
                    'rule' => 'A2',
                ];
            }
            $rules[] = [
                'id' => 'A2',
                'kelompok' => 'Basis Kontrol A1–A14',
                'anteseden' => 'SKA = Baik (55 ≤ z* < 82)',
                'alpha' => 1.0,
                'konsekuen' => 'Aerator siklus 15 menit tiap jam',
            ];
        }

        if ($interlocks['A13'] && $states['dosing_pump']['aktif']) {
            $states['dosing_pump'] = [
                'aktif' => false,
                'siklus' => 'Terkunci',
                'catatan' => 'Pengaman luapan A13 menahan pemberian dosis',
                'rule' => 'A13',
            ];
        }

        // Bangun ringkasan aksi
        $activeCodes = array_values(array_unique(array_map(fn ($r) => $r['id'], $rules)));
        $activeNames = [];
        if ($states['aerator']['aktif']) {
            $activeNames[] = 'Aerator ON';
        }
        if ($states['pompa_sirkulasi']['aktif']) {
            $activeNames[] = 'Pompa Sirkulasi ON';
        }
        if ($states['solenoid_valve']['aktif']) {
            $activeNames[] = 'Valve Air Tawar';
        }
        if ($states['dosing_pump']['aktif']) {
            $activeNames[] = 'Dosing Buffer';
        }

        $summary = empty($activeNames)
            ? 'Idle ('.implode(', ', $activeCodes ?: ['A1']).')'
            : implode(' + ', $activeNames).' ('.implode(', ', $activeCodes).')';

        return [
            'states' => $states,
            'rules' => $rules,
            'summary' => $summary,
            'interlocks' => $interlocks,
        ];
    }
}

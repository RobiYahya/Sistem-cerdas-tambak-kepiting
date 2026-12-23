<?php

namespace Tests\Unit;

use App\Services\FuzzyMamdaniService;
use PHPUnit\Framework\TestCase;

class FuzzyMamdaniServiceTest extends TestCase
{
    private FuzzyMamdaniService $fuzzy;

    protected function setUp(): void
    {
        parent::setUp();
        $this->fuzzy = new FuzzyMamdaniService;
    }

    public function test_all_54_hierarchical_mamdani_rules_are_complete_and_unique(): void
    {
        $fis1 = FuzzyMamdaniService::rulesFis1();
        $fis2 = FuzzyMamdaniService::rulesFis2();
        $fis3 = FuzzyMamdaniService::rulesFis3();
        $fis4 = FuzzyMamdaniService::rulesFis4();

        $this->assertCount(9, $fis1, 'FIS-1 Kimiawi (pH x DO) harus memiliki 9 aturan (3x3).');
        $this->assertCount(9, $fis2, 'FIS-2 Osmotik (Salinitas x Suhu) harus memiliki 9 aturan (3x3).');
        $this->assertCount(9, $fis3, 'FIS-3 Fisik (Kekeruhan x Level Air) harus memiliki 9 aturan (3x3).');
        $this->assertCount(27, $fis4, 'FIS-4 Agregasi SKA (IK x IO x IF) harus memiliki 27 aturan (3x3x3).');

        $allRules = array_merge($fis1, $fis2, $fis3, $fis4);
        $ids = array_column($allRules, 'id');

        $this->assertCount(54, array_unique($ids), 'Seluruh ID aturan R1..R54 harus unik tanpa duplikasi.');
        for ($i = 1; $i <= 54; $i++) {
            $this->assertContains("R{$i}", $ids, "Aturan R{$i} harus tersedia.");
        }

        // Pastikan kombinasi anteseden masing-masing sub-FIS tidak duplikat
        $comb1 = array_map(fn ($r) => "{$r['ph']}|{$r['do']}", $fis1);
        $comb2 = array_map(fn ($r) => "{$r['salinitas']}|{$r['suhu']}", $fis2);
        $comb3 = array_map(fn ($r) => "{$r['kekeruhan']}|{$r['level_air']}", $fis3);
        $comb4 = array_map(fn ($r) => "{$r['ik']}|{$r['io']}|{$r['if']}", $fis4);

        $this->assertCount(9, array_unique($comb1));
        $this->assertCount(9, array_unique($comb2));
        $this->assertCount(9, array_unique($comb3));
        $this->assertCount(27, array_unique($comb4));
    }

    public function test_trapezoidal_membership_function_handles_shoulders_and_slopes(): void
    {
        // Bahu kiri: Asam [5.0, 5.0, 6.8, 7.5]
        $this->assertSame(1.0, $this->fuzzy->trapmf(6.0, [5.0, 5.0, 6.8, 7.5]));
        $this->assertEqualsWithDelta(0.5, $this->fuzzy->trapmf(7.15, [5.0, 5.0, 6.8, 7.5]), 0.01);
        $this->assertSame(0.0, $this->fuzzy->trapmf(7.6, [5.0, 5.0, 6.8, 7.5]));

        // Trapesium tengah: Normal [7.2, 7.6, 8.4, 8.7]
        $this->assertSame(1.0, $this->fuzzy->trapmf(8.0, [7.2, 7.6, 8.4, 8.7]));
        $this->assertEqualsWithDelta(0.5, $this->fuzzy->trapmf(7.4, [7.2, 7.6, 8.4, 8.7]), 0.01);

        // Bahu kanan: Basa [8.4, 9.0, 11.0, 11.0]
        $this->assertSame(1.0, $this->fuzzy->trapmf(9.5, [8.4, 9.0, 11.0, 11.0]));
    }

    public function test_scenario_1_optimal_water_produces_sangat_baik_and_a1_idle(): void
    {
        $res = $this->fuzzy->evaluate([
            'ph' => 7.95,
            'salinitas' => 26.5,
            'do' => 6.50,
            'suhu' => 29.5,
            'kekeruhan' => 15.0,
            'level_air' => 80.0,
        ]);

        $this->assertGreaterThanOrEqual(82.0, $res['skor']);
        $this->assertSame('Sangat Baik', $res['status']);
        $this->assertSame('A1', $res['actuators']['aerator']['rule']);
        $this->assertFalse($res['actuators']['solenoid_valve']['aktif']);
        $this->assertFalse($res['actuators']['dosing_pump']['aktif']);
    }

    public function test_scenario_2_critical_water_triggers_buruk_a7_a14_and_salinity_lock_a10(): void
    {
        $res = $this->fuzzy->evaluate([
            'ph' => 6.10,
            'salinitas' => 11.0,
            'do' => 2.10,
            'suhu' => 35.2,
            'kekeruhan' => 230.0,
            'level_air' => 42.0,
        ], null, true);

        $this->assertLessThan(30.0, $res['skor']);
        $this->assertSame('Buruk', $res['status']);
        $this->assertTrue($res['interlocks']['A10'], 'Pengaman A10 harus mengunci air tawar saat salinitas rendah.');
        $this->assertFalse($res['actuators']['solenoid_valve']['aktif'], 'Solenoid valve wajib terkunci oleh A10.');
        $this->assertTrue($res['actuators']['aerator']['aktif']);
        $this->assertTrue($res['actuators']['pompa_sirkulasi']['aktif']);
        $this->assertTrue($res['actuators']['dosing_pump']['aktif'], 'Dosing pump aktif untuk pH asam (A5).');
    }

    public function test_a13_requires_full_membership_strictly_above_point_eight(): void
    {
        $inputs = [
            'ph' => 7.9,
            'salinitas' => 37.5,
            'do' => 6.2,
            'suhu' => 29.5,
            'kekeruhan' => 20.0,
            'level_air' => 94.0,
        ];

        $this->assertFalse($this->fuzzy->evaluate($inputs)['interlocks']['A13']);

        $inputs['level_air'] = 94.1;
        $result = $this->fuzzy->evaluate($inputs);
        $this->assertTrue($result['interlocks']['A13']);
        $this->assertFalse($result['actuators']['solenoid_valve']['aktif']);
    }

    public function test_safety_interlocks_a13_and_a4_override_freshwater_valve(): void
    {
        // Uji A13: Level penuh > 95% mengunci Solenoid Valve meskipun Salinitas tinggi (37 ppt)
        $resA13 = $this->fuzzy->evaluate([
            'ph' => 7.9,
            'salinitas' => 37.5,
            'do' => 6.2,
            'suhu' => 29.5,
            'kekeruhan' => 20.0,
            'level_air' => 97.0,
        ]);

        $this->assertTrue($resA13['interlocks']['A13']);
        $this->assertFalse($resA13['actuators']['solenoid_valve']['aktif']);
        $this->assertSame('A13', $resA13['actuators']['solenoid_valve']['rule']);

        // Uji A4: SKA Kurang Baik + pH Basa (>8.8) + Salinitas < 22 ppt mengunci Valve & mengaktifkan Dosing Pump
        $resA4 = $this->fuzzy->evaluate([
            'ph' => 9.2,
            'salinitas' => 14.0,
            'do' => 6.5,
            'suhu' => 29.5,
            'kekeruhan' => 20.0,
            'level_air' => 80.0,
        ]);

        $this->assertSame('Kurang Baik', $resA4['status']);
        $this->assertTrue($resA4['interlocks']['A4']);
        $this->assertFalse($resA4['actuators']['solenoid_valve']['aktif']);
        $this->assertTrue($resA4['actuators']['dosing_pump']['aktif']);
    }
}

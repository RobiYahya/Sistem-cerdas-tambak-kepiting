<?php

namespace Tests\Unit;

use App\Services\FuzzyMamdaniService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class FuzzyPblContractTest extends TestCase
{
    private const NOMINAL = [
        'ph' => 8.0, 'salinitas' => 26.0, 'do' => 6.0, 'suhu' => 30.0,
        'kekeruhan' => 20.0, 'level_air' => 80.0,
    ];

    public function test_all_membership_breakpoints_match_the_briefing(): void
    {
        $expected = [
            'ph' => [[5, 5, 6.8, 7.5], [7.2, 7.6, 8.4, 8.7], [8.4, 9, 11, 11]],
            'do' => [[0, 0, 3, 5], [4, 5, 8, 9], [8, 9, 12, 12]],
            'salinitas' => [[0, 0, 10, 20], [15, 22, 30, 33], [30, 35, 40, 40]],
            'suhu' => [[20, 20, 25, 28], [26, 28, 32, 33], [32, 34, 40, 40]],
            'kekeruhan' => [[0, 0, 30, 60], [40, 80, 150, 180], [150, 200, 300, 300]],
            'level_air' => [[0, 0, 40, 60], [50, 65, 90, 95], [90, 95, 100, 100]],
        ];
        $service = new FuzzyMamdaniService;
        $config = $service::defaultInputConfig();
        foreach ($expected as $sensor => $sets) {
            $this->assertEquals($sets, array_values($config[$sensor]['sets']), $sensor);
        }

        $this->assertEquals([[0, 0, 25, 45], [30, 48, 62, 80], [65, 80, 100, 100]], array_values($service::subFisOutputSets()));
        $this->assertEquals([[0, 0, 15, 30], [20, 35, 45, 55], [45, 58, 72, 82], [75, 88, 100, 100]], array_values($service::skaOutputSets()));

        foreach (array_merge(...array_values($expected)) as $set) {
            [$a, $b, $c, $d] = $set;
            $this->assertSame(1.0, $service->trapmf($b, $set));
            $this->assertSame(1.0, $service->trapmf($c, $set));
            if ($a < $b) {
                $this->assertEqualsWithDelta(0.5, $service->trapmf(($a + $b) / 2, $set), 1e-9);
            }
            if ($c < $d) {
                $this->assertEqualsWithDelta(0.5, $service->trapmf(($c + $d) / 2, $set), 1e-9);
            }
        }
    }

    public function test_all_fifty_four_consequents_and_fis4_weights_match_the_briefing(): void
    {
        $lookup = ['Buruk' => 'B', 'Sedang' => 'S', 'Baik' => 'G', 'Kurang Baik' => 'K', 'Sangat Baik' => 'V'];
        foreach ([
            ['BBS SGGBSS', FuzzyMamdaniService::rulesFis1()],
            ['BBB SG SBSB', FuzzyMamdaniService::rulesFis2()],
            ['SGGBSSBBB', FuzzyMamdaniService::rulesFis3()],
            ['BBBBBKKKKBBKKKKKGGKKKKGGGGV', FuzzyMamdaniService::rulesFis4()],
        ] as [$expected, $rules]) {
            $this->assertSame(str_replace(' ', '', $expected), implode('', array_map(fn (array $rule): string => $lookup[$rule['out']], $rules)));
        }
        $this->assertSame([0, 1, 2, 2, 3, 4, 4, 5, 6, 2, 3, 4, 4, 5, 6, 6, 7, 8, 4, 5, 6, 6, 7, 8, 8, 9, 10], array_column(FuzzyMamdaniService::rulesFis4(), 'bobot'));
    }

    public function test_min_max_centroid_and_empty_support(): void
    {
        $service = new FuzzyMamdaniService;
        $sets = ['a' => [20, 50, 50, 80], 'b' => [20, 50, 50, 80]];
        $result = $service->defuzzifyCentroid(['a' => 0.4, 'b' => 0.7], $sets);
        $peak = array_column($result['curve'], 'mu', 'z');
        $this->assertTrue($result['valid']);
        $this->assertSame(50.0, $result['centroid']);
        $this->assertSame(0.7, $peak[50]);
        $this->assertFalse($service->defuzzifyCentroid([], $sets)['valid']);
        $this->expectException(\InvalidArgumentException::class);
        $service->defuzzifyCentroid([], $sets, 0);
    }

    public function test_min_sets_the_rule_activation_and_poor_chemical_and_osmotic_indices_trigger_a14(): void
    {
        $service = new FuzzyMamdaniService;
        $overlap = $service->evaluate(array_replace(self::NOMINAL, ['ph' => 7.3, 'do' => 4.5]));
        $rules = array_column($overlap['active_rules'], 'alpha', 'id');
        $this->assertEqualsWithDelta(0.25, $rules['R4'], 1e-9);
        $poor = $service->evaluate(array_replace(self::NOMINAL, ['ph' => 5.0, 'do' => 1.0, 'salinitas' => 0.0, 'suhu' => 20.0]));
        $this->assertSame('Buruk', $poor['status']);
        $this->assertSame('A14', $poor['actuators']['aerator']['rule']);
        $this->assertFalse($poor['actuators']['solenoid_valve']['aktif']);
    }

    public function test_membership_gap_blocks_actuation_and_invalid_custom_shape_uses_default(): void
    {
        $service = new FuzzyMamdaniService;
        $gap = $service->evaluate(self::NOMINAL, ['ph' => [
            'Asam' => [5, 5, 6, 6.5], 'Normal' => [6, 6.5, 7, 7.5], 'Basa' => [9, 9.5, 11, 11],
        ]]);
        $this->assertFalse($gap['valid']);
        $this->assertSame('Tidak valid', $gap['status']);
        $this->assertNotContains(true, array_column($gap['actuators'], 'aktif'));
        $this->assertTrue($service->evaluate(self::NOMINAL, ['ph' => ['Normal' => 'invalid']])['valid']);
    }

    #[DataProvider('actuatorCases')]
    public function test_actuator_decision_table(string $rule, string $actuator, string $status, array $changes, bool $previousLow = false): void
    {
        $service = new FuzzyMamdaniService;
        $inputs = array_replace(self::NOMINAL, $changes);
        $memberships = $service->evaluate($inputs)['mu'];
        $result = $service->evaluateActuatorRules($inputs, $memberships, 50.0, $status, $previousLow);
        $this->assertContains($rule, array_column($result['rules'], 'id'));
        $this->assertSame($rule, $result['states'][$actuator]['rule']);
    }

    public static function actuatorCases(): iterable
    {
        yield 'A1 idle' => ['A1', 'aerator', 'Sangat Baik', []];
        yield 'A2 maintenance' => ['A2', 'aerator', 'Baik', []];
        yield 'A3 exactly 22 ppt' => ['A3', 'solenoid_valve', 'Kurang Baik', ['ph' => 9.2, 'salinitas' => 22.0]];
        yield 'A4 below 22 ppt' => ['A4', 'solenoid_valve', 'Kurang Baik', ['ph' => 9.2, 'salinitas' => 21.9]];
        yield 'A5 acidic' => ['A5', 'dosing_pump', 'Kurang Baik', ['ph' => 6.0]];
        yield 'A6 one low DO sample' => ['A6', 'aerator', 'Kurang Baik', ['do' => 2.0]];
        yield 'A7 second low DO and competing actions' => ['A7', 'pompa_sirkulasi', 'Kurang Baik', ['do' => 2.0, 'suhu' => 34.0, 'kekeruhan' => 100.0], true];
        yield 'A8 above threshold' => ['A8', 'aerator', 'Kurang Baik', ['suhu' => 33.1]];
        yield 'A9 dilution remains limited despite low water' => ['A9', 'solenoid_valve', 'Baik', ['salinitas' => 35.0, 'level_air' => 30.0]];
        yield 'A10 salinity lock' => ['A10', 'solenoid_valve', 'Kurang Baik', ['salinitas' => 10.0]];
        yield 'A11 turbidity' => ['A11', 'pompa_sirkulasi', 'Kurang Baik', ['kekeruhan' => 100.0]];
        yield 'A12 fill at safe salinity' => ['A12', 'solenoid_valve', 'Baik', ['level_air' => 30.0]];
        yield 'A13 overflow takes precedence over A10 and A4' => ['A13', 'solenoid_valve', 'Kurang Baik', ['level_air' => 96.0, 'salinitas' => 10.0, 'ph' => 9.1]];
        yield 'A14 critical' => ['A14', 'aerator', 'Buruk', []];
    }

    public function test_threshold_equality_and_very_cloudy_category_do_not_add_rules_outside_briefing(): void
    {
        $service = new FuzzyMamdaniService;
        $inputs = array_replace(self::NOMINAL, ['suhu' => 33.0, 'kekeruhan' => 210.0]);
        $result = $service->evaluateActuatorRules($inputs, $service->evaluate($inputs)['mu'], 50.0, 'Kurang Baik');
        $this->assertNotContains('A8', array_column($result['rules'], 'id'));
        $this->assertNotContains('A11', array_column($result['rules'], 'id'));
    }

    public function test_heat_and_overflow_hold_liquid_inputs_when_correction_is_requested(): void
    {
        $service = new FuzzyMamdaniService;
        $hot = array_replace(self::NOMINAL, ['ph' => 9.2, 'suhu' => 35.0]);
        $water = $service->evaluateActuatorRules($hot, $service->evaluate($hot)['mu'], 50.0, 'Kurang Baik');
        $this->assertFalse($water['states']['solenoid_valve']['aktif']);
        $this->assertSame('A8', $water['states']['solenoid_valve']['rule']);

        $overflow = array_replace(self::NOMINAL, ['ph' => 6.0, 'level_air' => 98.0]);
        $dose = $service->evaluateActuatorRules($overflow, $service->evaluate($overflow)['mu'], 50.0, 'Kurang Baik');
        $this->assertFalse($dose['states']['dosing_pump']['aktif']);
        $this->assertSame('A13', $dose['states']['dosing_pump']['rule']);
    }
}

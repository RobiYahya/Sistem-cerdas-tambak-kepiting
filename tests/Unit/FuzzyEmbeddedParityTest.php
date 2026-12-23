<?php

namespace Tests\Unit;

use App\Services\FuzzyMamdaniService;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Process\Process;

class FuzzyEmbeddedParityTest extends TestCase
{
    public function test_embedded_engine_matches_laravel_default_rules(): void
    {
        $binary = getenv('AQUACRAB_FUZZY_TEST_BINARY');
        if (! is_string($binary) || ! is_file($binary)) {
            self::markTestSkipped('Bangun dan sediakan executable fuzzy host melalui AQUACRAB_FUZZY_TEST_BINARY.');
        }

        $sensors = ['ph', 'do', 'salinitas', 'suhu', 'kekeruhan', 'level_air'];
        $samples = [[[]], [
            [7.35, 4.5, 18.3, 27, 44, 55],
            [8.55, 8.5, 31.5, 32.5, 170, 93],
        ]];
        foreach ([[6, 8, 10], [1, 6, 11], [7, 27, 38], [23, 30, 36], [20, 100, 250], [20, 80, 99]] as $values) {
            $expanded = [];
            foreach ($samples[0] as $prefix) {
                foreach ($values as $value) {
                    $expanded[] = [...$prefix, $value];
                }
            }
            $samples[0] = $expanded;
        }
        $vectors = array_merge(...$samples);
        $input = implode("\n", array_map(fn (array $vector): string => implode(' ', $vector), $vectors))."\n";
        $native = (new Process([$binary]))->setInput($input)->mustRun();
        $results = preg_split('/\R/', trim($native->getOutput()));
        self::assertCount(count($vectors), $results);
        $fuzzy = new FuzzyMamdaniService;
        $status = ['Tidak valid', 'Buruk', 'Kurang Baik', 'Baik', 'Sangat Baik'];

        foreach ($vectors as $row => $values) {
            $expected = $fuzzy->evaluate(array_combine($sensors, $values));
            $actual = array_map('floatval', explode(' ', $results[$row]));
            self::assertCount(59, $actual);
            self::assertSame($expected['status'], $status[(int) $actual[0]], "Status vektor {$row}");
            foreach (['skor', 'ik', 'io', 'if_fisik'] as $index => $key) {
                self::assertEqualsWithDelta($expected[$key], $actual[$index + 1], 0.00001, "{$key} vektor {$row}");
            }
            $expectedRules = array_column($expected['active_rules'], 'alpha', 'id');
            for ($rule = 1; $rule <= 54; $rule++) {
                self::assertEqualsWithDelta(
                    $expectedRules['R'.$rule] ?? 0, round($actual[$rule + 4], 3), 0.001,
                    "R{$rule} vektor {$row}",
                );
            }
        }
    }
}

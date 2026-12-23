<?php

namespace Tests\Feature;

use App\Models\Jerigen;
use App\Services\SixSensorTelemetry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SixSensorTelemetryTest extends TestCase
{
    use RefreshDatabase;

    private function payload(array $changes = []): string
    {
        return json_encode(array_replace([
            'schema_version' => 1,
            'id' => 'device-boot-0001',
            'sampled_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'),
            'status' => 'ok',
            'readings' => ['ph' => 8.1, 'salinitas' => 27, 'do' => 6.4, 'suhu' => 28.5, 'kekeruhan' => 21, 'level_air' => 81],
            'rssi' => -48,
        ], $changes), JSON_THROW_ON_ERROR);
    }

    public function test_simulation_is_deduplicated_and_isolated_from_both_physical_histories(): void
    {
        $service = app(SixSensorTelemetry::class);
        $topic = 'crab-sim/AQ-BOX-A1/telemetry';

        $this->assertTrue($service->ingest($topic, $this->payload(), false, true));
        $this->assertTrue($service->ingest($topic, $this->payload(['rssi' => -70]), false, true));
        $this->assertDatabaseCount('six_sensor_frames', 1);
        $this->assertDatabaseHas('six_sensor_frames', ['source' => 'simulation', 'unit_code' => 'AQ-BOX-A1', 'rssi' => -48]);
        $this->assertDatabaseCount('prototype_sensor_readings', 0);
        $this->assertDatabaseCount('sensor_log', 0);
        $this->assertDatabaseCount('kontrol_log', 0);
        $this->assertDatabaseCount('notifikasi', 0);
    }

    public function test_rejects_missing_non_numeric_future_retained_or_cross_namespace_frames(): void
    {
        $service = app(SixSensorTelemetry::class);
        $topic = 'crab-sim/AQ-BOX-A1/telemetry';
        $readings = json_decode($this->payload(), true)['readings'];

        $this->assertFalse($service->ingest($topic, $this->payload(), true, true));
        $this->assertFalse($service->ingest('crab/AQ-BOX-A1/telemetry', $this->payload(), false, true));
        foreach ([
            ['readings' => ['suhu' => 28.5]],
            ['readings' => array_replace($readings, ['do' => '6.4'])],
            ['readings' => array_replace($readings, ['suhu' => 85])],
            ['readings' => array_replace($readings, ['suhu' => null])],
            ['sampled_at' => now()->utc()->addMinutes(10)->format('Y-m-d\TH:i:s\Z')],
            ['sampled_at' => '2026-02-30T00:00:00Z'],
            ['schema_version' => 2],
        ] as $invalid) {
            $this->assertFalse($service->ingest($topic, $this->payload($invalid), false, true));
        }
        $this->assertDatabaseCount('six_sensor_frames', 0);
    }

    public function test_sensor_fault_requires_explicit_null_values_and_matching_faults(): void
    {
        $service = app(SixSensorTelemetry::class);
        $topic = 'crab-sim/AQ-BOX-A1/telemetry';
        $readings = json_decode($this->payload(), true)['readings'];
        $readings['do'] = null;
        $this->assertFalse($service->ingest($topic, $this->payload([
            'status' => 'sensor_fault', 'readings' => $readings, 'faults' => ['suhu'],
        ]), false, true));
        $this->assertTrue($service->ingest($topic, $this->payload([
            'status' => 'sensor_fault', 'readings' => $readings, 'faults' => ['do'],
        ]), false, true));
        $this->assertDatabaseHas('six_sensor_frames', ['source' => 'simulation', 'status' => 'sensor_fault']);
    }

    public function test_registered_unit_projects_complete_samples_once_and_reports_faults(): void
    {
        config(['services.aquacrab.six_sensor_enabled' => true]);
        $device = Jerigen::create(['kode_unit' => 'AQ-TEST-01', 'nama' => 'Unit uji', 'api_token' => str()->random(64), 'registered_at' => now()]);
        $service = app(SixSensorTelemetry::class);
        $topic = 'crab/AQ-TEST-01/telemetry';

        $this->assertTrue($service->ingest($topic, $this->payload(), false, false));
        $this->assertTrue($service->ingest($topic, $this->payload(), false, false));
        $this->assertDatabaseCount('sensor_log', 1);
        $this->assertDatabaseHas('sensor_log', ['jerigen_id' => $device->id, 'source' => 'physical', 'suhu_c' => 28.5]);
        $this->assertSame('online', $device->fresh()->status_koneksi);

        $this->travel(1)->seconds();
        $readings = json_decode($this->payload(), true)['readings'];
        $readings['do'] = null;
        $this->assertTrue($service->ingest($topic, $this->payload([
            'id' => 'device-boot-0002', 'status' => 'sensor_fault', 'faults' => ['do'], 'readings' => $readings,
        ]), false, false));
        $this->assertDatabaseCount('sensor_log', 1);
        $this->assertDatabaseCount('six_sensor_frames', 2);
        $this->assertSame('sensor_fault', $device->fresh()->status_koneksi);
    }

    public function test_operational_api_is_closed_in_prototype_even_if_flag_is_set(): void
    {
        config(['services.aquacrab.prototype_enabled' => true, 'services.aquacrab.six_sensor_enabled' => true]);
        $this->postJson('/api/iot/AQ-BOX-A1/telemetry')->assertServiceUnavailable();
    }

    public function test_production_receiver_requires_flag_mutual_tls_and_registered_unit(): void
    {
        $service = app(SixSensorTelemetry::class);
        $topic = 'crab/AQ-BOX-A1/telemetry';
        $this->assertFalse($service->ingest($topic, $this->payload(), false, false));
        config(['services.aquacrab.six_sensor_enabled' => true]);
        $this->assertFalse($service->ingest($topic, $this->payload(), false, false));
        $this->artisan('mqtt:subscribe', ['--six-sensor' => true])->assertFailed();
        $this->assertDatabaseCount('six_sensor_frames', 0);
    }
}

<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\AquaCrabMqtt;
use App\Services\MqttAlertService;
use App\Services\PrototypeTelemetry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PrototypeTelemetryTest extends TestCase
{
    use RefreshDatabase;

    public function test_dashboard_endpoint_reports_empty_fresh_and_stale_readings(): void
    {
        config(['services.aquacrab.prototype_enabled' => true]);

        $this->getJson('/mqtt-test')->assertUnauthorized();
        $technician = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$technician->email]]);
        $this->actingAs($technician)->get('/perangkat')
            ->assertOk()
            ->assertSee('Belum ada perangkat')
            ->assertDontSee('Prototipe suhu DS18B20')
            ->assertDontSee('Memuat telemetri')
            ->assertDontSee('Analisis Kualitas Air');
        $this->get('/dashboard/prototipe')->assertRedirect('/perangkat');
        $this->getJson('/mqtt-test')
            ->assertExactJson(['online' => false, 'status' => 'offline', 'data' => null]);

        $telemetry = app(PrototypeTelemetry::class);
        $this->assertTrue($telemetry->ingest(PrototypeTelemetry::TOPIC, '{"id":"boot-1","suhu":24.56,"rssi":-74}', false));
        $this->travel(5)->seconds();
        $this->assertTrue($telemetry->ingest(PrototypeTelemetry::TOPIC, '{"id":"boot-1","suhu":26.99}', false));
        $this->assertDatabaseCount('prototype_sensor_readings', 1);
        $this->getJson('/mqtt-test')->assertOk()
            ->assertJsonPath('status', 'online')
            ->assertJsonPath('data.suhu', 24.56);

        $this->travel(15)->seconds();
        $this->getJson('/mqtt-test')->assertOk()
            ->assertJsonPath('online', false)
            ->assertJsonPath('status', 'stale')
            ->assertJsonPath('data.suhu', 24.56);
    }

    public function test_retained_malformed_and_invalid_sensor_messages_do_not_update_status(): void
    {
        $telemetry = app(PrototypeTelemetry::class);
        foreach (['{', '{"suhu":85}', '{"suhu":-127}', '{"suhu":"24"}', '{"suhu":24,"rssi":4}', '{"status":"sensor_fault","suhu":24}'] as $payload) {
            $this->assertFalse($telemetry->ingest(PrototypeTelemetry::TOPIC, $payload, false));
        }

        $this->assertFalse($telemetry->ingest(PrototypeTelemetry::TOPIC, '{"suhu":24}', true));
        $this->assertDatabaseCount('prototype_sensor_readings', 0);
    }

    public function test_simulation_and_fault_cannot_become_physical_temperature_or_trigger_control(): void
    {
        $telemetry = app(PrototypeTelemetry::class);
        $this->assertTrue($telemetry->ingest(PrototypeTelemetry::SIMULATED_TOPIC, '{"suhu":24}', false));
        $this->assertNull($telemetry->snapshot()['data']);

        $this->assertTrue($telemetry->ingest(PrototypeTelemetry::TOPIC, '{"status":"sensor_fault","suhu":null}', false));
        $snapshot = $telemetry->snapshot();
        $this->assertTrue($snapshot['online']);
        $this->assertSame('sensor_fault', $snapshot['status']);
        $this->assertNull($snapshot['data']['suhu']);
        $this->assertDatabaseCount('mqtt_logs', 0);
        $this->assertDatabaseCount('kontrol_log', 0);
    }

    public function test_publisher_dispatches_only_outgoing_messages_and_gates_actuation(): void
    {
        config(['services.aquacrab.mqtt_publish_enabled' => true, 'services.aquacrab.mqtt_actuation_enabled' => false]);
        $this->mock(AquaCrabMqtt::class)->shouldReceive('publish')
            ->once()->with('crab/GLOBAL/alert', ['tipe' => 'test'], 2);

        $service = app(MqttAlertService::class);
        $this->assertSame('live', $service->publishMqtt(null, 'alert', ['tipe' => 'test'], 2)->mode);
        $this->assertSame('mock', $service->publishMqtt(null, 'config', ['interval' => 5], 2)->mode);
        $this->assertSame('mock', $service->publishMqtt(null, 'actuator/cmd', [])->mode);
        $this->assertSame('mock', $service->publishMqtt(null, 'telemetry', [], 1, 'subscribe')->mode);
    }
}

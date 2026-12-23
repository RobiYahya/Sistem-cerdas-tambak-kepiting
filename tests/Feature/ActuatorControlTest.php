<?php

namespace Tests\Feature;

use App\Models\Jerigen;
use App\Models\KontrolLog;
use App\Models\User;
use App\Services\AquaCrabMqtt;
use App\Services\DeviceMqttMessages;
use App\Services\FuzzyMamdaniService;
use App\Services\MqttAlertService;
use App\Services\SixSensorTelemetry;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Tests\TestCase;

class ActuatorControlTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_telemetry_manual_command_ack_and_failure_are_scoped_and_audited(): void
    {
        Http::fake();
        $this->seed(DatabaseSeeder::class);
        $device = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $device->update([
            'sensor_profile' => 'six_sensor',
            'installed_sensors' => array_keys(FuzzyMamdaniService::defaultInputConfig()),
            'mode_kontrol' => 'auto',
        ]);
        $operator = User::where('email', 'budi.santoso@aquacrab.io')->firstOrFail();
        config([
            'services.aquacrab.technician_emails' => [$operator->email],
            'services.aquacrab.six_sensor_enabled' => true,
            'services.aquacrab.prototype_enabled' => false,
            'services.aquacrab.mqtt_publish_enabled' => true,
            'services.aquacrab.mqtt_actuation_enabled' => true,
            'services.aquacrab.commissioned_units' => [$device->kode_unit],
        ]);
        $recordedTopic = "crab/{$device->kode_unit}";
        $this->mock(AquaCrabMqtt::class, function ($mock) use ($recordedTopic): void {
            $mock->shouldReceive('hasMutualTlsConfiguration')->andReturnTrue();
            $mock->shouldReceive('publish')->once()->withArgs(fn (string $topic, array $payload, int $qos): bool => $topic === "$recordedTopic/actuator/cmd" && $payload['aktuator'] === 'mode'
                && $payload['aksi'] === 'manual' && $qos === 2 && ! isset($payload['token_pengguna']));
            $mock->shouldReceive('publish')->once()->withArgs(fn (string $topic, array $payload, int $qos): bool => $topic === "$recordedTopic/actuator/cmd" && $payload['aktuator'] === 'aerator'
                && $payload['aksi'] === 'pulse' && $qos === 2);
        });
        $this->actingAs($operator)->postJson('/kontrol-aktuator/mode', [
            'kode_unit' => $device->kode_unit, 'action' => 'manual', 'confirmed' => true,
        ])->assertConflict();

        $payload = json_encode([
            'ph' => 8.0, 'do' => 6.5, 'sal' => 27.0, 'suhu' => 30.0, 'ntu' => 20, 'level' => 80,
            'rssi' => -63, 'ts' => now()->timestamp,
        ], JSON_THROW_ON_ERROR);
        $ingest = app(SixSensorTelemetry::class);
        $this->assertTrue($ingest->ingest("$recordedTopic/telemetry", $payload, false, false));
        $this->assertTrue($ingest->ingest("$recordedTopic/telemetry", $payload, false, false));
        $this->assertSame(1, KontrolLog::where('outcome', 'decision')->count());

        $commandId = $this->postJson('/kontrol-aktuator/mode', [
            'kode_unit' => $device->kode_unit, 'action' => 'manual', 'confirmed' => true,
        ])->assertStatus(202)->json('command_id');
        $this->assertSame('auto', $device->fresh()->mode_kontrol);

        $handler = app(DeviceMqttMessages::class);
        $ack = json_encode(['command_id' => $commandId, 'actuator' => 'mode', 'mode' => 'manual', 'result' => 'applied'], JSON_THROW_ON_ERROR);
        $this->assertFalse($handler->ingest("$recordedTopic/actuator/state", $ack, true));
        $this->assertTrue($handler->ingest("$recordedTopic/actuator/state", $ack, false));
        $this->assertSame('manual', $device->fresh()->mode_kontrol);
        $this->assertTrue($handler->ingest("$recordedTopic/fuzzy", json_encode([
            'ik' => 85, 'io' => 85, 'if' => 85, 'skor' => 90, 'status' => 'Sangat Baik', 'aturan_aktif' => ['R54', 'A1'],
        ], JSON_THROW_ON_ERROR), false));
        $this->assertTrue($handler->ingest("$recordedTopic/status", json_encode([
            'status' => 'online', 'uptime' => 31, 'versi_firmware' => 'test-build', 'battery_percent' => 76,
        ], JSON_THROW_ON_ERROR), false));
        $this->assertEquals(76, $device->fresh()->battery_percent);
        $this->assertTrue($handler->ingest("$recordedTopic/actuator/state", json_encode([
            'valve' => false, 'aerator' => true, 'sirkulasi' => false, 'dosing' => false, 'mode' => 'manual',
        ], JSON_THROW_ON_ERROR), false));
        $this->get('/riwayat-sensor?device='.$device->kode_unit.'&range=30d')->assertOk()->assertSee('kejadian aktuator terkonfirmasi');

        $pulse = $this->postJson('/kontrol-aktuator/toggle', [
            'kode_unit' => $device->kode_unit, 'actuator' => 'aerator', 'action' => 'pulse',
            'duration' => 10, 'confirmed' => true,
        ])->assertStatus(202)->json('command_id');
        $this->travel(31)->seconds();
        $this->artisan('actuators:expire-commands')->assertSuccessful();
        $this->assertDatabaseHas('kontrol_log', ['event_key' => $pulse, 'outcome' => 'timeout', 'operator' => $operator->name]);
        $this->assertDatabaseHas('notifikasi', ['jerigen_id' => $device->id, 'prioritas' => 'kritis', 'tipe' => 'actuator_failure']);
    }

    public function test_water_priority_uses_the_rendered_table(): void
    {
        $this->seed(DatabaseSeeder::class);
        config(['services.aquacrab.dispatch_enabled' => false, 'services.aquacrab.mqtt_publish_enabled' => false]);
        $device = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $alerts = app(MqttAlertService::class);
        $base = ['valid' => true, 'skor' => 60, 'status' => 'Baik', 'active_rules' => [], 'interlocks' => []];

        $this->assertSame('tinggi', $alerts->evaluateAndDispatchWaterAlert($device, ['skor' => 29.9] + $base)->prioritas);
        $this->assertSame('tinggi', $alerts->evaluateAndDispatchWaterAlert($device, ['active_rules' => [['id' => 'A7']]] + $base)->prioritas);
        $this->assertSame('tinggi', $alerts->evaluateAndDispatchWaterAlert($device, ['interlocks' => ['A4' => true]] + $base)->prioritas);
        $this->assertSame('sedang', $alerts->evaluateAndDispatchWaterAlert($device, ['skor' => 54.9] + $base)->prioritas);
        $this->assertSame('sedang', $alerts->evaluateAndDispatchWaterAlert($device, $base, false, ['kekeruhan' => 50])->prioritas);
        $this->assertNull($alerts->evaluateAndDispatchWaterAlert($device, ['interlocks' => ['A13' => true]] + $base));
        $this->assertSame('rendah', $alerts->evaluateAndDispatchWaterAlert($device, $base, false, ['do' => 5], 'Kurang Baik')->prioritas);
        $this->assertSame(['whatsapp', 'bot_call'], $alerts->channelsForPriority('kritis'));
    }

    public function test_two_point_calibration_saves_coefficients_and_publishes_only_to_the_selected_unit(): void
    {
        $this->seed(DatabaseSeeder::class);
        $device = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $device->update(['sensor_profile' => 'six_sensor', 'installed_sensors' => ['ph', 'salinitas']]);
        $operator = User::where('email', 'budi.santoso@aquacrab.io')->firstOrFail();
        config(['services.aquacrab.technician_emails' => [$operator->email], 'services.aquacrab.mqtt_publish_enabled' => false]);

        $input = [
            'kode_unit' => $device->kode_unit, 'sensor' => 'salinitas', 'raw_unit' => 'mV',
            'raw_1' => 100, 'raw_2' => 400, 'reference_1' => 500, 'reference_2' => 2000,
            'instrument' => 'Larutan standar EC', 'confirmed' => true,
        ];
        $uri = '/diagnostik-kalibrasi/dua-titik';
        $this->actingAs($operator)->postJson($uri, ['raw_2' => 100] + $input)->assertUnprocessable();
        $this->post($uri, $input)->assertRedirect();
        $calibration = $device->fresh()->kalibrasi_config['two_point']['ec'];
        $this->assertEquals(5, $calibration['slope']);
        $this->assertEquals(0, $calibration['offset']);
        $this->assertSame('uS/cm', $calibration['output_unit']);
        $this->assertDatabaseHas('mqtt_logs', ['topic' => "crab/{$device->kode_unit}/config", 'qos' => 2, 'mode' => 'mock']);

        $this->post($uri, ['sensor' => 'ph', 'reference_1' => 7, 'reference_2' => 4] + $input)->assertRedirect();
        $ph = $device->fresh()->kalibrasi_config['two_point']['ph'];
        $this->assertEquals(-0.01, $ph['slope']);
        $this->assertEquals(8, $ph['offset']);
        $this->assertSame('pH', $ph['output_unit']);
    }

    public function test_dashboard_compares_only_permitted_units_in_the_same_group(): void
    {
        $this->seed(DatabaseSeeder::class);
        $owner = User::where('email', 'robi.petambak@aquacrab.io')->firstOrFail();
        $owned = Jerigen::whereHas('nelayan', fn ($ownerQuery) => $ownerQuery->where('user_id', $owner->id))->firstOrFail();
        $second = $owned->replicate();
        $second->forceFill([
            'kode_unit' => 'AQ-PBL-TEST-OWNER',
            'api_token' => Str::random(64),
            'nama' => 'Wadah uji pemilik',
        ])->save();
        $hidden = Jerigen::where('nelayan_id', '!=', $owned->nelayan_id)->firstOrFail();
        $hidden->update(['lokasi' => $owned->lokasi, 'nama' => 'Wadah uji pemilik lain']);

        $this->actingAs($owner)->get(route('dashboard', ['device' => $owned->kode_unit]))->assertOk()
            ->assertSee('Bandingkan wadah')
            ->assertSee($second->nama)
            ->assertDontSee($hidden->nama);
    }
}

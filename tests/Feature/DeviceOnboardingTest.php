<?php

namespace Tests\Feature;

use App\Models\Jerigen;
use App\Models\Nelayan;
use App\Models\User;
use App\Services\PrototypeTelemetry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\TestCase;

class DeviceOnboardingTest extends TestCase
{
    use RefreshDatabase;

    public function test_device_dialog_keeps_input_on_validation_errors_and_restricts_owner_selection(): void
    {
        $owner = $this->cultivator();
        $this->actingAs($owner->user)->from('/perangkat?q=timur')->post('/perangkat/tambah', [
            '_device_form' => 'create',
            'nama' => 'Wadah baru',
            'lokasi' => 'Rak timur',
        ])->assertRedirect('/perangkat?q=timur')->assertSessionHasErrors('installed_sensors');
        $this->withCookie(config('session.cookie'), session()->getId())->get('/perangkat?q=timur')->assertOk()
            ->assertSee('aria-controls="add-device"', false)
            ->assertSee('<dialog id="add-device"', false)
            ->assertDontSee('name="owner_id"', false)
            ->assertSee('data-invalid', false)
            ->assertSee('value="Wadah baru"', false)
            ->assertSee('Pilih sensor yang sudah terpasang.');
        $this->assertDatabaseCount('jerigen', 0);

        $technician = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$technician->email]]);
        $this->actingAs($technician)->get('/perangkat')->assertOk()
            ->assertSee('name="owner_id"', false)->assertSee($owner->nama);
    }

    public function test_device_form_persists_selected_sensors_without_exposing_tokens_or_assigning_another_owner(): void
    {
        $this->get('/perangkat/tambah')->assertRedirect('/login');

        $owner = $this->cultivator();
        $unrelatedOwner = $this->cultivator();
        $this->actingAs($owner->user)->get('/perangkat/tambah')->assertOk()
            ->assertSee('Informasi perangkat')
            ->assertSee('Konfigurasi sensor')
            ->assertSee('Level air')
            ->assertDontSee('Tipe ESP32');
        $this->post('/perangkat/tambah', [
            'nama' => 'Wadah uji',
            'lokasi' => 'Rak timur',
            'installed_sensors' => ['suhu', 'sensor_lain'],
        ])->assertSessionHasErrors('installed_sensors.1');
        $this->assertDatabaseCount('jerigen', 0);

        $device = $this->registerTestDevice($owner, ['owner_id' => $unrelatedOwner->id]);
        $this->assertSame($owner->id, $device->nelayan_id);
        $this->assertSame(['suhu'], $device->installed_sensors);
        $this->assertDatabaseCount('sensor_log', 0);
        $this->assertDatabaseCount('device_temperature_readings', 0);
        $this->get('/perangkat?q='.$device->kode_unit)->assertOk()->assertDontSee('Wadah uji');
        $this->get('/?device='.$device->kode_unit)->assertNotFound();
        $this->post('/perangkat/'.$device->kode_unit.'/selesaikan')->assertSessionHasErrors('connection');
        $this->assertNull($device->fresh()->registered_at);
        $this->get('/perangkat?q=other-unit')->assertOk()->assertDontSee('Wadah uji');
        $this->get('/perangkat/'.$device->kode_unit)->assertOk()->assertSee('Belum dikonfigurasi')
            ->assertDontSee($device->api_token);

        $allSensors = ['suhu', 'ph', 'salinitas', 'do', 'kekeruhan', 'level_air'];
        $this->post('/perangkat/tambah', [
            'nama' => 'Wadah enam sensor',
            'lokasi' => 'Rak barat',
            'installed_sensors' => $allSensors,
        ])->assertRedirect();
        $multiSensor = Jerigen::where('nama', 'Wadah enam sensor')->firstOrFail();
        $this->assertSame('six_sensor', $multiSensor->sensor_profile);
        $this->assertSame($allSensors, $multiSensor->installed_sensors);
        $this->get('/perangkat')->assertOk()->assertDontSee('Wadah enam sensor');
    }

    public function test_electro_bridge_registers_only_after_both_selected_channels_arrive(): void
    {
        config(['devices.broker_host' => 'broker.aquacrab.test', 'devices.broker_tls' => true,
            'services.aquacrab.six_sensor_enabled' => true]);
        $device = $this->registerTestDevice($this->cultivator(), ['installed_sensors' => ['ph', 'kekeruhan']]);
        $path = '/perangkat/'.$device->kode_unit;
        $this->get($path)->assertOk()->assertSee('esp32-stm32')->assertSee('crab/'.$device->kode_unit.'/telemetry')
            ->assertSee('data-registration', false)->assertSee('data-start="2"', false)
            ->assertSee('data-test-actions', false)->assertDontSee('data-complete', false);
        $this->get('/perangkat')->assertSee('Lanjutkan pendaftaran')->assertSee($device->kode_unit);
        $this->get($path.'/firmware')->assertOk()->assertSee('esp32-stm32')->assertDontSee($device->api_token);

        $device->forceFill(['configuration_issued_at' => now()->subSeconds(2),
            'device_certificate_fingerprint' => str_repeat('1', 64)])->save();
        $send = function (?float $ntu) use ($device) {
            $frame = [
                'schema_version' => 1, 'id' => 'bridge-'.now()->timestamp,
                'sampled_at' => now()->utc()->format('Y-m-d\TH:i:s\Z'), 'status' => 'sensor_fault',
                'readings' => ['ph' => 7.85, 'kekeruhan' => $ntu, 'suhu' => null, 'do' => null, 'salinitas' => null, 'level_air' => null],
                'faults' => ['do', 'salinitas', 'level_air', 'suhu'],
            ];
            if ($ntu === null) {
                $frame['faults'][] = 'kekeruhan';
            }
            $this->assertTrue(app(\App\Services\SixSensorTelemetry::class)->ingest(
                'crab/'.$device->kode_unit.'/telemetry', json_encode($frame, JSON_THROW_ON_ERROR), false, false
            ));
        };
        $this->get($path)->assertOk()->assertSee('data-start="3"', false);
        $send(null);
        $this->getJson($path.'/status')->assertJsonPath('registration_ready', false)->assertJsonPath('active_sensors', 1);
        $this->travel(2)->seconds();
        $send(35.60);
        $this->getJson($path.'/status')->assertJsonPath('registration_ready', true)->assertJsonPath('active_sensors', 2);
        $this->post($path.'/selesaikan')->assertRedirect('/perangkat')->assertSessionHas('registered_device', $device->kode_unit);
        $this->get('/perangkat')->assertSee('Perangkat berhasil didaftarkan')->assertSee('Buka dashboard');
        $this->assertDatabaseCount('sensor_log', 0);
    }

    public function test_other_cultivators_cannot_find_read_or_mutate_registered_devices(): void
    {
        $path = '/perangkat/'.$this->registerTestDevice($this->cultivator())->kode_unit;
        $this->actingAs($this->cultivator()->user);
        $this->get('/perangkat')->assertOk()->assertDontSee('Wadah uji');
        $this->get($path)->assertNotFound();
        $this->getJson($path.'/status')->assertNotFound();
        $this->get($path.'/firmware')->assertNotFound();
        $this->post($path.'/konfigurasi')->assertNotFound();
        $this->patch($path)->assertNotFound();
        $this->patch($path.'/aktivasi', ['active' => 0])->assertNotFound();
        $this->post($path.'/selesaikan')->assertNotFound();
        $this->post($path.'/batalkan')->assertNotFound();
    }

    public function test_connections_are_device_specific_and_cancellation_removes_pending_unit(): void
    {
        $owner = $this->cultivator();
        $first = $this->registerTestDevice($owner);
        $second = $this->registerTestDevice($owner);
        $first->update(['registered_at' => now()]);
        $firstPath = '/perangkat/'.$first->kode_unit;
        $firstTopic = 'crab-proto/'.$first->kode_unit.'/telemetry';
        $telemetry = app(PrototypeTelemetry::class);

        $this->assertNotSame($first->kode_unit, $second->kode_unit);
        $this->getJson($firstPath.'/status')->assertJsonPath('data_valid', false);
        $this->assertFalse($telemetry->ingestManaged($firstTopic, '{"id":"invalid","suhu":85}', false));
        $this->assertTrue($telemetry->ingestManaged($firstTopic, '{"id":"first","suhu":25.45,"rssi":-72}', false));
        $this->assertTrue($telemetry->ingestManaged($firstTopic, '{"id":"first","suhu":27.45}', false));
        $this->assertDatabaseCount('device_temperature_readings', 1);
        $this->getJson($firstPath.'/status')->assertJsonPath('state', 'online')->assertJsonPath('rssi', -72);
        $this->getJson('/perangkat/'.$second->kode_unit.'/status')->assertJsonPath('state', 'unconfigured');
        $this->get('/riwayat-sensor?device='.$first->kode_unit)->assertOk()
            ->assertSee('25,5')->assertSee('Riwayat Suhu Air')
            ->assertDontSee('Salinitas (ppt)')->assertDontSee('Aksi Aktuator');
        $this->get('/riwayat-sensor?device='.$second->kode_unit)->assertNotFound();
        $csv = $this->get('/riwayat-sensor/export-csv?device='.$first->kode_unit)->assertOk()->streamedContent();
        $this->assertStringContainsString('25,5', $csv);
        $this->assertStringContainsString('Perangkat fisik', $csv);

        $this->assertTrue($telemetry->ingestManaged($firstTopic, '{"id":"fault","suhu":null,"status":"sensor_fault"}', false));
        $this->getJson($firstPath.'/status')->assertJsonPath('state', 'sensor_fault')->assertJsonPath('data_valid', false);
        $this->travel(40)->seconds();
        $this->getJson($firstPath.'/status')->assertJsonPath('state', 'stale');
        $this->travel(125)->seconds();
        $this->getJson($firstPath.'/status')->assertJsonPath('state', 'offline');

        $this->patch($firstPath, [
            'nama' => 'Nama diperbarui',
            'lokasi' => 'Rak barat',
            'installed_sensors' => ['suhu'],
        ])->assertRedirect($firstPath.'#pengaturan');
        $this->assertSame('Nama diperbarui', $first->fresh()->nama);
        $this->patch($firstPath.'/aktivasi', ['active' => 0])->assertRedirect($firstPath);
        $this->getJson($firstPath.'/status')->assertJsonPath('state', 'disabled');
        $this->assertFalse($telemetry->ingestManaged($firstTopic, '{"id":"inactive","suhu":24.5}', false));
        $this->patch($firstPath.'/aktivasi', ['active' => 1])->assertRedirect($firstPath);
        $this->post($firstPath.'/batalkan')->assertConflict();
        $secondPath = '/perangkat/'.$second->kode_unit;
        $this->post($secondPath.'/batalkan')->assertRedirect('/perangkat');
        $this->getJson($secondPath.'/status')->assertNotFound();
        $this->assertNull($second->fresh()->registered_at);
        $this->assertFalse($telemetry->ingestManaged('crab-proto/'.$second->kode_unit.'/telemetry', '{"id":"cancelled","suhu":24.5}', false));
        $this->assertDatabaseCount('device_temperature_readings', 2);
    }

    public function test_provisioning_exports_compatible_firmware_and_only_technicians_can_register_and_rotate_trusted_certificates(): void
    {
        $owner = $this->cultivator();
        $device = $this->registerTestDevice($owner);
        $path = '/perangkat/'.$device->kode_unit;
        config(['devices.broker_tls' => true, 'devices.broker_host' => '127.0.0.1', 'devices.broker_port' => 8883]);
        $this->get($path.'/firmware')->assertConflict();
        config(['devices.broker_host' => 'broker.aquacrab.test']);
        $this->get($path.'/firmware')->assertOk()
            ->assertHeader('Content-Disposition', 'attachment; filename="aquacrab_local.h"')
            ->assertSee('#define AQUACRAB_MQTT_TLS 1', false)
            ->assertSee('DEVICE_CODE[] = "'.$device->kode_unit.'"', false)
            ->assertDontSee($device->api_token);
        $this->post($path.'/konfigurasi')->assertForbidden();

        $technician = User::factory()->create();
        config(['services.aquacrab.technician_emails' => [$technician->email]]);
        $this->actingAs($technician);
        $configPath = tempnam(sys_get_temp_dir(), 'aquacrab-pki-');
        $caPath = tempnam(sys_get_temp_dir(), 'aquacrab-ca-');
        try {
            [$certificate, $renewedCertificate, $wrongDeviceCertificate] = $this->makeTestCertificates($configPath, $caPath, $device->kode_unit);
            config(['devices.client_ca_file' => $caPath]);
            $this->post($path.'/konfigurasi', [
                'acl_ready' => 1,
                'certificate' => UploadedFile::fake()->createWithContent('invalid.pem', 'invalid'),
            ])->assertSessionHasErrors('certificate');
            $this->post($path.'/konfigurasi', [
                'acl_ready' => 1,
                'certificate' => UploadedFile::fake()->createWithContent('wrong-client.crt', $wrongDeviceCertificate),
            ])->assertSessionHasErrors('certificate');
            $this->post($path.'/konfigurasi', [
                'acl_ready' => 1,
                'certificate' => UploadedFile::fake()->createWithContent('client.crt', $certificate),
            ])->assertRedirect($path.'?langkah=4');

            $this->getJson($path.'/status')->assertJsonPath('state', 'waiting');
            $firstFingerprint = $device->fresh()->device_certificate_fingerprint;
            $this->assertNotNull($firstFingerprint);

            $this->travel(2)->seconds();
            $topic = 'crab-proto/'.$device->kode_unit.'/telemetry';
            $this->assertTrue(app(PrototypeTelemetry::class)->ingestManaged($topic, '{"id":"before-rotation","suhu":26.5}', false));
            $this->getJson($path.'/status')->assertJsonPath('state', 'online');
            $this->get('/perangkat')->assertOk()->assertDontSee('Wadah uji');
            $this->post($path.'/selesaikan')->assertRedirect('/perangkat');
            $this->assertNotNull($device->fresh()->registered_at);
            $this->get('/perangkat')->assertOk()->assertSee('Wadah uji')->assertDontSee('Arsip perangkat');
            $this->get('/?device='.$device->kode_unit)->assertOk()->assertSee('Kembali ke Perangkat')->assertSee('Suhu Air Wadah');
            $this->post($path.'/konfigurasi', [
                'acl_ready' => 1,
                'certificate' => UploadedFile::fake()->createWithContent('client.crt', $certificate),
            ])->assertSessionHasErrors('old_certificate_revoked');
            $this->post($path.'/konfigurasi', [
                'acl_ready' => 1,
                'old_certificate_revoked' => 1,
                'certificate' => UploadedFile::fake()->createWithContent('client.crt', $certificate),
            ])->assertSessionHasErrors('certificate');
            $this->assertSame($firstFingerprint, $device->fresh()->device_certificate_fingerprint);
            $this->travel(2)->seconds();
            $this->post($path.'/konfigurasi', [
                'acl_ready' => 1,
                'old_certificate_revoked' => 1,
                'certificate' => UploadedFile::fake()->createWithContent('renewed.crt', $renewedCertificate),
            ])->assertRedirect($path.'?langkah=4');
            $this->assertNotSame($firstFingerprint, $device->fresh()->device_certificate_fingerprint);
            $this->getJson($path.'/status')->assertJsonPath('state', 'waiting')->assertJsonPath('data_valid', false);
            $this->assertDatabaseCount('device_temperature_readings', 1);
        } finally {
            unlink($caPath);
            unlink($configPath);
        }
    }

    private function cultivator(): Nelayan
    {
        $user = User::factory()->create();

        return Nelayan::create(['user_id' => $user->id, 'nama' => $user->name]);
    }

    private function registerTestDevice(Nelayan $owner, array $attributes = []): Jerigen
    {
        $response = $this->actingAs($owner->user)->post('/perangkat/tambah', $attributes + [
            'nama' => 'Wadah uji',
            'lokasi' => 'Rak timur',
            'installed_sensors' => ['suhu'],
        ]);
        $response->assertRedirect();
        $device = Jerigen::query()->latest('id')->firstOrFail();
        $response->assertRedirect('/perangkat/'.$device->kode_unit.'?langkah=3');

        return $device;
    }

    /** @return array{string, string, string} */
    private function makeTestCertificates(string $configPath, string $caPath, string $deviceCode): array
    {
        file_put_contents($configPath, <<<'CONFIG'
            [req]
            distinguished_name = req_dn
            [req_dn]
            [test_ca]
            basicConstraints = critical, CA:TRUE
            keyUsage = critical, keyCertSign
            [test_client]
            basicConstraints = critical, CA:FALSE
            extendedKeyUsage = clientAuth
            keyUsage = critical, digitalSignature
            CONFIG);
        $openssl = ['config' => $configPath, 'private_key_type' => OPENSSL_KEYTYPE_RSA, 'private_key_bits' => 2048];
        $caKey = openssl_pkey_new($openssl);
        $caCsr = openssl_csr_new(['commonName' => 'AquaCrab test client CA'], $caKey, $openssl);
        $ca = openssl_csr_sign($caCsr, null, $caKey, 1, $openssl + ['x509_extensions' => 'test_ca']);
        openssl_x509_export($ca, $caPem);
        file_put_contents($caPath, $caPem);

        $certificates = [];
        foreach ([$deviceCode, $deviceCode, 'AQ-OTHER'] as $index => $code) {
            $clientKey = openssl_pkey_new($openssl);
            $clientCsr = openssl_csr_new(['commonName' => $code], $clientKey, $openssl);
            $client = openssl_csr_sign($clientCsr, $ca, $caKey, 1, $openssl + ['x509_extensions' => 'test_client'], $index + 2);
            openssl_x509_export($client, $clientPem);
            $certificates[] = $clientPem;
        }

        return $certificates;
    }
}

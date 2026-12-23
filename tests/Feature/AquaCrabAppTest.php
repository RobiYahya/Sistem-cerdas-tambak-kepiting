<?php

namespace Tests\Feature;

use App\Models\Jerigen;
use App\Models\MqttLog;
use App\Models\Notifikasi;
use App\Models\User;
use App\Services\MqttAlertService;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AquaCrabAppTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Http::fake([
            'api.telegram.org/*' => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
            'api.callmebot.com/*' => Http::response('Call queued', 200),
            'api.fonnte.com/*' => Http::response(['status' => true], 200),
        ]);
        $this->seed(DatabaseSeeder::class);
    }

    private function teknisiSession(): array
    {
        $user = User::where('email', 'budi.santoso@aquacrab.io')->firstOrFail();
        config(['services.aquacrab.technician_emails' => [$user->email]]);
        $this->actingAs($user);

        return [];
    }

    private function nelayanSession(): array
    {
        $this->actingAs(User::where('email', 'robi.petambak@aquacrab.io')->firstOrFail());

        return [];
    }

    public function test_temperature_device_has_a_static_header_and_only_relevant_sensor_tools(): void
    {
        $this->teknisiSession();
        $device = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $device->update([
            'nama' => 'Kolam Utara', 'sensor_profile' => 'ds18b20',
            'installed_sensors' => ['suhu'], 'interval_akuisisi' => 5, 'kalibrasi_config' => [],
        ]);

        $this->get('/diagnostik-kalibrasi?device=AQ-BOX-A1')->assertOk()
            ->assertSee('<span class="current-device-name">Kolam Utara</span>', false)
            ->assertDontSee('hdsp-select', false)->assertSee('Suhu DS18B20')
            ->assertDontSee('data-sensor-type="ph"', false)
            ->assertSee('Simpan catatan pemeriksaan')->assertDontSee('Kalibrasi dua titik');
        $this->get('/pengaturan?device=AQ-BOX-A1')->assertOk()
            ->assertSee('5 detik')->assertDontSee('name="interval_akuisisi"', false)
            ->assertSee('Broker MQTT')->assertSee('Kanal notifikasi');
        $this->get('/perangkat/AQ-BOX-A1')->assertOk()
            ->assertSee('Identitas perangkat')->assertSee('Pengaturan perangkat')
            ->assertSee('Koneksi MQTT')->assertDontSee('Pilih wadah budidaya');

        $this->nelayanSession();
        $this->get('/diagnostik-kalibrasi?device=AQ-BOX-A1')->assertOk()
            ->assertDontSee('Simpan catatan pemeriksaan');
        $this->get('/pengaturan?device=AQ-BOX-A1')->assertForbidden();
    }

    public function test_release_pages_render_and_legacy_routes_redirect(): void
    {
        $this->get('/login')->assertOk()->assertSee('AquaCrab');

        $session = $this->teknisiSession();

        // 1. Manajemen Perangkat Wadah (Figma 1:804)
        $this->withSession($session)->get('/')->assertRedirect('/perangkat');
        $this->get('/perangkat')->assertOk()
            ->assertSeeInOrder(['Manajemen Perangkat Wadah', 'Tambah Perangkat Baru', 'Total Wadah Budidaya', 'Rata-Rata Kualitas Klaster'])
            ->assertSee(route('dashboard', ['device' => 'AQ-BOX-A1']))
            ->assertDontSee('Memuat telemetri')
            ->assertDontSee('Kontrol Aktuator')
            ->assertSessionMissing('selected_device_id');

        foreach (['/analisis-kualitas-air', '/riwayat-sensor', '/notifikasi-wadah', '/kontrol-aktuator', '/pengaturan', '/diagnostik-kalibrasi'] as $page) {
            $this->get($page)->assertRedirect('/perangkat');
        }

        // 2. Dashboard Unit Wadah (Figma 1:456)
        $this->withSession($session)->get('/?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('AQ-BOX-A1')
            ->assertSee('Memuat telemetri')
            ->assertSeeInOrder(['Informasi Perangkat', 'Status Kualitas Air', 'Enam Parameter Kualitas Air Wadah', 'Telusuri Fuzzifikasi'])
            ->assertSee(route('perangkat.show', 'AQ-BOX-A1'))
            ->assertSee('Analisis Kualitas Air')
            ->assertSee('Kontrol Aktuator')
            ->assertSessionHas('selected_device_id', 'AQ-BOX-A1');
        $this->get('/perangkat')->assertOk()->assertSessionMissing('selected_device_id');
        $this->get('/riwayat-sensor')->assertRedirect('/perangkat');

        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $unit->update(['status_koneksi' => 'online', 'last_seen_at' => now()]);
        $unit->latestSensorLog()->firstOrFail()->update(['recorded_at' => now()]);

        $this->withSession($session)->get('/analisis-kualitas-air?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Detail perhitungan fuzzy')
            ->assertSee('Skor Centroid z*');

        // 4. Kontrol Aktuator & 4 Relay 12V (Figma 1:17)
        $this->withSession($session)->get('/kontrol-aktuator?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Katup solenoid')
            ->assertSee('Kontrol fisik terkunci');

        // 5. Riwayat Sensor & Ekspor CSV/PDF (Figma 1:254)
        $this->withSession($session)->get('/riwayat-sensor?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Riwayat dan Laporan Kualitas Air');
        $this->withSession($session)->get('/riwayat-sensor/export-csv?device=AQ-BOX-A1')
            ->assertOk();
        $this->withSession($session)->get('/riwayat-sensor/export-pdf?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Scylla serrata');

        // 6. Pusat Notifikasi 4 Prioritas (Figma 1:1327)
        $this->withSession($session)->get('/notifikasi-wadah?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Pusat Notifikasi');

        // 7. Kalibrasi Sensor 2-Titik & Inventaris Hardware (Figma 1:1593)
        $this->withSession($session)->get('/diagnostik-kalibrasi?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Pembacaan dan pemeriksaan sensor');
        $this->get('/kalibrasi-sensor?device=AQ-BOX-A1')->assertRedirect('/diagnostik-kalibrasi?device=AQ-BOX-A1');
        $this->get('/inferensi-fuzzy?device=AQ-BOX-A1')->assertRedirect('/analisis-kualitas-air?device=AQ-BOX-A1');

        // 8. Pengaturan Fuzzy [a,b,c,d], MQTT LWT & Alert (Figma 1:1884)
        $this->withSession($session)->get('/pengaturan?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Parameter Waktu Telemetri');

        // 9. Panduan instalasi aplikasi
        $this->withSession($session)->get('/mobile-app?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Instal AquaCrab');
    }

    public function test_rbac_blocks_nelayan_from_teknisi_only_pages_and_mutations(): void
    {
        $nelayan = $this->nelayanSession();

        $this->withSession($nelayan)->post('/diagnostik-kalibrasi/catatan')->assertForbidden();
        $this->withSession($nelayan)->get('/pengaturan')->assertForbidden();
        $this->withSession($nelayan)->post('/pengaturan/fuzzy', [
            'nama' => 'Unit Baru Ilegal',
            'lokasi' => 'Blok Uji',
        ])->assertForbidden();

        $this->assertDatabaseMissing('jerigen', ['nama' => 'Unit Baru Ilegal']);
    }

    public function test_empty_report_period_does_not_fall_back_to_other_dates_or_sample_values(): void
    {
        $this->withSession($this->teknisiSession())->get('/riwayat-sensor/export-pdf?device=AQ-BOX-A1&start_date=2000-01-01&end_date=2000-01-02')
            ->assertOk()
            ->assertSee('Tidak ada pembacaan pada periode laporan')
            ->assertViewHas('stats', fn (array $stats): bool => $stats['avg_suhu'] === '—' && $stats['status'] === 'BELUM ADA DATA');
        $this->getJson('/riwayat-sensor/export-csv?device=AQ-BOX-A1&start_date=2000-01-02&end_date=2000-01-01')
            ->assertUnprocessable()
            ->assertJsonValidationErrors('end_date');
    }

    public function test_fuzzy_trapezoid_abcd_validation_and_server_config_save(): void
    {
        $session = $this->teknisiSession();

        // Urutan tidak valid (b > c: 8.5 > 7.5) harus ditolak
        $invalidSets = [
            'ph' => [
                'Asam' => [5.0, 5.0, 6.8, 7.5],
                'Normal' => [7.2, 8.5, 7.5, 8.7],
                'Basa' => [8.4, 9.0, 11.0, 11.0],
            ],
        ];

        $this->withSession($session)->post('/pengaturan/fuzzy', [
            'kode_unit' => 'AQ-BOX-A1',
            'interval_akuisisi' => 300,
            'interval_heartbeat' => 60,
            'sets' => $invalidSets,
        ])->assertSessionHas('pesan_warning');

        // Urutan valid (a <= b <= c <= d) disimpan & dikirim ke MQTT crab/AQ-BOX-A1/config (QoS 2)
        $validSets = [
            'ph' => [
                'Asam' => [5.0, 5.0, 6.9, 7.5],
                'Normal' => [7.2, 7.6, 8.4, 8.7],
                'Basa' => [8.4, 9.0, 11.0, 11.0],
            ],
        ];

        $this->withSession($session)->post('/pengaturan/fuzzy', [
            'kode_unit' => 'AQ-BOX-A1',
            'interval_akuisisi' => 300,
            'interval_heartbeat' => 60,
            'sets' => $validSets,
        ])->assertSessionHas('pesan_sukses');

        $device = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $this->assertEquals($validSets['ph'], $device->fuzzy_config['ph']);
        $this->assertDatabaseHas('mqtt_logs', ['topic' => 'crab/AQ-BOX-A1/config', 'qos' => 2, 'mode' => 'mock']);
    }

    public function test_actuator_commands_and_web_simulation_are_unavailable(): void
    {
        $this->teknisiSession();

        foreach (['mode', 'toggle', 'dosing-instan'] as $command) {
            $this->post('/kontrol-aktuator/'.$command, ['kode_unit' => 'AQ-BOX-A1'])->assertConflict();
        }
        $this->post('/iot/simulasi/AQ-BOX-A1')->assertNotFound();
        $this->assertFalse(MqttLog::where('topic', 'crab/AQ-BOX-A1/actuator/cmd')->exists());
    }

    public function test_lwt_offline_command_triggers_kritis_alert_when_node_exceeds_15_minutes(): void
    {
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $unit->update([
            'status_koneksi' => 'online',
            'last_seen_at' => now()->subMinutes(22),
        ]);

        $this->artisan('devices:check-offline')->assertSuccessful();

        $unit->refresh();
        $this->assertSame('offline', $unit->status_koneksi);
        $this->assertTrue(
            Notifikasi::where('jerigen_id', $unit->id)
                ->where('prioritas', 'kritis')
                ->exists(),
            'Perangkat offline > 15 menit wajib membangkitkan notifikasi prioritas kritis (LWT).'
        );
    }

    public function test_telegram_and_whatsapp_4_tier_alert_dispatch_and_10_minute_repeat(): void
    {
        config([
            'services.aquacrab.dispatch_enabled' => true,
            'services.aquacrab.telegram_bot_token' => '123456:ABC-TEST-BOT-TOKEN',
            'services.aquacrab.telegram_default_chat_id' => '99887766',
            'services.aquacrab.callmebot_user' => '@petambak_kepiting',
            'services.aquacrab.fonnte_token' => 'FONNTE-TEST-TOKEN',
            'services.aquacrab.fonnte_default_target' => '6281122334455',
        ]);

        $device = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        app(MqttAlertService::class)->dispatchAlert($device, 'kritis', 'Uji', 'Uji', 'Uji', 'test_dispatcher');

        Http::assertNotSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.callmebot.com/start.php'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.fonnte.com/send'));

        app(MqttAlertService::class)->dispatchAlert($device, 'tinggi', 'Uji Tinggi', 'Uji', 'Uji', 'test_dispatcher');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/bot123456:ABC-TEST-BOT-TOKEN/sendMessage')
            && $req['chat_id'] === '99887766');

        // Uji pengulangan otomatis 10 menit untuk alert Tinggi/Kritis yang belum dikonfirmasi
        Notifikasi::where('status_konfirmasi', 'pending')->update([
            'triggered_at' => now()->subMinutes(12),
        ]);

        $this->artisan('alerts:repeat-unconfirmed')->assertSuccessful();
    }

    public function test_esp32_iot_api_authenticates_token_guards_sensor_faults_and_syncs(): void
    {
        config(['services.aquacrab.six_sensor_enabled' => true]);
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();

        // 1. Token salah wajib ditolak 401
        $this->postJson('/api/iot/AQ-BOX-A1/telemetry', [
            'ph' => 7.9, 'salinitas' => 26.5, 'do' => 6.2,
            'suhu' => 29.5, 'kekeruhan' => 18, 'level_air' => 80,
        ], ['X-API-Token' => 'WRONG-TOKEN'])->assertStatus(401);

        // 2. Deteksi sensor fault (mis. DS18B20 lepas = -127.0 C) wajib ditolak 422 + tahan aktuator
        $this->postJson('/api/iot/AQ-BOX-A1/telemetry', [
            'ph' => 7.9, 'salinitas' => 26.5, 'do' => 6.2,
            'suhu' => -127.0, 'kekeruhan' => 18, 'level_air' => 80,
        ], ['X-API-Token' => $unit->api_token])
            ->assertStatus(422)
            ->assertJsonPath('sensor_fault', true)
            ->assertJsonPath('safe_mode', 'ACTUATOR_HOLD');

        // 3. Telemetri valid diterima 200 OK & mengembalikan hasil SKA + aktuator
        $this->postJson('/api/iot/AQ-BOX-A1/telemetry', [
            'ph' => 7.95, 'salinitas' => 26.8, 'do' => 6.4,
            'suhu' => 29.4, 'kekeruhan' => 16, 'level_air' => 82, 'rssi' => -64,
        ], ['X-API-Token' => $unit->api_token])
            ->assertOk()
            ->assertJsonPath('ok', true)
            ->assertJsonPath('ska.status', 'Sangat Baik');

        // 4. Heartbeat, ACK relay fisik, & Sync konfigurasi
        $this->postJson('/api/iot/AQ-BOX-A1/heartbeat', ['rssi' => -65, 'uptime_detik' => 7200], [
            'X-API-Token' => $unit->api_token,
        ])->assertOk()->assertJsonPath('status_koneksi', 'online');

        $this->postJson('/api/iot/AQ-BOX-A1/actuator/ack', [
            'aktuator' => 'aerator', 'aktif' => true, 'durasi' => 900, 'aturan' => 'A2',
        ], ['X-API-Token' => $unit->api_token])->assertOk();

        $this->getJson('/api/iot/AQ-BOX-A1/sync', ['X-API-Token' => $unit->api_token])
            ->assertOk()
            ->assertJsonPath('kode_unit', 'AQ-BOX-A1');
    }

    public function test_pwa_assets_exist_for_installation(): void
    {
        $session = $this->teknisiSession();

        // Instalasi lama membuka dashboard yang sama dengan PWA baru.
        $this->withSession($session)->get('/mobile-app?standalone=1&device=AQ-BOX-A1')
            ->assertRedirect(route('dashboard', ['device' => 'AQ-BOX-A1', 'source' => 'pwa']));

        $this->assertFileExists(public_path('manifest.json'));
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
        $this->assertFileExists(public_path('icons/icon-maskable-512.png'));
        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));
    }

    public function test_a7_uses_only_recent_physical_telemetry_as_the_previous_cycle(): void
    {
        config(['services.aquacrab.six_sensor_enabled' => true]);
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $unit->latestSensorLog()->firstOrFail()
            ->update(['source' => 'simulation', 'recorded_at' => now(), 'do_mgl' => 2.0]);
        $payload = ['ph' => 8, 'salinitas' => 26, 'do' => 2, 'suhu' => 30, 'kekeruhan' => 18, 'level_air' => 80];
        $headers = ['X-API-Token' => $unit->api_token];
        $url = '/api/iot/AQ-BOX-A1/telemetry';

        $this->travel(1)->seconds();
        $this->postJson($url, $payload, $headers)->assertOk();
        $this->assertNotContains('A7', $unit->latestSensorLog()->firstOrFail()->aturan_aktif);

        $this->travel(1)->seconds();
        $this->postJson($url, $payload, $headers)->assertOk();
        $this->assertContains('A7', $unit->latestSensorLog()->firstOrFail()->aturan_aktif);

        $this->travel(1)->hour();
        $this->postJson($url, $payload, $headers)->assertOk();
        $this->assertNotContains('A7', $unit->latestSensorLog()->firstOrFail()->aturan_aktif);
    }
}

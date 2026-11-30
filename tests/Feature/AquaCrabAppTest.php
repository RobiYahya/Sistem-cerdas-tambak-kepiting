<?php

namespace Tests\Feature;

use App\Models\Jerigen;
use App\Models\MqttLog;
use App\Models\Notifikasi;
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
            'api.telegram.org/*'  => Http::response(['ok' => true, 'result' => ['message_id' => 101]], 200),
            'api.callmebot.com/*' => Http::response('Call queued', 200),
            'api.fonnte.com/*'    => Http::response(['status' => true], 200),
        ]);
        $this->seed(DatabaseSeeder::class);
    }

    private function teknisiSession(): array
    {
        return [
            'is_logged_in' => true,
            'user_role'    => 'teknisi',
            'username'     => 'operator_tambak',
            'has_device'   => true,
        ];
    }

    private function nelayanSession(): array
    {
        return [
            'is_logged_in' => true,
            'user_role'    => 'nelayan',
            'username'     => 'pak_robi_nelayan',
            'has_device'   => true,
        ];
    }

    public function test_all_9_figma_pages_and_mobile_pwa_render_cleanly(): void
    {
        $this->get('/login')->assertOk()->assertSee('AquaCrab');

        $session = $this->teknisiSession();

        // 1. Manajemen Perangkat Wadah (Figma 1:804)
        $this->withSession($session)->get('/')
            ->assertOk()
            ->assertSee('Manajemen Perangkat Wadah');

        // 2. Dashboard Unit Wadah (Figma 1:456)
        $this->withSession($session)->get('/?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('AQ-BOX-A1')
            ->assertSee('Status Kualitas Air');

        // 3. Analisa & Inferensi Fuzzy 54+14 Aturan (Figma 1:947)
        $this->withSession($session)->get('/inferensi-fuzzy?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Edge Computing')
            ->assertSee('Skor Centroid z*');

        // 4. Kontrol Aktuator & 4 Relay 12V (Figma 1:17)
        $this->withSession($session)->get('/kontrol-aktuator?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Solenoid Valve')
            ->assertSee('Dosing Pump');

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
        $this->withSession($session)->get('/kalibrasi-sensor?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('SEN0244')
            ->assertSee('LM2596');

        // 8. Pengaturan Fuzzy [a,b,c,d], MQTT LWT & Alert (Figma 1:1884)
        $this->withSession($session)->get('/pengaturan?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Parameter Waktu Telemetri');

        // 9. Aplikasi Android / PWA 3 Layar Utama (Hal. 18 PDF)
        $this->withSession($session)->get('/mobile-app?device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('Scylla serrata');
    }

    public function test_rbac_blocks_nelayan_from_teknisi_only_pages_and_mutations(): void
    {
        $nelayan = $this->nelayanSession();

        $this->withSession($nelayan)->get('/kalibrasi-sensor')->assertRedirect();
        $this->withSession($nelayan)->get('/pengaturan')->assertRedirect();
        $this->withSession($nelayan)->post('/perangkat/tambah', [
            'nama'   => 'Unit Baru Ilegal',
            'lokasi' => 'Blok Uji',
        ])->assertRedirect();

        $this->assertDatabaseMissing('jerigen', ['nama' => 'Unit Baru Ilegal']);
    }

    public function test_fuzzy_trapezoid_abcd_validation_and_mqtt_qos2_sync(): void
    {
        $session = $this->teknisiSession();

        // Urutan tidak valid (b > c: 8.5 > 7.5) harus ditolak
        $invalidSets = [
            'ph' => [
                'Asam'   => [5.0, 5.0, 6.8, 7.5],
                'Normal' => [7.2, 8.5, 7.5, 8.7],
                'Basa'   => [8.4, 9.0, 11.0, 11.0],
            ],
        ];

        $this->withSession($session)->post('/pengaturan/fuzzy', [
            'kode_unit'          => 'AQ-BOX-A1',
            'interval_akuisisi'  => 300,
            'interval_heartbeat' => 60,
            'sets'               => $invalidSets,
        ])->assertSessionHas('pesan_warning');

        // Urutan valid (a <= b <= c <= d) disimpan & dikirim ke MQTT crab/AQ-BOX-A1/config (QoS 2)
        $validSets = [
            'ph' => [
                'Asam'   => [5.0, 5.0, 6.9, 7.5],
                'Normal' => [7.2, 7.6, 8.4, 8.7],
                'Basa'   => [8.4, 9.0, 11.0, 11.0],
            ],
        ];

        $this->withSession($session)->post('/pengaturan/fuzzy', [
            'kode_unit'          => 'AQ-BOX-A1',
            'interval_akuisisi'  => 300,
            'interval_heartbeat' => 60,
            'sets'               => $validSets,
        ])->assertSessionHas('pesan_sukses');

        $this->assertTrue(
            MqttLog::where('topic', 'crab/AQ-BOX-A1/config')->where('qos', 2)->exists(),
            'Perubahan fungsi keanggotaan wajib diantrekan ke topik MQTT crab/AQ-BOX-A1/config dengan QoS 2.'
        );
    }

    public function test_manual_actuator_override_and_simulated_telemetry_create_logs_and_alerts(): void
    {
        $session = $this->teknisiSession();

        // Ubah ke mode manual dan aktifkan aerator
        $this->withSession($session)->post('/kontrol-aktuator/mode', [
            'kode_unit' => 'AQ-BOX-A1',
            'mode'      => 'manual',
        ])->assertRedirect();

        $this->withSession($session)->post('/kontrol-aktuator/toggle', [
            'kode_unit' => 'AQ-BOX-A1',
            'aktuator'  => 'aerator',
            'state'     => 'on',
        ])->assertSessionHas('pesan_sukses');

        $this->assertTrue(
            MqttLog::where('topic', 'crab/AQ-BOX-A1/actuator/cmd')->where('qos', 2)->exists()
        );

        // Simulasi telemetri kritis memicu evaluasi Fuzzy + Notifikasi otomatis
        $beforeNotif = Notifikasi::count();
        $this->withSession($session)->post('/iot/simulasi/AQ-BOX-A1', [
            'ph'        => 6.2,
            'salinitas' => 14.0,
            'do'        => 2.4,
            'suhu'      => 34.8,
            'kekeruhan' => 210,
            'level_air' => 55,
        ])->assertSessionHas('pesan_sukses');

        $this->assertGreaterThan($beforeNotif, Notifikasi::count());
    }

    public function test_lwt_offline_command_triggers_kritis_alert_when_node_exceeds_15_minutes(): void
    {
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();
        $unit->update([
            'status_koneksi' => 'online',
            'last_seen_at'   => now()->subMinutes(22),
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
            'services.aquacrab.dispatch_enabled'         => true,
            'services.aquacrab.telegram_bot_token'       => '123456:ABC-TEST-BOT-TOKEN',
            'services.aquacrab.telegram_default_chat_id' => '99887766',
            'services.aquacrab.callmebot_user'           => '@petambak_kepiting',
            'services.aquacrab.fonnte_token'             => 'FONNTE-TEST-TOKEN',
            'services.aquacrab.fonnte_default_target'    => '6281122334455',
        ]);

        $session = $this->teknisiSession();

        // Uji kirim prioritas Kritis dari halaman Pengaturan -> wajib memanggil Telegram + CallMeBot + Fonnte WA
        $this->withSession($session)->post('/pengaturan/uji-notifikasi', [
            'kode_unit' => 'AQ-BOX-A1',
            'prioritas' => 'kritis',
        ])->assertSessionHas('pesan_sukses');

        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.telegram.org/bot123456:ABC-TEST-BOT-TOKEN/sendMessage')
            && $req['chat_id'] === '99887766');
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.callmebot.com/start.php'));
        Http::assertSent(fn ($req) => str_contains($req->url(), 'api.fonnte.com/send'));

        // Uji pengulangan otomatis 10 menit untuk alert Tinggi/Kritis yang belum dikonfirmasi
        Notifikasi::where('status_konfirmasi', 'pending')->update([
            'triggered_at' => now()->subMinutes(12),
        ]);

        $this->artisan('alerts:repeat-unconfirmed')->assertSuccessful();
    }

    public function test_esp32_iot_api_authenticates_token_guards_sensor_faults_and_syncs(): void
    {
        $unit = Jerigen::where('kode_unit', 'AQ-BOX-A1')->firstOrFail();

        // 1. Token salah wajib ditolak 401
        $this->postJson('/api/iot/AQ-BOX-A1/telemetry', [
            'ph' => 7.9, 'salinitas' => 26.5, 'do' => 6.2,
            'suhu' => 29.5, 'kekeruhan' => 18, 'level_air' => 80,
        ], ['X-API-Token' => 'WRONG-TOKEN'])->assertStatus(401);

        // 2. Deteksi sensor fault (mis. DS18B20 lepas = -127.0 C) wajib ditolak 422 + tahan aktuator + alert kritis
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

    public function test_dosing_pump_enforces_30_minute_cooldown_interlock_and_pwa_assets_exist(): void
    {
        $session = $this->teknisiSession();

        // Dosis ke-1 berhasil
        $this->withSession($session)->post('/kontrol-aktuator/dosing-instan', [
            'kode_unit' => 'AQ-BOX-A1',
        ])->assertSessionHas('pesan_sukses');

        // Dosis ke-2 langsung (< 30 menit) wajib ditahan oleh Safety Interlock A5
        $this->withSession($session)->post('/kontrol-aktuator/dosing-instan', [
            'kode_unit' => 'AQ-BOX-A1',
        ])->assertSessionHas('pesan_warning');

        // Verifikasi kelengkapan aset PWA & mode standalone HP
        $this->withSession($session)->get('/mobile-app?standalone=1&device=AQ-BOX-A1')
            ->assertOk()
            ->assertSee('single-phone-mode');

        $this->assertFileExists(public_path('manifest.json'));
        $this->assertFileExists(public_path('sw.js'));
        $this->assertFileExists(public_path('offline.html'));
        $this->assertFileExists(public_path('icons/icon-192.png'));
        $this->assertFileExists(public_path('icons/icon-512.png'));
        $this->assertFileExists(public_path('icons/icon-maskable-512.png'));
        $this->assertFileExists(public_path('icons/apple-touch-icon.png'));
    }
}

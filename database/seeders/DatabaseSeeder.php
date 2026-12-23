<?php

namespace Database\Seeders;

use App\Models\Jerigen;
use App\Models\Kepiting;
use App\Models\KontrolLog;
use App\Models\Nelayan;
use App\Models\Notifikasi;
use App\Models\SensorLog;
use App\Models\User;
use App\Services\FuzzyMamdaniService;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (app()->isLocal()) {
            $this->seedLocalAccounts();

            return;
        }

        if (! app()->environment('testing') || config('database.default') !== 'mysql'
            || config('database.connections.mysql.database') !== 'aquacrab_testing') {
            return;
        }

        $fuzzy = new FuzzyMamdaniService;

        $teknisiUser = User::updateOrCreate(
            ['email' => 'budi.santoso@aquacrab.io'],
            [
                'name' => 'operator_tambak',
                'password' => Hash::make('password123'),
            ]
        );

        $nelayanUser = User::updateOrCreate(
            ['email' => 'robi.petambak@aquacrab.io'],
            [
                'name' => 'pak_robi_nelayan',
                'password' => Hash::make('password123'),
            ]
        );

        $pakRobi = Nelayan::updateOrCreate(
            ['nama' => 'Pak Robi (Petambak Binaan)'],
            [
                'user_id' => $nelayanUser->id,
                'no_hp' => '6281277001122',
                'telegram_chat_id' => '100992831',
                'lokasi' => 'Kel. Tanjung Riau, Batam',
            ]
        );

        $pakBudi = Nelayan::updateOrCreate(
            ['nama' => 'Pak Budi Hartono (Petambak Binaan)'],
            [
                'no_hp' => '6281364009988',
                'telegram_chat_id' => '100992832',
                'lokasi' => 'Pulau Setokok, Batam',
            ]
        );

        $defaultCalibration = [
            'ph' => [
                'badge' => 'PH',
                'nama' => 'Probe pH Analog pH-4502C',
                'metode' => 'Kalibrasi 2 Titik Buffer (pH 4,01 & pH 6,86 / 7,00)',
                'referensi' => 'Hanna Instruments HI98107 pHep',
                'offset' => 0.04,
                'offset_fmt' => '+0,04 pH',
                'last_cal' => '10 Nov 2026, 09:15 WIB',
                'point1_lbl' => 'Titik Buffer 1 (pH 4,01)',
                'point1' => '4.01',
                'point2_lbl' => 'Titik Buffer 2 (pH 6,86 / 7,00)',
                'point2' => '6.86',
            ],
            'salinitas' => [
                'badge' => 'SALINITAS',
                'nama' => 'Probe EC / Salinitas SEN0244',
                'metode' => 'Kalibrasi 2 Titik Konduktivitas (1.413 μS/cm & 12.88 mS/cm)',
                'referensi' => 'Refraktometer Salinitas Terkalibrasi (ppt)',
                'offset' => 0.00,
                'offset_fmt' => 'K = 1,002',
                'last_cal' => '10 Nov 2026, 09:30 WIB',
                'point1_lbl' => 'Larutan Standar 1 (1413 μS/cm)',
                'point1' => '1413',
                'point2_lbl' => 'Larutan Standar 2 (12880 μS/cm)',
                'point2' => '12880',
            ],
            'do' => [
                'badge' => 'DO',
                'nama' => 'Gravity Analog Dissolved Oxygen',
                'metode' => 'Verifikasi Saturasi Oksigen Udara 100% & Zero DO Na₂SO₃',
                'referensi' => 'DO Meter Standar Laboratorium (mg/L)',
                'offset' => 0.00,
                'offset_fmt' => '0,00 mg/L',
                'last_cal' => '09 Nov 2026, 14:10 WIB',
                'point1_lbl' => 'Zero DO Na₂SO₃ (mg/L)',
                'point1' => '0',
                'point2_lbl' => 'Saturasi Udara 100% (%)',
                'point2' => '100',
            ],
            'suhu' => [
                'badge' => 'SUHU',
                'nama' => 'DS18B20 Waterproof Digital',
                'metode' => 'Verifikasi Titik Komparasi Termometer Presisi',
                'referensi' => 'Termometer Digital Terkalibrasi (°C)',
                'offset' => 0.10,
                'offset_fmt' => '+0,1 °C',
                'last_cal' => '09 Nov 2026, 14:20 WIB',
                'point1_lbl' => 'Suhu Rendah Komparasi (°C)',
                'point1' => '25',
                'point2_lbl' => 'Suhu Tinggi Komparasi (°C)',
                'point2' => '35',
            ],
            'kekeruhan' => [
                'badge' => 'KEKERUHAN',
                'nama' => 'Sensor Kekeruhan SEN0189 Turbidity',
                'metode' => 'Verifikasi Akuades Jernih (0–5 NTU) & Tegangan Referensi',
                'referensi' => 'Larutan Standar Formazin NTU',
                'offset' => 1.20,
                'offset_fmt' => '+1,2 NTU',
                'last_cal' => '09 Nov 2026, 14:35 WIB',
                'point1_lbl' => 'Akuades Jernih (0 NTU)',
                'point1' => '0',
                'point2_lbl' => 'Standar Formazin (NTU)',
                'point2' => '50',
            ],
            'level_air' => [
                'badge' => 'LEVEL_AIR',
                'nama' => 'Ultrasonik JSN-SR04T Level Air 20L',
                'metode' => 'Kalibrasi Jarak Permukaan Min/Maks Jerigen Bioreaktor 20L',
                'referensi' => 'Mistar Kalibrasi Ketinggian Air (cm → %)',
                'offset' => 0.50,
                'offset_fmt' => '±0,5 cm',
                'last_cal' => '09 Nov 2026, 14:45 WIB',
                'point1_lbl' => 'Level Minimum (cm)',
                'point1' => '0',
                'point2_lbl' => 'Kapasitas Penuh 20L (cm)',
                'point2' => '20',
            ],
        ];

        $defaultFuzzySets = [];
        foreach (FuzzyMamdaniService::defaultInputConfig() as $paramKey => $meta) {
            $defaultFuzzySets[$paramKey] = $meta['sets'];
        }

        $unitsSpec = [
            [
                'kode_unit' => 'AQ-BOX-A1',
                'nomor_unit' => 1,
                'nama' => 'Unit 01 — Jerigen Bioreaktor 20L A1',
                'tipe' => 'Bioreaktor Mini 20L',
                'lokasi' => 'Sektor Utara — Rak Bioreaktor A1',
                'status_koneksi' => 'online',
                'api_token' => 'CRAB-TOKEN-8F2A',
                'rssi' => -68,
                'uptime_detik' => 270000, // 3h 3j
                'nelayan_id' => $pakRobi->id,
                'berat_kepiting' => 185.5,
                'latest' => ['ph' => 7.80, 'salinitas' => 26.4, 'do' => 6.10, 'suhu' => 32.4, 'kekeruhan' => 18.0, 'level_air' => 82.0],
                'actuators' => [
                    'aerator' => ['mode' => 'auto', 'aktif' => true,  'daya' => 350, 'siklus' => 'Aktif (dikonfirmasi perangkat)', 'aturan' => 'Otomatis (Aturan A8): DO < 5.8 mg/L atau Suhu > 30,5 °C', 'konfirmasi' => 'Dikonfirmasi ESP32: AKTIF (5 menit lalu)'],
                    'pompa_sirkulasi' => ['mode' => 'auto', 'aktif' => true,  'daya' => 250, 'siklus' => '100% (Aktif)',                   'aturan' => 'Otomatis (Aturan A8): Resirkulasi biofilter rutin & kompensasi termal', 'konfirmasi' => 'Aktif sejak 07:00 WIB (Siklus biofilter berjalan)'],
                    'dosing_pump' => ['mode' => 'auto', 'aktif' => false, 'daya' => 60,  'siklus' => '0% (Standby)',                   'aturan' => 'Otomatis (Aturan A5): pH < 6,8 atau pH > 8,5 dengan jeda ≥ 30 menit', 'konfirmasi' => 'Standby · Aturan A5 aktif (maks 2 ml/siklus, jeda min 30 menit)'],
                    'solenoid_valve' => ['mode' => 'auto', 'aktif' => false, 'daya' => 40,  'siklus' => 'Tertutup (0%)',                  'aturan' => 'Otomatis (Aturan A3/A9): Salinitas < 22 ppt terkunci aman (Terdeteksi 26,4 ppt)', 'konfirmasi' => 'Standby · Katup terkunci tertutup aman'],
                ],
            ],
            [
                'kode_unit' => 'AQ-BOX-B2',
                'nomor_unit' => 2,
                'nama' => 'Unit 02 — Jerigen Bioreaktor 20L B2',
                'tipe' => 'Bioreaktor Mini 20L',
                'lokasi' => 'Sektor Utara — Rak Bioreaktor B2',
                'status_koneksi' => 'online',
                'api_token' => 'CRAB-TOKEN-3C9D',
                'rssi' => -71,
                'uptime_detik' => 252000,
                'nelayan_id' => $pakRobi->id,
                'berat_kepiting' => 210.0,
                'latest' => ['ph' => 8.00, 'salinitas' => 27.5, 'do' => 6.80, 'suhu' => 29.5, 'kekeruhan' => 14.0, 'level_air' => 80.0],
                'actuators' => null,
            ],
            [
                'kode_unit' => 'AQ-BOX-C3',
                'nomor_unit' => 3,
                'nama' => 'Unit 03 — Jerigen Bioreaktor 20L C3',
                'tipe' => 'Bioreaktor Mini 20L',
                'lokasi' => 'Sektor Selatan — Rak Bioreaktor C3',
                'status_koneksi' => 'online',
                'api_token' => 'CRAB-TOKEN-7E1B',
                'rssi' => -77,
                'uptime_detik' => 194400,
                'nelayan_id' => $pakBudi->id,
                'berat_kepiting' => 172.0,
                'latest' => ['ph' => 8.75, 'salinitas' => 21.2, 'do' => 4.80, 'suhu' => 32.8, 'kekeruhan' => 92.0, 'level_air' => 68.0],
                'actuators' => null,
            ],
            [
                'kode_unit' => 'AQ-BOX-D4',
                'nomor_unit' => 4,
                'nama' => 'Unit 04 — Jerigen Bioreaktor 20L D4',
                'tipe' => 'Bioreaktor Mini 20L',
                'lokasi' => 'Sektor Selatan — Rak Bioreaktor D4',
                'status_koneksi' => 'offline',
                'api_token' => 'CRAB-TOKEN-5A8F',
                'rssi' => -85,
                'uptime_detik' => 86400,
                'nelayan_id' => $pakBudi->id,
                'berat_kepiting' => 164.5,
                'latest' => ['ph' => 6.70, 'salinitas' => 16.5, 'do' => 3.40, 'suhu' => 34.2, 'kekeruhan' => 165.0, 'level_air' => 48.0],
                'actuators' => null,
            ],
        ];

        $baseDate = Carbon::parse('2026-11-30 12:00:00');

        foreach ($unitsSpec as $spec) {
            $evalLatest = $fuzzy->evaluate($spec['latest']);

            $actStates = $spec['actuators'] ?? [
                'aerator' => ['mode' => 'auto', 'aktif' => $evalLatest['actuators']['aerator']['aktif'],         'daya' => 350, 'siklus' => $evalLatest['actuators']['aerator']['siklus'],         'aturan' => 'Otomatis: '.$evalLatest['actuators']['aerator']['catatan'],         'konfirmasi' => $evalLatest['actuators']['aerator']['catatan']],
                'pompa_sirkulasi' => ['mode' => 'auto', 'aktif' => $evalLatest['actuators']['pompa_sirkulasi']['aktif'], 'daya' => 250, 'siklus' => $evalLatest['actuators']['pompa_sirkulasi']['siklus'], 'aturan' => 'Otomatis: '.$evalLatest['actuators']['pompa_sirkulasi']['catatan'], 'konfirmasi' => $evalLatest['actuators']['pompa_sirkulasi']['catatan']],
                'dosing_pump' => ['mode' => 'auto', 'aktif' => $evalLatest['actuators']['dosing_pump']['aktif'],     'daya' => 60,  'siklus' => $evalLatest['actuators']['dosing_pump']['siklus'],     'aturan' => 'Otomatis: '.$evalLatest['actuators']['dosing_pump']['catatan'],     'konfirmasi' => $evalLatest['actuators']['dosing_pump']['catatan']],
                'solenoid_valve' => ['mode' => 'auto', 'aktif' => $evalLatest['actuators']['solenoid_valve']['aktif'],  'daya' => 40,  'siklus' => $evalLatest['actuators']['solenoid_valve']['siklus'],  'aturan' => 'Otomatis: '.$evalLatest['actuators']['solenoid_valve']['catatan'],  'konfirmasi' => $evalLatest['actuators']['solenoid_valve']['catatan']],
            ];

            $jerigen = Jerigen::updateOrCreate(
                ['kode_unit' => $spec['kode_unit']],
                [
                    'nomor_unit' => $spec['nomor_unit'],
                    'nama' => $spec['nama'],
                    'tipe' => $spec['tipe'],
                    'lokasi' => $spec['lokasi'],
                    'kapasitas' => 20,
                    'status_aktif' => true,
                    'registered_at' => now(),
                    'status_koneksi' => $spec['status_koneksi'],
                    'api_token' => $spec['api_token'],
                    'rssi' => $spec['rssi'],
                    'uptime_detik' => $spec['uptime_detik'],
                    'firmware_version' => 'v2.4.1-esp32',
                    'mode_kontrol' => 'auto',
                    'interval_akuisisi' => 300,
                    'interval_heartbeat' => 60,
                    'fuzzy_config' => $defaultFuzzySets,
                    'kalibrasi_config' => $defaultCalibration,
                    'actuator_states' => $actStates,
                    'last_seen_at' => $spec['status_koneksi'] === 'online' ? now()->subSeconds(25 * $spec['nomor_unit']) : now()->subMinutes(22),
                    'nelayan_id' => $spec['nelayan_id'],
                ]
            );

            Kepiting::updateOrCreate(
                ['jerigen_id' => $jerigen->id],
                [
                    'spesies' => 'Scylla serrata',
                    'tanggal_masuk' => '2026-10-15',
                    'berat_awal' => $spec['berat_kepiting'],
                    'berat_akhir' => null,
                    'status' => 'aktif',
                ]
            );

            // Seed 24 entri historis per unit (tiap 1 jam dalam 24 jam terakhir + titik terbaru)
            if ($jerigen->sensorLogs()->count() === 0) {
                for ($i = 23; $i >= 0; $i--) {
                    $ts = $baseDate->copy()->subHours($i);
                    $wave = sin($i * 0.45);
                    $sample = [
                        'ph' => round($spec['latest']['ph'] + ($i === 0 ? 0 : $wave * 0.22), 2),
                        'salinitas' => round($spec['latest']['salinitas'] + ($i === 0 ? 0 : cos($i * 0.3) * 0.9), 1),
                        'do' => round($spec['latest']['do'] + ($i === 0 ? 0 : -$wave * 0.35), 2),
                        'suhu' => round($spec['latest']['suhu'] + ($i === 0 ? 0 : -$wave * 1.1), 1),
                        'kekeruhan' => max(5, round($spec['latest']['kekeruhan'] + ($i === 0 ? 0 : sin($i * 0.6) * 8), 0)),
                        'level_air' => min(96, max(42, round($spec['latest']['level_air'] + ($i === 0 ? 0 : cos($i * 0.5) * 3), 0))),
                    ];
                    $res = $fuzzy->evaluate($sample);
                    $ruleCodes = array_values(array_map(fn ($r) => $r['id'], $res['active_rules']));

                    SensorLog::create([
                        'source' => 'physical',
                        'jerigen_id' => $jerigen->id,
                        'recorded_at' => $ts,
                        'nilai_ph' => $sample['ph'],
                        'salinitas_ppt' => $sample['salinitas'],
                        'suhu_c' => $sample['suhu'],
                        'do_mgl' => $sample['do'],
                        'turbiditas_ntu' => $sample['kekeruhan'],
                        'level_air' => $sample['level_air'],
                        'rssi' => $spec['rssi'],
                        'ik' => $res['ik'],
                        'io' => $res['io'],
                        'if_fisik' => $res['if_fisik'],
                        'skor_fuzzy' => $res['skor'],
                        'status_fuzzy' => $res['status'],
                        'aturan_aktif' => $ruleCodes,
                        'aksi_ringkas' => $res['aksi_ringkas'],
                    ]);
                }

                // Seed KontrolLog awal
                KontrolLog::create([
                    'jerigen_id' => $jerigen->id,
                    'executed_at' => $baseDate->copy()->subMinutes(15),
                    'skor_fuzzy' => $evalLatest['skor'],
                    'status_fuzzy' => $evalLatest['status'],
                    'aturan_aktif' => implode(', ', array_map(fn ($r) => $r['id'], $evalLatest['active_rules'])),
                    'aktuator' => 'Aerator + Pompa Sirkulasi',
                    'aksi' => $evalLatest['aksi_ringkas'],
                    'durasi' => 900,
                    'trigger_sumber' => 'fuzzy',
                    'operator' => 'ESP32 Fuzzy Engine',
                    'mqtt_topic' => "crab/{$jerigen->kode_unit}/actuator/state",
                    'qos' => 1,
                    'catatan' => 'Keputusan otonom siklus akuisisi 5 menit',
                ]);
            }

            // Seed 4 Notifikasi sesuai 4 tingkat prioritas di Figma & Hal. 20 PDF
            if ($jerigen->notifikasis()->count() === 0) {
                Notifikasi::create([
                    'jerigen_id' => $jerigen->id,
                    'tipe' => 'ph_ekstrem',
                    'prioritas' => 'kritis',
                    'judul' => 'Derajat Keasaman (pH) Melebihi Batas Aman',
                    'nilai_pemicu' => 'pH: 8,92 > 8,50 (Aturan A5 / Alert QoS 2)',
                    'pesan' => 'Nilai pH air terdeteksi basa ekstrem 8,92. Sistem menandai perlunya injeksi buffer pH terkendali via Dosing Pump sesuai batas Aturan A5 (maks 2 ml/siklus, maks 3 siklus/hari).',
                    'kanal' => ['push', 'telegram', 'whatsapp', 'bot_call'],
                    'info_pengiriman' => 'Terkirim ke WA & Telegram • Diulang tiap 10m sampai dikonfirmasi (2x)',
                    'status_konfirmasi' => 'pending',
                    'triggered_at' => now()->subHours(2),
                ]);

                Notifikasi::create([
                    'jerigen_id' => $jerigen->id,
                    'tipe' => 'suhu_tinggi',
                    'prioritas' => 'tinggi',
                    'judul' => 'Suhu Air Bioreaktor 20L Melewati Batas Optimal',
                    'nilai_pemicu' => 'Suhu: 32,4 °C > 31,0 °C (Aturan A8)',
                    'pesan' => 'Suhu air mencapai 32,4 °C. Aerator dan Pompa Sirkulasi 12V dipicu otomatis oleh sistem inferensi fuzzy ESP32 (Aturan A8) untuk mengimbangi penurunan kelarutan oksigen.',
                    'kanal' => ['push', 'telegram', 'whatsapp'],
                    'info_pengiriman' => 'Terkirim ke WA & Telegram • Diulang tiap 10m sampai dikonfirmasi (1x)',
                    'status_konfirmasi' => 'pending',
                    'triggered_at' => now()->subMinutes(10),
                ]);

                Notifikasi::create([
                    'jerigen_id' => $jerigen->id,
                    'tipe' => 'do_waspada',
                    'prioritas' => 'sedang',
                    'judul' => 'Oksigen Terlarut Menurun — Perlu Pemantauan',
                    'nilai_pemicu' => 'DO: 5,40 mg/L (Kategori Kurang Baik)',
                    'pesan' => 'Kadar DO berada pada 5,40 mg/L. Relay Aerator 12V dipertahankan aktif pada siklus otomatis sistem fuzzy untuk menjaga aerasi bioreaktor 20L.',
                    'kanal' => ['push', 'telegram'],
                    'info_pengiriman' => 'Terkirim 1x ke Telegram & Push In-App',
                    'status_konfirmasi' => 'confirmed',
                    'dikonfirmasi_oleh' => 'Pak Robi (Petambak Binaan) (45 menit lalu)',
                    'dikonfirmasi_pada' => now()->subMinutes(45),
                    'triggered_at' => now()->subHour(),
                ]);

                Notifikasi::create([
                    'jerigen_id' => $jerigen->id,
                    'tipe' => 'heartbeat_lwt',
                    'prioritas' => 'rendah',
                    'judul' => 'Kondisi Pulih — Heartbeat Node & Deteksi Offline Aktif',
                    'nilai_pemicu' => 'Topic status QoS 1 • Ambang offline > 15 menit',
                    'pesan' => 'Node ESP32 terhubung stabil via Adaptor 12V 5A + Step-down LM2596 5V. Pengawasan heartbeat dan Last Will Testament (LWT) berjalan normal.',
                    'kanal' => ['push'],
                    'info_pengiriman' => 'Hanya Push In-App (tanpa WA/Telegram)',
                    'status_konfirmasi' => 'confirmed',
                    'dikonfirmasi_oleh' => 'Telah dicatat otomatis oleh sistem monitoring (3 jam lalu)',
                    'dikonfirmasi_pada' => now()->subHours(3),
                    'triggered_at' => now()->subHours(3),
                ]);
            }
        }
    }

    private function seedLocalAccounts(): void
    {
        $password = config('services.aquacrab.local_seed_password');
        if (blank($password)) {
            return;
        }

        $technicians = config('services.aquacrab.technician_emails');
        if (! in_array('teknisi@gmail.com', $technicians, true) || in_array('penambak@gmail.com', $technicians, true)) {
            throw new \RuntimeException('Periksa AQUACRAB_TECHNICIAN_EMAILS. Hanya akun teknisi yang boleh memiliki akses teknis.');
        }

        DB::transaction(function () use ($password): void {
            User::firstOrCreate(['email' => 'teknisi@gmail.com'], [
                'name' => 'Teknisi', 'password' => $password,
            ]);
            $owner = User::firstOrCreate(['email' => 'penambak@gmail.com'], [
                'name' => 'Penambak', 'password' => $password,
            ]);
            Nelayan::firstOrCreate(['user_id' => $owner->id], ['nama' => $owner->name]);
        });
    }
}

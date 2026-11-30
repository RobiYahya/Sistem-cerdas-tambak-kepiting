<?php

use App\Models\Jerigen;
use App\Models\Notifikasi;
use App\Services\MqttAlertService;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('devices:check-offline', function (MqttAlertService $mqttService) {
    $threshold = now()->subMinutes(15);
    $staleUnits = Jerigen::where('status_koneksi', 'online')
        ->whereNotNull('last_seen_at')
        ->where('last_seen_at', '<', $threshold)
        ->get();

    foreach ($staleUnits as $unit) {
        $unit->update(['status_koneksi' => 'offline']);
        $mqttService->dispatchAlert(
            $unit,
            'kritis',
            'Perangkat Node Offline > 15 Menit (LWT Triggered)',
            'Topic status QoS 1 • Tidak ada heartbeat > 15 menit',
            "Perangkat {$unit->nama} ({$unit->kode_unit}) kehilangan komunikasi lebih dari 15 menit. Lakukan pemeriksaan catu daya 12V/LM2596 dan sinyal Wi-Fi di lokasi wadah.",
            'device_offline'
        );
        $this->warn("Marked {$unit->kode_unit} offline & dispatched critical alert.");
    }

    $this->info('Pemeriksaan LWT selesai. Unit terdampak: ' . $staleUnits->count());
})->purpose('Periksa perangkat ESP32 yang tidak mengirim heartbeat lebih dari 15 menit (Tabel Notifikasi Kritis)');

Artisan::command('alerts:repeat-unconfirmed', function (MqttAlertService $mqttService) {
    $pendingAlerts = Notifikasi::with('jerigen.nelayan')
        ->whereIn('prioritas', ['tinggi', 'kritis'])
        ->where('status_konfirmasi', 'pending')
        ->where('triggered_at', '<=', now()->subMinutes(10))
        ->get();

    foreach ($pendingAlerts as $notif) {
        $res = $mqttService->resendUnconfirmedAlert($notif);
        $this->line("Eskalasi ulang #{$notif->id} ({$notif->prioritas}): " . implode(', ', $res));
    }

    $this->info('Pengulangan 10 menit selesai. Alert aktif diulang: ' . $pendingAlerts->count());
})->purpose('Ulangi pengiriman notifikasi Tinggi & Kritis tiap 10 menit hingga dikonfirmasi pengguna (Hal. 20 PDF)');

Artisan::command('telegram:test {prioritas=sedang}', function (string $prioritas, MqttAlertService $mqttService) {
    $unit = Jerigen::first();
    if (! $unit) {
        $this->error('Belum ada data unit jerigen. Jalankan php artisan migrate --seed terlebih dahulu.');
        return self::FAILURE;
    }

    $notif = $mqttService->dispatchAlert(
        $unit,
        $prioritas,
        'Uji Koneksi Telegram Bot API AquaCrab',
        'CLI Test • Prioritas ' . strtoupper($prioritas),
        'Pesan uji otomatis dari Sistem Cerdas Kualitas Air Kepiting Bakau (Scylla serrata).',
        'test_cli'
    );

    $this->info("Notifikasi dibuat (#{$notif->id}): {$notif->info_pengiriman}");
    return self::SUCCESS;
})->purpose('Kirim pesan uji ke Telegram Bot API sesuai konfigurasi .env');

Schedule::command('devices:check-offline')->everyFiveMinutes();
Schedule::command('alerts:repeat-unconfirmed')->everyTenMinutes();

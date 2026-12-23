<?php

use App\Models\Jerigen;
use App\Models\Notifikasi;
use App\Services\ActuatorControl;
use App\Services\MqttAlertService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('devices:check-offline', function (MqttAlertService $mqttService) {
    $threshold = now()->subMinutes(15);
    $staleUnits = Jerigen::registered()->where('status_aktif', true)->whereIn('status_koneksi', ['online', 'sensor_fault', 'offline'])
        ->whereNull('offline_alert_at')
        ->whereNotNull('last_seen_at')
        ->where('last_seen_at', '<', $threshold)
        ->get();

    foreach ($staleUnits as $unit) {
        $transitioned = Jerigen::registered()->whereKey($unit->id)->where('status_aktif', true)
            ->where('last_seen_at', '<', $threshold)->whereNull('offline_alert_at')
            ->whereIn('status_koneksi', ['online', 'sensor_fault', 'offline'])
            ->update(['status_koneksi' => 'offline', 'offline_alert_at' => now()]);
        if ($transitioned === 0) {
            continue;
        }

        $mqttService->dispatchAlert(
            $unit,
            'kritis',
            'Perangkat tidak terhubung lebih dari 15 menit',
            'Belum ada paket perangkat lebih dari 15 menit',
            "Perangkat {$unit->nama} ({$unit->kode_unit}) kehilangan komunikasi lebih dari 15 menit. Periksa catu daya, sinyal Wi-Fi, dan koneksi broker.",
            'device_offline'
        );
        $this->warn("{$unit->kode_unit} ditandai offline dan peringatan dicatat.");
    }

    $this->info('Pemeriksaan koneksi selesai. Unit terdampak: '.$staleUnits->count());
})->purpose('Periksa perangkat tanpa komunikasi selama lebih dari 15 menit');

Artisan::command('alerts:repeat-unconfirmed', function (MqttAlertService $mqttService) {
    $cutoff = now()->subMinutes(10);
    $pendingAlerts = Notifikasi::with('jerigen.nelayan')
        ->whereHas('jerigen', fn ($query) => $query->registered())
        ->whereIn('prioritas', ['tinggi', 'kritis'])
        ->where('status_konfirmasi', 'pending')
        ->where('triggered_at', '<=', $cutoff)
        ->where(fn ($query) => $query->whereNull('last_repeat_attempt_at')->orWhere('last_repeat_attempt_at', '<=', $cutoff))
        ->get();

    foreach ($pendingAlerts as $notif) {
        $claimed = Notifikasi::whereKey($notif->id)->where('status_konfirmasi', 'pending')
            ->where(fn ($query) => $query->whereNull('last_repeat_attempt_at')->orWhere('last_repeat_attempt_at', '<=', $cutoff))
            ->update(['last_repeat_attempt_at' => now()]);
        if (! $claimed) {
            continue;
        }

        $res = $mqttService->resendUnconfirmedAlert($notif);
        $this->line("Eskalasi ulang #{$notif->id} ({$notif->prioritas}): ".implode(', ', $res));
    }

    $this->info('Pengulangan 10 menit selesai. Alert aktif diulang: '.$pendingAlerts->count());
})->purpose('Ulangi pengiriman notifikasi Tinggi & Kritis tiap 10 menit hingga dikonfirmasi pengguna (Hal. 20 PDF)');

Artisan::command('telegram:test {prioritas=sedang}', function (string $prioritas, MqttAlertService $mqttService) {
    $unit = Jerigen::registered()->first();
    if (! $unit) {
        $this->error('Hubungkan perangkat sebelum menjalankan uji kanal notifikasi.');

        return self::FAILURE;
    }

    $notif = $mqttService->dispatchAlert(
        $unit,
        $prioritas,
        'Uji Koneksi Telegram Bot API AquaCrab',
        'CLI Test • Prioritas '.strtoupper($prioritas),
        'Pesan uji otomatis dari Sistem Cerdas Kualitas Air Kepiting Bakau (Scylla serrata).',
        'test_cli'
    );

    $this->info("Notifikasi dibuat (#{$notif->id}): {$notif->info_pengiriman}");

    return self::SUCCESS;
})->purpose('Kirim pesan uji ke Telegram Bot API sesuai konfigurasi .env');

Artisan::command('actuators:expire-commands', function (ActuatorControl $control): void {
    $this->info('Perintah tanpa ACK: '.$control->expireUnacknowledged());
})->purpose('Catat dan laporkan perintah aktuator yang melewati tenggat ACK');

Schedule::command('actuators:expire-commands')->everyMinute()->withoutOverlapping();
Schedule::command('devices:check-offline')->everyFiveMinutes();
Schedule::command('alerts:repeat-unconfirmed')->everyMinute()->withoutOverlapping();

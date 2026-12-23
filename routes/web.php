<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\InferensiFuzzyController;
use App\Http\Controllers\KalibrasiSensorController;
use App\Http\Controllers\KontrolAktuatorController;
use App\Http\Controllers\MobilePwaController;
use App\Http\Controllers\NotifikasiController;
use App\Http\Controllers\PengaturanFuzzyController;
use App\Http\Controllers\RiwayatSensorController;
use App\Http\Middleware\RequireAquaCrabSession;
use App\Services\PrototypeTelemetry;
use Illuminate\Support\Facades\Route;

// ===== Auth =====
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->middleware('throttle:10,1')->name('login.submit');
Route::middleware(RequireAquaCrabSession::class)->group(function () {
    Route::get('/sesi', [AuthController::class, 'sessionStatus'])->name('session.status');
    Route::post('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('/profil', [AuthController::class, 'profile'])->name('profil');
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/dashboard/prototipe', [DashboardController::class, 'prototype'])->name('dashboard.prototype');
    Route::get('/dashboard/telemetri/{device:kode_unit}', [DashboardController::class, 'telemetry'])
        ->middleware('throttle:40,1')->name('dashboard.telemetry');
    require __DIR__.'/devices.php';

    Route::get('/analisis-kualitas-air', [InferensiFuzzyController::class, 'index'])->name('analisis-kualitas-air');
    Route::get('/inferensi-fuzzy', fn () => redirect()->route('analisis-kualitas-air', request()->only('device')))->name('inferensi-fuzzy');
    Route::get('/analisis-fuzzy-detail', fn () => redirect()->route('analisis-kualitas-air', request()->only('device')))->name('analisis-fuzzy-detail');

    // ===== Kontrol Aktuator (Auto/Manual + 4 Relay 12V) =====
    Route::get('/kontrol-aktuator', [KontrolAktuatorController::class, 'index'])->name('kontrol-aktuator');
    Route::post('/kontrol-aktuator/mode', [KontrolAktuatorController::class, 'command'])->middleware('throttle:15,1')->name('kontrol-aktuator.mode');
    Route::post('/kontrol-aktuator/toggle', [KontrolAktuatorController::class, 'command'])->middleware('throttle:15,1')->name('kontrol-aktuator.toggle');
    Route::post('/kontrol-aktuator/dosing-instan', [KontrolAktuatorController::class, 'command'])->middleware('throttle:15,1')->name('kontrol-aktuator.dosing');

    // ===== Riwayat Sensor, Fuzzy, Aktuator & Ekspor CSV/PDF =====
    Route::get('/riwayat-sensor', [RiwayatSensorController::class, 'index'])->name('riwayat-sensor');
    Route::get('/riwayat-sensor/export-csv', [RiwayatSensorController::class, 'exportCsv'])->name('riwayat-sensor.csv');
    Route::get('/riwayat-sensor/export-pdf', [RiwayatSensorController::class, 'exportPdf'])->name('riwayat-sensor.pdf');

    // ===== Pusat Notifikasi & Peringatan 4 Tingkat Prioritas =====
    Route::get('/notifikasi-wadah/panel', [NotifikasiController::class, 'panel'])->name('notifikasi-wadah.panel');
    Route::get('/notifikasi-wadah', [NotifikasiController::class, 'index'])->name('notifikasi-wadah');
    Route::get('/notifikasi-alarm', fn () => redirect()->route('notifikasi-wadah', request()->only('device')))->name('notifikasi-alarm');
    Route::post('/notifikasi-wadah/web-push', [NotifikasiController::class, 'subscribe'])
        ->middleware('throttle:10,1')->name('notifikasi-wadah.push');
    Route::delete('/notifikasi-wadah/web-push', [NotifikasiController::class, 'unsubscribe'])
        ->middleware('throttle:10,1');
    Route::post('/notifikasi-wadah/konfirmasi/{id}', [NotifikasiController::class, 'confirm'])->name('notifikasi-wadah.confirm');
    Route::post('/notifikasi-wadah/konfirmasi-semua', [NotifikasiController::class, 'confirmAll'])->name('notifikasi-wadah.confirm-all');

    Route::get('/diagnostik-kalibrasi', [KalibrasiSensorController::class, 'index'])->name('diagnostik-kalibrasi');
    Route::get('/kalibrasi-sensor', fn () => redirect()->route('diagnostik-kalibrasi', request()->only('device')))->name('kalibrasi-sensor');
    Route::get('/diagnostik-hardware', fn () => redirect()->route('diagnostik-kalibrasi', request()->only('device')))->name('diagnostik-hardware');
    Route::post('/diagnostik-kalibrasi/catatan', [KalibrasiSensorController::class, 'saveCalibration'])->name('diagnostik-kalibrasi.save');

    Route::post('/diagnostik-kalibrasi/dua-titik', [KalibrasiSensorController::class, 'saveTwoPoint'])
        ->middleware('throttle:10,1')->name('diagnostik-kalibrasi.two-point');

    // ===== Pengaturan Fuzzy [a,b,c,d], MQTT LWT & Alert Dispatcher (Khusus Teknisi) =====
    Route::get('/pengaturan', [PengaturanFuzzyController::class, 'index'])->name('pengaturan');
    Route::post('/pengaturan/fuzzy', [PengaturanFuzzyController::class, 'saveFuzzyConfig'])->name('pengaturan.fuzzy');

    Route::get('/mqtt-test', function (PrototypeTelemetry $telemetry) {
        abort_unless($telemetry->legacyVisible(), 404);
        abort_unless(auth()->user()?->hasTechnicalAccess(), 403);

        return response()->json($telemetry->snapshot());
    })->name('prototype.telemetry');
});

Route::get('/mobile-app', [MobilePwaController::class, 'index'])->name('mobile-app');

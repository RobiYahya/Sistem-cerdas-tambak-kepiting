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
use Illuminate\Support\Facades\Route;

// ===== Auth =====
Route::get('/login', [AuthController::class, 'showLogin'])->name('login');
Route::post('/login', [AuthController::class, 'login'])->name('login.submit');
Route::get('/logout', [AuthController::class, 'logout'])->name('logout');
Route::get('/switch-role', [AuthController::class, 'switchRole'])->name('switch-role');

// ===== Dashboard & Multi-Unit Management =====
Route::get('/', [DashboardController::class, 'index'])->name('dashboard');
Route::post('/perangkat/tambah', [DashboardController::class, 'storeDevice'])->name('perangkat.store');
Route::post('/perangkat/update/{id}', [DashboardController::class, 'updateDevice'])->name('perangkat.update');
Route::post('/perangkat/delete/{id}', [DashboardController::class, 'destroyDevice'])->name('perangkat.destroy');
Route::post('/iot/simulasi/{kodeUnit}', [DashboardController::class, 'simulateTelemetry'])->name('iot.simulasi');

// ===== Analisa & Inferensi Fuzzy (54 + 14 Aturan) =====
Route::get('/inferensi-fuzzy', [InferensiFuzzyController::class, 'index'])->name('inferensi-fuzzy');
Route::get('/analisis-fuzzy-detail', [InferensiFuzzyController::class, 'index'])->name('analisis-fuzzy-detail');

// ===== Kontrol Aktuator (Auto/Manual + 4 Relay 12V) =====
Route::get('/kontrol-aktuator', [KontrolAktuatorController::class, 'index'])->name('kontrol-aktuator');
Route::post('/kontrol-aktuator/mode', [KontrolAktuatorController::class, 'updateMode'])->name('kontrol-aktuator.mode');
Route::post('/kontrol-aktuator/toggle', [KontrolAktuatorController::class, 'toggleActuator'])->name('kontrol-aktuator.toggle');
Route::post('/kontrol-aktuator/dosing-instan', [KontrolAktuatorController::class, 'instantDosing'])->name('kontrol-aktuator.dosing');

// ===== Riwayat Sensor, Fuzzy, Aktuator & Ekspor CSV/PDF =====
Route::get('/riwayat-sensor', [RiwayatSensorController::class, 'index'])->name('riwayat-sensor');
Route::get('/riwayat-sensor/export-csv', [RiwayatSensorController::class, 'exportCsv'])->name('riwayat-sensor.csv');
Route::get('/riwayat-sensor/export-pdf', [RiwayatSensorController::class, 'exportPdf'])->name('riwayat-sensor.pdf');

// ===== Pusat Notifikasi & Peringatan 4 Tingkat Prioritas =====
Route::get('/notifikasi-wadah', [NotifikasiController::class, 'index'])->name('notifikasi-wadah');
Route::get('/notifikasi-alarm', [NotifikasiController::class, 'index'])->name('notifikasi-alarm');
Route::post('/notifikasi-wadah/konfirmasi/{id}', [NotifikasiController::class, 'confirm'])->name('notifikasi-wadah.confirm');
Route::post('/notifikasi-wadah/konfirmasi-semua', [NotifikasiController::class, 'confirmAll'])->name('notifikasi-wadah.confirm-all');

// ===== Kalibrasi Sensor & Diagnostik Hardware (Khusus Teknisi) =====
Route::get('/kalibrasi-sensor', [KalibrasiSensorController::class, 'index'])->name('kalibrasi-sensor');
Route::get('/diagnostik-hardware', [KalibrasiSensorController::class, 'diagnostik'])->name('diagnostik-hardware');
Route::post('/kalibrasi-sensor/simpan', [KalibrasiSensorController::class, 'saveCalibration'])->name('kalibrasi-sensor.save');

// ===== Pengaturan Fuzzy [a,b,c,d], MQTT LWT & Alert Dispatcher (Khusus Teknisi) =====
Route::get('/pengaturan', [PengaturanFuzzyController::class, 'index'])->name('pengaturan');
Route::post('/pengaturan/telemetri', [PengaturanFuzzyController::class, 'saveTelemetryConfig'])->name('pengaturan.telemetri');
Route::post('/pengaturan/fuzzy', [PengaturanFuzzyController::class, 'saveFuzzyConfig'])->name('pengaturan.fuzzy');
Route::post('/pengaturan/uji-notifikasi', [PengaturanFuzzyController::class, 'sendTestAlert'])->name('pengaturan.test-alert');

// ===== Tampilan Aplikasi Android / PWA (3 Layar Utama Hal. 18 PDF) =====
Route::get('/mobile-app', [MobilePwaController::class, 'index'])->name('mobile-app');

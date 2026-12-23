<?php

use App\Http\Controllers\DeviceController;
use Illuminate\Support\Facades\Route;

Route::prefix('perangkat')->name('perangkat.')->group(function (): void {
    Route::get('/', [DeviceController::class, 'index'])->name('index');
    Route::get('/pemilik', [DeviceController::class, 'owners'])->name('owners');
    Route::get('/tambah', [DeviceController::class, 'index'])->name('create');
    Route::post('/tambah', [DeviceController::class, 'store'])->name('store');
    Route::get('/{device}/status', [DeviceController::class, 'status'])->middleware('throttle:30,1,device-status:')->name('status');
    Route::get('/{device}/firmware', [DeviceController::class, 'firmware'])->name('firmware');
    Route::post('/{device}/konfigurasi', [DeviceController::class, 'provision'])->middleware('throttle:8,1,device-provision:')->name('provision');
    Route::post('/{device}/selesaikan', [DeviceController::class, 'complete'])->middleware('throttle:12,1,device-complete:')->name('complete');
    Route::post('/{device}/batalkan', [DeviceController::class, 'cancel'])->name('cancel');
    Route::patch('/{device}', [DeviceController::class, 'update'])->name('update');
    Route::patch('/{device}/aktivasi', [DeviceController::class, 'activation'])->name('activation');
    Route::get('/{device}', [DeviceController::class, 'show'])->name('show');
});

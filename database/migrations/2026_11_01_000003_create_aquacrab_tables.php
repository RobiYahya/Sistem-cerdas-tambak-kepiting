<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('nelayan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('nama');
            $table->string('no_hp', 30)->nullable();
            $table->string('telegram_chat_id', 50)->nullable();
            $table->string('lokasi')->nullable();
            $table->timestamps();
        });

        Schema::create('jerigen', function (Blueprint $table) {
            $table->id();
            $table->string('kode_unit', 32)->unique();
            $table->unsignedInteger('nomor_unit')->default(1);
            $table->string('nama');
            $table->string('tipe')->default('Bioreaktor Mini 20L');
            $table->string('lokasi')->default('Sektor Utara — Rak Bioreaktor A1');
            $table->unsignedInteger('kapasitas')->default(20);
            $table->boolean('status_aktif')->default(true);
            $table->string('status_koneksi', 20)->default('online');
            $table->string('api_token', 64)->unique();
            $table->integer('rssi')->default(-68);
            $table->unsignedInteger('uptime_detik')->default(11580);
            $table->string('firmware_version', 32)->default('v2.4.1-esp32');
            $table->string('mode_kontrol', 16)->default('auto');
            $table->unsignedInteger('interval_akuisisi')->default(300);
            $table->unsignedInteger('interval_heartbeat')->default(60);
            $table->json('fuzzy_config')->nullable();
            $table->json('kalibrasi_config')->nullable();
            $table->json('actuator_states')->nullable();
            $table->timestamp('last_seen_at')->nullable();
            $table->foreignId('nelayan_id')->nullable()->constrained('nelayan')->nullOnDelete();
            $table->timestamps();
            $table->string('sensor_profile', 24)->nullable();
            $table->json('installed_sensors')->nullable();
            $table->text('description')->nullable();
            $table->timestamp('configuration_issued_at')->nullable();
            $table->timestamp('retired_at')->nullable();
            $table->string('device_certificate_fingerprint', 64)->nullable();
            $table->unsignedTinyInteger('battery_percent')->nullable();
            $table->timestamp('offline_alert_at')->nullable();
            $table->timestamp('registered_at')->nullable()->index();
        });

        Schema::create('kepiting', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jerigen_id')->constrained('jerigen')->cascadeOnDelete();
            $table->string('spesies')->default('Scylla serrata');
            $table->date('tanggal_masuk');
            $table->decimal('berat_awal', 8, 2)->default(185.50);
            $table->decimal('berat_akhir', 8, 2)->nullable();
            $table->string('status', 30)->default('aktif');
            $table->timestamps();
        });

        Schema::create('sensor_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jerigen_id')->constrained('jerigen')->cascadeOnDelete();
            $table->timestamp('recorded_at')->index();
            $table->decimal('nilai_ph', 5, 2);
            $table->decimal('salinitas_ppt', 5, 2);
            $table->decimal('suhu_c', 5, 2);
            $table->decimal('do_mgl', 5, 2);
            $table->decimal('turbiditas_ntu', 6, 2);
            $table->decimal('level_air', 5, 2);
            $table->integer('rssi')->nullable();
            $table->decimal('ik', 5, 2)->default(0);
            $table->decimal('io', 5, 2)->default(0);
            $table->decimal('if_fisik', 5, 2)->default(0);
            $table->decimal('skor_fuzzy', 5, 2)->default(0);
            $table->string('status_fuzzy', 30)->default('Baik');
            $table->json('aturan_aktif')->nullable();
            $table->string('aksi_ringkas')->nullable();
            $table->timestamps();
            $table->string('source', 16)->nullable();
        });

        Schema::create('kontrol_log', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jerigen_id')->constrained('jerigen')->cascadeOnDelete();
            $table->timestamp('executed_at')->index();
            $table->decimal('skor_fuzzy', 5, 2)->nullable();
            $table->string('status_fuzzy', 30)->nullable();
            $table->string('aturan_aktif')->nullable();
            $table->string('aktuator', 50);
            $table->string('aksi', 80);
            $table->unsignedInteger('durasi')->default(0);
            $table->string('trigger_sumber', 20)->default('fuzzy');
            $table->string('operator', 80)->nullable();
            $table->string('mqtt_topic', 120)->nullable();
            $table->unsignedTinyInteger('qos')->default(2);
            $table->text('catatan')->nullable();
            $table->timestamps();
            $table->string('event_key', 64)->nullable();
            $table->string('outcome', 20)->nullable()->index();
            $table->timestamp('expires_at')->nullable();
            $table->unique(['jerigen_id', 'event_key']);
        });

        Schema::create('notifikasi', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jerigen_id')->constrained('jerigen')->cascadeOnDelete();
            $table->string('tipe', 50)->default('parameter');
            $table->string('prioritas', 20)->index();
            $table->string('judul');
            $table->string('nilai_pemicu')->nullable();
            $table->text('pesan');
            $table->json('kanal')->nullable();
            $table->string('info_pengiriman')->nullable();
            $table->string('status_konfirmasi', 20)->default('pending');
            $table->string('dikonfirmasi_oleh')->nullable();
            $table->timestamp('dikonfirmasi_pada')->nullable();
            $table->timestamp('triggered_at')->index();
            $table->timestamps();
            $table->timestamp('last_repeat_attempt_at')->nullable();
        });

        Schema::create('mqtt_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jerigen_id')->nullable()->constrained('jerigen')->cascadeOnDelete();
            $table->string('topic', 120)->index();
            $table->string('direction', 16)->default('publish');
            $table->unsignedTinyInteger('qos')->default(1);
            $table->json('payload');
            $table->string('mode', 20)->default('mock');
            $table->timestamps();
        });

        Schema::create('prototype_sensor_readings', function (Blueprint $table) {
            $table->id();
            $table->string('source', 16);
            $table->string('message_id', 64)->nullable();
            $table->decimal('suhu', 5, 2)->nullable();
            $table->smallInteger('rssi')->nullable();
            $table->timestamp('received_at');
            $table->unsignedBigInteger('legacy_import_id')->nullable()->unique();
            $table->unique(['source', 'message_id']);
            $table->index(['source', 'id']);
            $table->index(['source', 'received_at', 'id'], 'prototype_readings_source_time_index');
        });

        Schema::create('device_temperature_readings', function (Blueprint $table) {
            $table->id();
            $table->foreignId('jerigen_id')->constrained('jerigen')->restrictOnDelete();
            $table->string('message_id', 64);
            $table->decimal('suhu', 5, 2)->nullable();
            $table->smallInteger('rssi')->nullable();
            $table->timestamp('received_at');
            $table->unique(['jerigen_id', 'message_id']);
            $table->index(['jerigen_id', 'id']);
        });

        Schema::create('six_sensor_frames', function (Blueprint $table) {
            $table->id();
            $table->string('source', 16);
            $table->string('unit_code', 32);
            $table->string('message_id', 64);
            $table->dateTime('sampled_at');
            $table->dateTime('received_at');
            $table->string('status', 16);
            $table->json('readings');
            $table->json('faults');
            $table->smallInteger('rssi')->nullable();
            $table->unique(['source', 'unit_code', 'message_id'], 'six_sensor_frame_identity');
            $table->index(['source', 'unit_code', 'sampled_at'], 'six_sensor_frame_history');
        });

        Schema::create('push_subscriptions', function (Blueprint $table) {
            $table->char('endpoint_hash', 64)->primary();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->text('subscription');
            $table->timestamp('updated_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('push_subscriptions');
        Schema::dropIfExists('six_sensor_frames');
        Schema::dropIfExists('device_temperature_readings');
        Schema::dropIfExists('prototype_sensor_readings');
        Schema::dropIfExists('mqtt_logs');
        Schema::dropIfExists('notifikasi');
        Schema::dropIfExists('kontrol_log');
        Schema::dropIfExists('sensor_log');
        Schema::dropIfExists('kepiting');
        Schema::dropIfExists('jerigen');
        Schema::dropIfExists('nelayan');
    }
};

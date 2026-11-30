@extends('layouts.app')

@section('title', 'Pengaturan Fuzzy & Sistem')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? 'AQ-BOX-A1';
    $unitName = $selectedDevice['nama'] ?? 'Unit 01 — Jerigen Bioreaktor 20L A1';
    $modeText = $dispatchLive ? 'LIVE DISPATCH AKTIF' : 'MOCK / LOG MODE (AMAN)';
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Pengaturan',
    'pageTitle'         => 'Pengaturan Fuzzy & Sistem',
    'pageSubtitle'      => "Konfigurasi batas fungsi keanggotaan trapesium [a, b, c, d], interval akuisisi sensor, dan parameter MQTT untuk dikirim ke crab/{$unitCode}/config (QoS 2).",
    'switchRoute'       => 'pengaturan',
])

<form method="POST" action="{{ route('pengaturan.fuzzy') }}">
    @csrf
    <input type="hidden" name="kode_unit" value="{{ $unitCode }}">

    {{-- 1. PARAMETER WAKTU TELEMETRI & AMBANG OFFLINE LWT (SESUAI FIGMA 1:1991) --}}
    <section class="fz-section-card">
        <span class="fz-stage-badge">MQTT CONFIG &bull; QoS 2</span>
        <h2 style="margin-top:8px; font-size:18px; font-weight:700;">Parameter Waktu Telemetri &amp; Ambang Offline LWT</h2>
        <p style="font-size:12.5px; color:#64748b; margin-top:4px;">Topik target: <code>crab/{{ $unitCode }}/config</code> &bull; QoS 2 ({{ $dispatchLive ? 'TLS Port 8883' : 'MOCK MODE — antrean tersimpan di database' }}).</p>

        <div class="pf-telemetry-grid">
            <div class="pf-tel-field">
                <label>Interval Akuisisi Sensor (detik)</label>
                <input type="number" name="interval_akuisisi" min="30" max="3600" value="{{ old('interval_akuisisi', $intervalAkuisisi) }}" required>
                <small>Standar default sistem: 300 detik (5 menit), rentang 30–3600 detik.</small>
            </div>

            <div class="pf-tel-field">
                <label>Interval Heartbeat Status (detik)</label>
                <input type="number" name="interval_heartbeat" min="15" max="900" value="{{ old('interval_heartbeat', $intervalHeartbeat) }}" required>
                <small>Interval pengiriman heartbeat status ESP32 yang dapat dikonfigurasi (15–900 detik).</small>
            </div>

            <div class="pf-lwt-box">
                <span>Ambang Offline Kritis (Tabel Notifikasi PDF)</span>
                <strong>&gt; 15 menit tanpa komunikasi</strong>
                <p>Didukung Last Will Testament (LWT) pada topik <code>crab/{{ $unitCode }}/status</code> (QoS 1) serta perintah <code>php artisan devices:check-offline</code>.</p>
            </div>
        </div>
    </section>

    {{-- 2. FUNGSI KEANGGOTAAN TRAPESIUM 6 PARAMETER AIR [a, b, c, d] (SESUAI FIGMA 1:2008) --}}
    <section class="fz-section-card">
        <span class="fz-stage-badge">BOUNDARY VALIDATION: a &le; b &le; c &le; d</span>
        <h2 style="margin-top:8px; font-size:18px; font-weight:700;">Fungsi Keanggotaan Trapesium 6 Parameter Air (ESP32 Fuzzy Config)</h2>
        <p style="font-size:12.5px; color:#64748b; margin-top:4px;">Setiap himpunan wajib memenuhi urutan monoton <code>a &le; b &le; c &le; d</code> sebelum diantrekan ke topik <code>crab/{{ $unitCode }}/config</code> (QoS 2).</p>

        <div class="pf-params-grid">
            @foreach ($fuzzyParams as $pKey => $pMeta)
                <div class="pf-param-box">
                    <div class="pf-pb-head">
                        <strong>{{ $pMeta['label'] }}</strong>
                        <code>{{ $pKey }}</code>
                    </div>

                    @foreach ($pMeta['sets'] as $term => $abcd)
                        <div class="pf-set-card">
                            <span class="pf-set-title">{{ $term }}</span>
                            <div class="pf-abcd-row">
                                @foreach (['a' => 0, 'b' => 1, 'c' => 2, 'd' => 3] as $letter => $idx)
                                    <div class="pf-abcd-col">
                                        <label>{{ $letter }}</label>
                                        <input type="number" step="any"
                                               name="sets[{{ $pKey }}][{{ $term }}][{{ $letter }}]"
                                               value="{{ rtrim(rtrim(number_format((float) $abcd[$idx], 2, '.', ''), '0'), '.') }}"
                                               required>
                                    </div>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="pf-save-bar">
            <p>Hanya Teknisi yang diizinkan mengirim perubahan. Validasi <code>a &le; b &le; c &le; d</code> diperiksa di server Laravel sebelum antre ke QoS 2.</p>
            <button type="submit" class="pf-btn-save">
                <i class="bi bi-cloud-check"></i>
                <span>Simpan &amp; Antrekan ke ESP32 (QoS 2)</span>
            </button>
        </div>
    </section>
</form>

{{-- 3. KANAL NOTIFIKASI EKSTERNAL & ESKALASI 10 MENIT (SESUAI FIGMA 1:2289) --}}
<section class="fz-section-card">
    <span class="fz-stage-badge">ALERT DISPATCHER &bull; HALAMAN 20 PDF</span>
    <h2 style="margin-top:8px; font-size:18px; font-weight:700;">Kanal Notifikasi Eksternal &amp; Eskalasi 10 Menit</h2>
    <p style="font-size:12.5px; color:#64748b; margin-top:4px;">
        Routing otomatis: Rendah (Push) &bull; Sedang (Push + Telegram) &bull; Tinggi (Push + Telegram + WA, ulang 10m) &bull; Kritis (+ Flag Panggilan Bot).
    </p>

    <div class="pf-dispatcher-grid">
        <div class="pf-disp-card">
            <span>Mode Dispatcher Global</span>
            <strong>{{ $modeText }}</strong>
            <p>Diatur via <code>ALERT_DISPATCH_ENABLED</code> di file <code>.env</code>.</p>
        </div>
        <div class="pf-disp-card">
            <span>Telegram Bot API</span>
            <strong>{{ config('services.aquacrab.telegram_bot_token') && config('services.aquacrab.telegram_default_chat_id') ? 'Terhubung (LIVE)' : 'Siap (Isi Token & Chat ID di .env)' }}</strong>
            <p>Aktif pada prioritas <strong>Sedang, Tinggi, &amp; Kritis</strong> (<code>TELEGRAM_BOT_TOKEN</code> &amp; <code>TELEGRAM_DEFAULT_CHAT_ID</code>).</p>
        </div>
        <div class="pf-disp-card">
            <span>WhatsApp Gateway (FONNTE)</span>
            <strong>{{ config('services.aquacrab.fonnte_token') ? 'Terhubung (LIVE)' : 'Mock / Log Mode' }}</strong>
            <p>Aktif pada prioritas <strong>Tinggi &amp; Kritis</strong>, eskalasi ulang tiap 10 menit hingga dikonfirmasi.</p>
        </div>
    </div>

    <form method="POST" action="{{ route('pengaturan.test-alert') }}" class="pf-test-bar">
        @csrf
        <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
        <div class="pf-test-left">
            <label for="selectPrioUji">Prioritas Uji:</label>
            <select id="selectPrioUji" name="prioritas" class="pf-select-prio">
                <option value="kritis">Kritis (+ Flag Panggilan Bot)</option>
                <option value="tinggi">Tinggi (WA + Telegram + Push, Ulang 10m)</option>
                <option value="sedang">Sedang (Telegram + Push)</option>
                <option value="rendah">Rendah (Push In-App Riwayat)</option>
            </select>
        </div>
        <button type="submit" class="pf-btn-test-alert">
            <i class="bi bi-send-fill"></i>
            <span>Kirim Uji Notifikasi WA/Telegram</span>
        </button>
    </form>
</section>

@endsection

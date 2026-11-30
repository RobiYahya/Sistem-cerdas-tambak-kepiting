@extends('layouts.app')

@section('title', 'Kalibrasi Sensor & Diagnostik Hardware')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? 'AQ-BOX-A1';
    $unitName = $selectedDevice['nama'] ?? 'Unit 01 — Jerigen Bioreaktor 20L A1';
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Kalibrasi & Diagnostik',
    'pageTitle'         => 'Kalibrasi Sensor',
    'pageSubtitle'      => "Kalibrasi 6 probe sensor dan diagnostik perangkat keras Bioreaktor Jerigen 20L (Khusus Teknisi). Perubahan dikirim ke crab/{$unitCode}/config (QoS 2).",
    'switchRoute'       => 'kalibrasi-sensor',
])

{{-- 1. BANNER STANDAR KALIBRASI LAPANGAN & PENGIRIMAN KONFIGURASI QoS 2 --}}
<section class="fz-edge-banner">
    <div class="fz-edge-icon">
        <i class="bi bi-bullseye"></i>
    </div>
    <div class="fz-edge-body">
        <div class="fz-edge-top">
            <h3>Standar Kalibrasi Lapangan &amp; Pengiriman Konfigurasi QoS 2</h3>
            <span class="fz-mqtt-pill">MQTT: crab/{{ $unitCode }}/config &middot; QoS 2 ({{ env('ALERT_DISPATCH_ENABLED', false) ? 'LIVE' : 'MOCK MODE' }})</span>
        </div>
        <p>
            Probe pH (<strong>pH-4502C</strong>) dikalibrasi 2 titik dengan larutan buffer <strong>pH 4,01</strong> dan <strong>pH 6,86 / 7,00</strong> menggunakan referensi <strong>Hanna Instruments HI98107</strong>. Probe EC/Salinitas (<strong>SEN0244</strong>) dikalibrasi 2 titik dengan larutan konduktivitas <strong>1.413 &mu;S/cm</strong> dan <strong>12.88 mS/cm</strong> beserta verifikasi refraktometer.
        </p>
    </div>
</section>

{{-- 2. GRID 6 PROBE SENSOR (2 KOLOM x 3 BARIS SESUAI FIGMA 1:1689) --}}
<div class="cal-probes-grid">
    @foreach ($probes as $key => $pr)
        <article class="cal-probe-card">
            <div class="cpc-head">
                <div>
                    <span class="cpc-badge">{{ $pr['badge'] ?? strtoupper($key) }}</span>
                    <h3>{{ $pr['nama'] }}</h3>
                </div>
                <div class="cpc-current-box">
                    <span>Nilai Saat Ini</span>
                    <strong>{{ $currentValues[$key] ?? '-' }}</strong>
                </div>
            </div>

            <div class="cpc-info-box">
                <div><span>Metode:</span> <strong>{{ $pr['metode'] }}</strong></div>
                <div><span>Referensi:</span> <strong>{{ $pr['referensi'] }}</strong></div>
                <div><span>Offset Aktif:</span> <span>{{ $pr['offset_fmt'] }}</span></div>
                <div><span>Kalibrasi Terakhir:</span> <span>{{ $pr['last_cal'] }}</span></div>
            </div>

            <form method="POST" action="{{ route('kalibrasi-sensor.save') }}" class="cpc-form">
                @csrf
                <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
                <input type="hidden" name="sensor" value="{{ $key }}">

                <div class="cpc-inputs-grid">
                    <div class="cpc-field">
                        <label>{{ $pr['point1_lbl'] }}</label>
                        <input type="number" step="any" name="point1" value="{{ $pr['point1'] }}" required>
                    </div>
                    <div class="cpc-field">
                        <label>{{ $pr['point2_lbl'] }}</label>
                        <input type="number" step="any" name="point2" value="{{ $pr['point2'] }}" required>
                    </div>
                    <div class="cpc-field">
                        <label>Offset Terukur</label>
                        <input type="number" step="any" name="offset" value="{{ number_format((float) ($pr['offset'] ?? 0), 2, '.', '') }}" required>
                    </div>
                    <div class="cpc-field">
                        <label>Alat Referensi</label>
                        <input type="text" name="referensi" value="{{ $pr['referensi'] }}" required>
                    </div>
                </div>

                <button type="submit" class="cpc-submit-btn">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <span>Antrekan Kalibrasi (QoS 2)</span>
                </button>
            </form>
        </article>
    @endforeach
</div>

{{-- 3. DIAGNOSTIK HARDWARE — INVENTARIS PERANGKAT KERAS & CATU DAYA (SESUAI FIGMA 1:1861) --}}
<section class="fz-section-card" id="diagnostik-hardware" style="margin-top:22px;">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">DIAGNOSTIK HARDWARE</span>
            <h2>Inventaris Perangkat Keras &amp; Catu Daya {{ $unitCode }}</h2>
            <p>Spesifikasi fisik aktual wadah budidaya kepiting bakau (Scylla serrata) skala bioreaktor mini 20 Liter.</p>
        </div>
        <span class="fz-count-pill">NODE {{ strtoupper($selectedDevice['status'] ?? 'ONLINE') }}</span>
    </div>

    <div class="cal-diag-grid">
        <div class="cal-diag-box">
            <h4><i class="bi bi-cpu"></i> Node Mikrokontroler</h4>
            <ul>
                <li><strong>Unit:</strong> {{ $unitName }} ({{ $unitCode }})</li>
                <li><strong>Tipe Wadah:</strong> Jerigen Bioreaktor Mini 20 Liter (Tutup Rangka Mesh Stainless + Grommet)</li>
                <li><strong>Mikrokontroler &amp; Firmware:</strong> ESP32 DevKit v1 Dual-core 240 MHz &middot; {{ $selectedDevice['firmware'] ?? 'v2.4.1-esp32' }}</li>
                <li><strong>Sinyal Wi-Fi / Uptime:</strong> {{ $selectedDevice['rssi'] ?? '-68 dBm' }} &bull; {{ $selectedDevice['uptime'] ?? '3h 3j' }}</li>
            </ul>
        </div>

        <div class="cal-diag-box">
            <h4><i class="bi bi-plug"></i> Catu Daya &amp; Modul Kontrol Relay</h4>
            <ul>
                <li><strong>Catu Daya Utama:</strong> Adaptor 12V 5A (Kabinet Pelindung Eksternal Terpisah)</li>
                <li><strong>Regulator Logika:</strong> Step-down Buck Converter LM2596 5V untuk ESP32 &amp; 6 Probe Sensor</li>
                <li><strong>Kontrol Daya:</strong> Relay 4-Channel Optocoupler 5V/12V DC (10A/250VAC, Opto-isolated)</li>
                <li><strong>4 Aktuator Terhubung:</strong> Solenoid Valve 12V NC, Aerator, Pompa Sirkulasi, Dosing Pump Peristaltik</li>
            </ul>
        </div>
    </div>
</section>

@endsection

@if ($focusDiagnostik ?? false)
@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        document.getElementById('diagnostik-hardware')?.scrollIntoView({ behavior: 'smooth' });
    });
</script>
@endpush
@endif

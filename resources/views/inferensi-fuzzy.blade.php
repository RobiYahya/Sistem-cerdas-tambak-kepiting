@extends('layouts.app')

@section('title', 'Analisa & Inferensi Fuzzy')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? 'AQ-BOX-A1';
    $unitName = $selectedDevice['nama'] ?? 'Unit 01 — Jerigen Bioreaktor 20L A1';
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Analisa & Inferensi Fuzzy',
    'pageTitle'         => 'Analisa & Inferensi Fuzzy',
    'pageSubtitle'      => "Visualisasi 4 tahap Hierarchical Fuzzy Logic Controller pada Bioreaktor Jerigen 20L (Scylla serrata) — dieksekusi di ESP32 dan diterima Laravel melalui topik crab/{$unitCode}/fuzzy (QoS 1).",
    'switchRoute'       => 'inferensi-fuzzy',
])

{{-- 1. BANNER EKSEKUSI FUZZY DI MIKROKONTROLER ESP32 (EDGE COMPUTING) --}}
<section class="fz-edge-banner">
    <div class="fz-edge-icon">
        <i class="bi bi-cpu"></i>
    </div>
    <div class="fz-edge-body">
        <div class="fz-edge-top">
            <h3>Eksekusi Fuzzy di Mikrokontroler ESP32 (Edge Computing)</h3>
            <span class="fz-mqtt-pill">MQTT: crab/{{ $unitCode }}/fuzzy &middot; QoS 1</span>
        </div>
        <p>
            Sesuai arsitektur resmi tesis, mesin inferensi fuzzy berjalan langsung di embedded system ESP32. Alur data resmi adalah
            <strong>ESP32 &rarr; MQTT Broker &rarr; Laravel Backend &rarr; Aplikasi</strong>. Aplikasi web memvisualisasikan derajat keanggotaan, sub-indeks FIS-1 s/d FIS-3, aturan aktif R1–R54 / A1–A14, serta skor akhir Centroid SKA secara sinkron.
        </p>
        <div class="fz-topic-chips">
            <span class="fz-topic-chip">telemetry QoS 1</span>
            <span class="fz-topic-chip">fuzzy QoS 1</span>
            <span class="fz-topic-chip">actuator/state QoS 1</span>
            <span class="fz-topic-chip">actuator/cmd QoS 2</span>
            <span class="fz-topic-chip">config QoS 2</span>
            <span class="fz-topic-chip">alert QoS 2</span>
            <span class="fz-topic-chip">status QoS 1 (LWT &gt; 15m)</span>
        </div>
    </div>
</section>

{{-- 2. TAHAP 1 — FUZZIFIKASI 6 PARAMETER SENSOR & KURVA TRAPESIUM [a, b, c, d] --}}
<section class="fz-section-card">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">TAHAP 1</span>
            <h2>Fuzzifikasi 6 Parameter Sensor &amp; Kurva Trapesium [a, b, c, d]</h2>
            <p>Derajat keanggotaan &mu; &isin; [0, 1] untuk pembacaan terkini pada {{ $unitName }}.</p>
        </div>
        @if ($isTeknisi)
            <a href="{{ route('pengaturan', ['device' => $unitCode]) }}" class="fz-btn-outline-green">
                <i class="bi bi-sliders"></i>
                <span>Ubah Batas [a,b,c,d] (QoS 2)</span>
            </a>
        @endif
    </div>

    <div class="fz-param-grid">
        @foreach ($fuzzCards as $fc)
            <article class="fz-param-card">
                <div class="fz-pc-top">
                    <span class="fz-pc-title">{{ $fc['label'] }}</span>
                    <span class="fz-pc-key">{{ $fc['key'] }}</span>
                </div>
                <div class="fz-pc-val">
                    <strong>{{ $fc['nilai'] }}</strong>
                    <small>{{ $fc['satuan'] }}</small>
                </div>

                {{-- Kurva Trapesium Dinamis SVG --}}
                <div class="fz-curve-box">
                    <svg viewBox="0 0 338 66" class="fz-curve-svg" xmlns="http://www.w3.org/2000/svg">
                        <line x1="14" y1="56" x2="324" y2="56" stroke="#cbd5e1" stroke-width="1"/>
                        @foreach ($fc['polygons'] as $poly)
                            <polygon points="{{ $poly['points'] }}" fill="{{ $poly['fill'] }}" stroke="{{ $poly['stroke'] }}" stroke-width="1.6" stroke-linejoin="round"/>
                        @endforeach
                        <line x1="{{ $fc['marker_x'] }}" y1="6" x2="{{ $fc['marker_x'] }}" y2="58" stroke="#0f172a" stroke-width="1.6" stroke-dasharray="3 2"/>
                        <circle cx="{{ $fc['marker_x'] }}" cy="10" r="3.2" fill="#0f172a"/>
                    </svg>
                </div>

                {{-- 3 Himpunan Linguistik & Bar Derajat Keanggotaan --}}
                <div class="fz-sets-list">
                    @foreach ($fc['sets'] as $st)
                        <div class="fz-set-row">
                            <div class="fz-set-text">
                                <span>{{ $st['term'] }} {{ $st['abcd'] }}</span>
                                <strong>&mu; = {{ $st['mu_fmt'] }}</strong>
                            </div>
                            <div class="fz-set-track">
                                <div class="fz-set-fill" style="width: {{ $st['pct'] }}%; background: {{ $st['bar_col'] }};"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>
</section>

{{-- 3. SPLIT ROW: TAHAP 2 (INDEKS SUB-FIS) & TAHAP 4 (DEFUZZIFIKASI SKA CENTROID) --}}
<div class="fz-stage24-grid">
    {{-- Kiri: Tahap 2 --}}
    <section class="fz-section-card" style="margin-bottom:0;">
        <span class="fz-stage-badge">TAHAP 2</span>
        <h2 style="margin-top:8px; font-size:18px; font-weight:700;">Indeks Sub-FIS Hierarkis (FIS-1 s/d FIS-3)</h2>
        <p style="font-size:12.5px; color:#64748b; margin-top:4px;">Agregasi parsial dari masing-masing kelompok sensor pada ESP32.</p>

        <div class="fz-subfis-list">
            @foreach ($subSistem as $sub)
                <div class="fz-subfis-item">
                    <div class="fz-sfi-top">
                        <div>
                            <div class="fz-sfi-title-row">
                                <span class="fz-fis-pill">{{ $sub['kode'] }}</span>
                                <strong>{{ $sub['nama'] }}</strong>
                            </div>
                            <span class="fz-sfi-desc">{{ $sub['subtitle'] }}</span>
                        </div>
                        <div class="fz-sfi-score">
                            <strong>{{ $sub['format'] }}</strong>
                            <small>/100</small>
                        </div>
                    </div>
                    <div class="fz-sfi-bar">
                        <div class="fz-sfi-fill" style="width: {{ min(100, max(0, $sub['nilai'])) }}%;"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Kanan: Tahap 4 --}}
    <section class="fz-centroid-forest-card">
        <div class="fz-cfc-top">
            <span class="fz-cfc-stage">TAHAP 4 &middot; FIS-4 CENTROID</span>
            <span class="fz-cfc-status"><i class="dot"></i> {{ strtoupper($agregasi['status']) }}</span>
        </div>

        <h2>Defuzzifikasi SKA &amp; Klasifikasi Kualitas Air</h2>
        <p>Luaran Status Kualitas Air (SKA) berdasarkan skor centroid z* terkini.</p>

        <div class="fz-cfc-middle">
            <div>
                <span class="fz-cfc-lbl">Skor Centroid z*</span>
                <strong class="fz-cfc-big">{{ $agregasi['format'] }}</strong>
            </div>
            <div class="fz-cfc-gauge">
                <svg viewBox="0 0 110 110" width="104" height="104">
                    <circle cx="55" cy="55" r="44" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="10"/>
                    <circle cx="55" cy="55" r="44" fill="none" stroke="#d7ff59" stroke-width="10" stroke-linecap="round"
                            stroke-dasharray="{{ round(2 * 3.14159 * 44 * $agregasi['skor'] / 100, 2) }} {{ round(2 * 3.14159 * 44, 2) }}"
                            transform="rotate(-90 55 55)"/>
                </svg>
                <div class="fz-cfc-gauge-txt">
                    <strong>{{ $agregasi['format'] }}</strong>
                    <span>SKA Final</span>
                </div>
            </div>
        </div>

        @php
            $skaNow = strtolower($agregasi['status']);
        @endphp
        <div class="fz-cfc-tiers">
            <div class="fz-tier-box {{ $skaNow === 'buruk' ? 'active' : '' }}">
                <strong>Buruk</strong>
                <span>&lt; 30</span>
            </div>
            <div class="fz-tier-box {{ $skaNow === 'kurang baik' ? 'active' : '' }}">
                <strong>Kurang Baik</strong>
                <span>30–54,9</span>
            </div>
            <div class="fz-tier-box {{ $skaNow === 'baik' ? 'active' : '' }}">
                <strong>Baik</strong>
                <span>55–81,9</span>
            </div>
            <div class="fz-tier-box {{ $skaNow === 'sangat baik' ? 'active' : '' }}">
                <strong>Sangat Baik</strong>
                <span>&ge; 82</span>
            </div>
        </div>
    </section>
</div>

{{-- 4. TAHAP 3 — ATURAN FUZZY AKTIF (BASIS R1–R54 KUALITAS & A1–A14 KONTROL) --}}
<section class="fz-section-card" style="margin-top:22px;">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">TAHAP 3</span>
            <h2>Aturan Fuzzy Aktif (Basis R1–R54 Kualitas &amp; A1–A14 Kontrol)</h2>
            <p>Aturan dengan kekuatan penyulutan (&alpha;-predikat &gt; 0) pada siklus inferensi terakhir.</p>
        </div>
        <span class="fz-count-pill">{{ count($aturanAktif) }} aturan menyulut</span>
    </div>

    <div class="table-wrap" style="margin-top:14px;">
        <table class="fz-rules-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Kelompok Basis</th>
                    <th>Anteseden (IF)</th>
                    <th>&alpha;-Predikat</th>
                    <th>Konsekuen (THEN)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($aturanAktif as $r)
                    <tr>
                        <td><span class="fz-rule-badge">{{ $r['id'] }}</span></td>
                        <td class="fz-td-group">{{ $r['kelompok'] }}</td>
                        <td class="fz-td-ant">{{ $r['anteseden'] }}</td>
                        <td><strong>{{ number_format((float) $r['alpha'], 2, ',', '.') }}</strong></td>
                        <td>{{ $r['konsekuen'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align:center; color:#64748b; padding:18px;">Tidak ada aturan aktif pada siklus ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

{{-- 5. PROTEKSI HARDWARE — SAFETY INTERLOCK AKTUATOR 12V DC (ATURAN A4, A5, A8, A10, A13) --}}
<section class="fz-section-card">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">PROTEKSI HARDWARE</span>
            <h2>Safety Interlock Aktuator 12V DC (Aturan A4, A5, A8, A10, A13)</h2>
            <p>Batasan proteksi mekanis dan biologis yang dikunci pada firmware ESP32 &amp; server Laravel.</p>
        </div>
        <a href="{{ route('kontrol-aktuator', ['device' => $unitCode]) }}" class="fz-btn-outline-green">
            <i class="bi bi-sliders"></i>
            <span>Buka Kontrol Aktuator</span>
        </a>
    </div>

    <div class="fz-interlock-grid">
        @foreach ($safetyInterlocks as $il)
            <article class="fz-interlock-card">
                <div class="fz-il-top">
                    <span class="fz-il-code">{{ $il['kode'] }}</span>
                    <h4>{{ $il['judul'] }}</h4>
                </div>
                <p class="fz-il-cond">{{ $il['kondisi'] }}</p>
                <div class="fz-il-action">
                    <i class="bi bi-shield-check"></i>
                    <span>{{ $il['aksi'] }}</span>
                </div>
            </article>
        @endforeach
    </div>
</section>

@endsection

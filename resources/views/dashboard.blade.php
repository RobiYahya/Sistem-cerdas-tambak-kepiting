@extends('layouts.app')

@section('title', $selectedDevice ? 'Dashboard Wadah' : 'Manajemen Perangkat Wadah')

@section('content')

<style>
    /* =========================================================================
       RESPONSIVE MOBILE FIXES (Mencegah Overflow & Konten Keluar Batas)
       ========================================================================= */
    .simulasi-form-grid {
        display: grid;
        grid-template-columns: 1fr 1fr;
        gap: 12px;
    }

    /* Pastikan Chart.js dan elemen flex/grid tidak mendorong lebar layar */
    .dashboard-split-row > *,
    .wadah-cards-grid > *,
    .wadah-stats-grid > *,
    .csp-grid > *,
    .dsh-left,
    .dsh-right,
    .dsh-title-group,
    .aba-left,
    .aba-content,
    .cawi-info {
        min-width: 0;
    }

    .cct-canvas-wrap {
        position: relative;
        width: 100%;
        max-width: 100%;
        overflow: hidden;
    }

    @media (max-width: 992px) {
        .dashboard-split-row {
            display: grid !important;
            grid-template-columns: minmax(0, 1fr) !important;
            gap: 16px !important;
        }

        .wadah-cards-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
        }
    }

    @media (max-width: 768px) {
        /* 1. Sub-Header Detail Wadah */
        .device-subcard-header {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 14px !important;
            padding: 16px !important;
        }

        .dsh-left {
            align-items: flex-start !important;
            gap: 12px !important;
        }

        .dsh-main-title {
            font-size: 18px !important;
            line-height: 1.3 !important;
            word-break: break-word;
        }

        .dsh-meta-row {
            flex-wrap: wrap !important;
            gap: 6px !important;
        }

        .dsh-right {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 10px !important;
            width: 100% !important;
        }

        .dsh-tabs {
            display: flex !important;
            flex-wrap: wrap !important;
            gap: 6px !important;
            width: 100% !important;
        }

        .dsh-tab {
            flex: 1 1 auto !important;
            text-align: center !important;
            justify-content: center !important;
            font-size: 12.5px !important;
            padding: 8px 10px !important;
            white-space: nowrap;
        }

        .device-subcard-header .wadah-status-pill {
            align-self: flex-start !important;
        }

        /* 2. Banner Peringatan Kontekstual */
        .alert-banner-amber {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 12px !important;
            padding: 14px !important;
        }

        .aba-left {
            align-items: flex-start !important;
        }

        .aba-btn {
            width: 100% !important;
            text-align: center !important;
            justify-content: center !important;
            box-sizing: border-box !important;
        }

        /* 3. Card Status Kualitas Air (Forest Green) */
        .card-status-forest {
            padding: 18px 16px !important;
        }

        .csf-head {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 10px !important;
        }

        .csf-center {
            flex-wrap: wrap !important;
            gap: 16px !important;
            justify-content: space-between !important;
        }

        .csf-val-big {
            font-size: 36px !important;
        }

        .csf-subcards {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 10px !important;
        }

        /* 4. Enam Parameter Kualitas Air */
        .card-six-parameters {
            padding: 16px !important;
        }

        .csp-head {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 10px !important;
        }

        .csp-grid {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 10px !important;
        }

        .csp-item-card {
            padding: 12px !important;
        }

        /* 5. Grafik Tren Telemetri & Filter Tabs */
        .card-chart-telemetri,
        .card-aktuator-wadah {
            padding: 16px !important;
            overflow: hidden !important;
        }

        .cct-head {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 12px !important;
        }

        .cct-filter-tabs {
            display: flex !important;
            flex-wrap: wrap !important;
            gap: 6px !important;
            width: 100% !important;
        }

        .cct-filter-btn {
            padding: 6px 10px !important;
            font-size: 12px !important;
            flex: 0 1 auto !important;
        }

        .cct-legend-grid {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 8px !important;
        }

        /* 6. Status Aktuator Wadah */
        .caw-item {
            gap: 10px !important;
        }

        .cawi-info strong,
        .cawi-info span {
            word-break: break-word;
        }

        .btn-open-panel-aktuator {
            width: 100% !important;
            box-sizing: border-box !important;
            text-align: center !important;
            white-space: normal !important;
            line-height: 1.4 !important;
            padding: 12px 14px !important;
        }

        /* 7. Mode Daftar Multi-Unit (Perangkat Saya / Manajemen Wadah) */
        .wadah-head-bar {
            flex-direction: column !important;
            align-items: flex-start !important;
            gap: 12px !important;
        }

        .wadah-main-title {
            font-size: 20px !important;
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            gap: 8px !important;
        }

        .wadah-head-actions {
            width: 100% !important;
            justify-content: space-between !important;
        }

        .wadah-hero-card {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 14px !important;
            padding: 18px 16px !important;
        }

        .wadah-hero-card h3 {
            display: flex !important;
            flex-wrap: wrap !important;
            align-items: center !important;
            gap: 8px !important;
            font-size: 17px !important;
        }

        .btn-add-device-hero {
            width: 100% !important;
            justify-content: center !important;
            box-sizing: border-box !important;
        }

        .wadah-stats-grid {
            display: grid !important;
            grid-template-columns: repeat(2, minmax(0, 1fr)) !important;
            gap: 10px !important;
        }

        .wstat-card {
            padding: 14px !important;
        }

        .wstat-num {
            font-size: 22px !important;
        }

        .wadah-toolbar {
            flex-direction: column !important;
            align-items: stretch !important;
            gap: 10px !important;
        }

        .wadah-search-box {
            width: 100% !important;
            max-width: 100% !important;
            box-sizing: border-box !important;
        }

        .wadah-cards-grid {
            display: grid !important;
            grid-template-columns: minmax(0, 1fr) !important;
            gap: 14px !important;
        }

        .wadah-card {
            padding: 16px !important;
            overflow: hidden !important;
        }

        .wit-row {
            flex-wrap: wrap !important;
            gap: 4px !important;
        }

        .wit-mono {
            word-break: break-all !important;
        }

        .wadah-card-footer {
            flex-wrap: wrap !important;
            gap: 8px !important;
        }

        .wadah-card-footer .btn-info-node,
        .wadah-card-footer .btn-pantau-wadah {
            flex: 1 1 auto !important;
            justify-content: center !important;
            text-align: center !important;
        }

        /* 8. Modal Responsif */
        .ka-modal-backdrop {
            padding: 14px !important;
            box-sizing: border-box !important;
        }

        .ka-modal,
        .ka-modal-form {
            width: 100% !important;
            max-width: 100% !important;
            max-height: 90vh !important;
            overflow-y: auto !important;
            padding: 18px 16px !important;
            box-sizing: border-box !important;
        }

        .simulasi-form-grid {
            grid-template-columns: 1fr !important;
            gap: 10px !important;
        }

        .ka-modal-actions {
            flex-direction: column-reverse !important;
            gap: 8px !important;
        }

        .ka-modal-actions button {
            width: 100% !important;
            justify-content: center !important;
        }
    }

    @media (max-width: 400px) {
        .wadah-stats-grid,
        .csp-grid,
        .csf-subcards,
        .cct-legend-grid {
            grid-template-columns: minmax(0, 1fr) !important;
        }

        .wadah-card-footer {
            flex-direction: column !important;
        }

        .wadah-card-footer .btn-info-node,
        .wadah-card-footer .btn-pantau-wadah {
            width: 100% !important;
            box-sizing: border-box !important;
        }
    }
</style>

@if ($selectedDevice)
    {{-- =========================================================================
         MODE DETAIL WADAH (SESUAI FIGMA FRAME: dashboard 1:456)
         ========================================================================= --}}
    @include('partials.wadah-page-header', [
        'breadcrumbCurrent' => 'Dashboard Wadah',
        'pageTitle'         => 'Dashboard Wadah',
        'pageSubtitle'      => "Pemantauan telemetri real-time 6 parameter dan status kesehatan kepiting pada {$selectedDevice['nama']}.",
        'switchRoute'       => 'dashboard',
    ])

    {{-- A. Sub-Header Kartu Wadah --}}
    <section class="device-subcard-header">
        <div class="dsh-left">
            <a href="{{ route('dashboard') }}" class="btn-circle-back" title="Kembali ke Daftar Perangkat">
                <i class="bi bi-arrow-left"></i>
            </a>
            <div class="dsh-title-group">
                <div class="dsh-top-meta">
                    <span class="wadah-id-chip">{{ $selectedDevice['id'] }}</span>
                    <span class="dsh-type-text">&bull; {{ $selectedDevice['tipe'] ?? 'Bioreaktor Mini 20L' }}</span>
                </div>
                <h2 class="dsh-main-title">Dashboard {{ $selectedDevice['nama'] }}</h2>
                <div class="dsh-meta-row">
                    <span class="dsh-meta-item"><i class="bi bi-geo-alt"></i> {{ $selectedDevice['lokasi'] }}</span>
                    <span class="dsh-meta-sep">&bull;</span>
                    <span class="dsh-meta-item">Petambak: <strong>{{ $selectedDevice['petambak'] }}</strong></span>
                </div>
                <div class="dsh-meta-row" style="margin-top:4px;">
                    <span class="dsh-meta-item">Populasi: <strong>{{ $selectedDevice['populasi'] }}</strong></span>
                </div>
            </div>
        </div>

        <div class="dsh-right">
            <div class="dsh-tabs">
                <button type="button" class="dsh-tab active">Telemetri Real-Time</button>
                <button type="button" class="dsh-tab btn-trigger-simulasi" title="Uji / Simulasikan Input Sensor Baru">
                    <i class="bi bi-sliders2"></i> Simulasi Sensor
                </button>
                <button type="button" class="dsh-tab btn-trigger-info-node"
                        data-id="{{ $selectedDevice['id'] }}"
                        data-nama="{{ $selectedDevice['nama'] }}"
                        data-lokasi="{{ $selectedDevice['lokasi'] }}"
                        data-token="{{ $selectedDevice['token'] }}"
                        data-status="{{ $selectedDevice['status'] }}"
                        data-last="{{ $selectedDevice['last_seen'] }}">
                    Informasi Perangkat
                </button>
            </div>
            <span class="wadah-status-pill {{ $selectedDevice['status'] === 'online' ? 'online' : 'offline' }}">
                <i class="dot"></i> {{ strtoupper($selectedDevice['status']) }}
            </span>
        </div>
    </section>

    {{-- B. Banner Peringatan Kontekstual (Aturan A8 / DO / pH) --}}
    @if ($activeWarning)
        <section class="alert-banner-amber">
            <div class="aba-left">
                <div class="aba-icon"><i class="bi bi-shield-exclamation"></i></div>
                <div class="aba-content">
                    <strong>{{ $activeWarning['judul'] }}</strong>
                    <p>{{ $activeWarning['pesan'] }}</p>
                </div>
            </div>
            <a href="{{ route('notifikasi-wadah', ['device' => $selectedDevice['id']]) }}" class="aba-btn">Lihat Peringatan</a>
        </section>
    @endif

    {{-- C. Status Kualitas Air (Forest Green Hero Card Sesuai Figma) --}}
    <section class="card-status-forest">
        <div class="csf-head">
            <div>
                <h2>Status Kualitas Air</h2>
                <p>Indeks kualitas air berdasarkan data terbaru.</p>
            </div>
            <span class="csf-badge-white"><i class="dot"></i> {{ $kualitas['status'] }}</span>
        </div>

        <div class="csf-center">
            <div class="csf-left-val">
                <span class="csf-val-lbl">Nilai indeks</span>
                <strong class="csf-val-big">{{ number_format($kualitas['indeks'], 1, ',', '.') }}</strong>
            </div>

            <div class="csf-gauge">
                <svg viewBox="0 0 120 120" width="110" height="110" xmlns="http://www.w3.org/2000/svg">
                    <circle cx="60" cy="60" r="48" fill="none"
                        stroke="rgba(255,255,255,0.18)" stroke-width="12"/>
                    <circle cx="60" cy="60" r="48" fill="none"
                        stroke="#ccf832" stroke-width="12" stroke-linecap="round"
                        stroke-dasharray="{{ round(2 * 3.14159 * 48 * $kualitas['indeks'] / 100, 2) }} {{ round(2 * 3.14159 * 48, 2) }}"
                        transform="rotate(-90 60 60)"/>
                </svg>
                <div class="csf-gauge-text">
                    <strong>{{ number_format($kualitas['indeks'], 1, ',', '.') }}</strong>
                    <span>Indeks Kualitas</span>
                </div>
            </div>
        </div>

        <div class="csf-subcards">
            @foreach ($kualitas['sub'] as $sub)
                <div class="csf-subcard">
                    <span class="csfs-lbl">{{ $sub['label'] }}</span>
                    <strong class="csfs-val">{{ $sub['nilai'] }}%</strong>
                </div>
            @endforeach
        </div>
    </section>

    {{-- D. Enam Parameter Kualitas Air Wadah --}}
    <section class="card-six-parameters">
        <div class="csp-head">
            <div>
                <h3>Enam Parameter Kualitas Air Wadah</h3>
                <p>Nilai masukan dan hasil fuzzifikasi untuk probe sensor pada {{ $selectedDevice['nama'] }}.</p>
            </div>
            <a href="{{ route('inferensi-fuzzy', ['device' => $selectedDevice['id']]) }}" class="csp-link-fuzzy">
                <span>Telusuri Fuzzifikasi</span>
                <i class="bi bi-arrow-up-right"></i>
            </a>
        </div>

        <div class="csp-grid">
            @foreach ($sixParameters as $param)
                <div class="csp-item-card">
                    <span class="csp-param-name">{{ $param['label'] }}</span>
                    <div class="csp-param-val">
                        <strong>{{ $param['nilai'] }}</strong>
                        @if ($param['satuan'])
                            <small>{{ $param['satuan'] }}</small>
                        @endif
                    </div>
                    <span class="csp-param-fuzzy">{{ $param['fuzzy'] }}</span>
                </div>
            @endforeach
        </div>
    </section>

    {{-- E. Split Grid: Grafik Tren Telemetri 6 Parameter & Status Aktuator Wadah --}}
    <div class="dashboard-split-row">
        <section class="card-chart-telemetri">
            <div class="cct-head">
                <div>
                    <h3>Grafik Tren Telemetri Kualitas Air</h3>
                    <p>Fluktuasi 24 jam terakhir pada {{ $selectedDevice['nama'] }}</p>
                </div>
                <div class="cct-filter-tabs" id="chartFilterTabs">
                    <button type="button" class="cct-filter-btn active" data-filter="all">Semua</button>
                    <button type="button" class="cct-filter-btn" data-filter="ph">pH</button>
                    <button type="button" class="cct-filter-btn" data-filter="do">DO</button>
                    <button type="button" class="cct-filter-btn" data-filter="salinitas">Salinitas</button>
                    <button type="button" class="cct-filter-btn" data-filter="suhu">Suhu</button>
                    <button type="button" class="cct-filter-btn" data-filter="kekeruhan">Kekeruhan</button>
                    <button type="button" class="cct-filter-btn" data-filter="level">Level Air</button>
                </div>
            </div>

            <div class="cct-canvas-wrap">
                <canvas id="chartTrenTelemetri" height="245"></canvas>
            </div>

            <div class="cct-legend-grid">
                @foreach ($telemetriTrend['datasets'] as $ds)
                    <div class="cct-legend-item" style="color: {{ $ds['borderColor'] }};">
                        <span class="cct-legend-line" style="background: {{ $ds['borderColor'] }};"></span>
                        <span>{{ $ds['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="card-aktuator-wadah">
            <div class="caw-head">
                <div>
                    <h3>Status Aktuator Wadah</h3>
                    <p>Kendali perangkat terpasang pada {{ $selectedDevice['id'] }}</p>
                </div>
                <span class="caw-icon-bolt"><i class="bi bi-lightning-charge-fill"></i></span>
            </div>

            <div class="caw-list">
                @foreach ($aktuators as $akt)
                    <div class="caw-item">
                        <div class="cawi-info">
                            <strong>{{ $akt['nama'] }}</strong>
                            <span>{{ $akt['sub'] }}</span>
                        </div>
                        <span class="badge-akt-{{ strtolower($akt['state']) }}">{{ $akt['state'] }}</span>
                    </div>
                @endforeach
            </div>

            <a href="{{ route('kontrol-aktuator', ['device' => $selectedDevice['id']]) }}" class="btn-open-panel-aktuator">
                <span>Buka Panel Kontrol 4 Aktuator &amp; Otomasi</span>
            </a>
        </section>
    </div>

    {{-- Modal Simulasi Telemetri untuk Demo Pengujian Skenario Fuzzy --}}
    <div class="ka-modal-backdrop" id="modalSimulasiTelemetri" aria-hidden="true">
        <div class="ka-modal ka-modal-form" style="max-width: 520px; width: 100%; text-align: left;" role="dialog" aria-modal="true">
            <h3 style="margin-bottom: 4px;">Simulasi Akuisisi Sensor ({{ $selectedDevice['id'] }})</h3>
            <p style="margin-bottom: 16px; font-size: 13px; color: var(--muted); word-break: break-word;">Kirim pembacaan 6 sensor ke topik <code>crab/{{ $selectedDevice['id'] }}/telemetry</code> dan jalankan mesin Fuzzy Mamdani 54+14 aturan.</p>

            <form method="POST" action="{{ route('iot.simulasi', ['kodeUnit' => $selectedDevice['id']]) }}">
                @csrf
                <div class="simulasi-form-grid">
                    <div class="modal-form-group">
                        <label>pH Air (5–11)</label>
                        <input type="number" step="0.01" min="5" max="11" name="ph" class="modal-form-input" value="{{ $selectedDevice['ph_raw'] }}" required>
                    </div>
                    <div class="modal-form-group">
                        <label>Salinitas (0–40 ppt)</label>
                        <input type="number" step="0.1" min="0" max="40" name="salinitas" class="modal-form-input" value="{{ $selectedDevice['sal_raw'] }}" required>
                    </div>
                    <div class="modal-form-group">
                        <label>Oksigen Terlarut / DO (0–12 mg/L)</label>
                        <input type="number" step="0.01" min="0" max="12" name="do" class="modal-form-input" value="{{ $selectedDevice['do_raw'] }}" required>
                    </div>
                    <div class="modal-form-group">
                        <label>Suhu Air (20–40 °C)</label>
                        <input type="number" step="0.1" min="20" max="40" name="suhu" class="modal-form-input" value="{{ $selectedDevice['suhu_raw'] }}" required>
                    </div>
                    <div class="modal-form-group">
                        <label>Kekeruhan (0–300 NTU)</label>
                        <input type="number" step="1" min="0" max="300" name="kekeruhan" class="modal-form-input" value="{{ $selectedDevice['ntu_raw'] }}" required>
                    </div>
                    <div class="modal-form-group">
                        <label>Level Air (0–100 %)</label>
                        <input type="number" step="1" min="0" max="100" name="level_air" class="modal-form-input" value="{{ $selectedDevice['level_raw'] }}" required>
                    </div>
                </div>
                <div class="ka-modal-actions" style="margin-top: 18px;">
                    <button type="button" class="ka-btn-cancel" id="btnTutupSimulasi">Batal</button>
                    <button type="submit" class="ka-btn-confirm">Kirim &amp; Evaluasi Fuzzy</button>
                </div>
            </form>
        </div>
    </div>

@else
    {{-- =========================================================================
         MODE DAFTAR MULTI-UNIT (SESUAI FIGMA FRAME: Tambah perangkat 1:804)
         ========================================================================= --}}
    <header class="page-head">
        <div class="wadah-breadcrumb">Perangkat Saya</div>
        <div class="page-head-bar wadah-head-bar">
            <div>
                <h1 class="wadah-main-title">
                    @if ($isTeknisi)
                        <span>Manajemen Perangkat Wadah</span>
                        <span class="badge-role-pill">TEKNISI</span>
                    @else
                        <span>Perangkat Saya</span>
                        <span class="badge-role-pill">NELAYAN</span>
                    @endif
                </h1>
                <p>
                    @if ($isTeknisi)
                        Daftar seluruh unit jerigen dan wadah budidaya tambak. Dukungan multi-wadah dan pendaftaran node baru.
                    @else
                        Daftar wadah jerigen bioreaktor 20 liter kepiting bakau (Scylla serrata) binaan Anda. Pilih wadah untuk mulai memantau.
                    @endif
                </p>
            </div>
            <div class="wadah-head-actions">
                <button type="button" class="btn-notif-bell" title="Notifikasi Alert ({{ $unreadNotifCount }} Belum Dikonfirmasi)">
                    <i class="bi bi-bell"></i>
                    @if ($unreadNotifCount > 0)
                        <span class="notif-badge-dot">{{ $unreadNotifCount }}</span>
                    @endif
                </button>
                <span class="pill-counter-box">
                    {{ $totalDevices }} Wadah Terdaftar
                </span>
            </div>
        </div>
    </header>

    @if ($totalDevices === 0)
        <section class="card-empty-device">
            @include('partials.crab-onboarding')
            <h3>Belum ada perangkat bioreaktor kepiting</h3>
            <p>Tambahkan perangkat untuk memantau enam parameter air laut: pH, oksigen terlarut, suhu air, level air, salinitas, dan kekeruhan.</p>
            @if ($isTeknisi)
                <button type="button" class="btn-primary-lime btn-trigger-tambah">
                    <i class="bi bi-plus-lg"></i>
                    <span>Tambahkan perangkat pertama</span>
                </button>
            @endif
        </section>
    @else
        {{-- Hero Card Manajemen Perangkat Wadah Tambak --}}
        <section class="wadah-hero-card">
            <div class="whc-content">
                <h3>
                    @if ($isTeknisi)
                        <span>Manajemen Perangkat Wadah Tambak</span>
                        <span class="badge-role-lime">TEKNISI</span>
                    @else
                        <span>Perangkat Saya (Wadah Budidaya)</span>
                        <span class="badge-role-lime">NELAYAN</span>
                    @endif
                </h3>
                <p>
                    Pantau status koneksi telemetri dan konfigurasi seluruh unit node budidaya kepiting bakau (Scylla serrata) skala jerigen bioreaktor 20L.
                </p>
            </div>
            @if ($isTeknisi)
                <button type="button" class="btn-add-device-hero btn-trigger-tambah" title="Daftarkan Node Perangkat Baru">
                    <i class="bi bi-plus-lg"></i>
                    <span>Tambah Perangkat Baru</span>
                </button>
            @endif
        </section>

        {{-- 4 Metric Summary Cards --}}
        <section class="wadah-stats-grid">
            <div class="wstat-card">
                <span class="wstat-label">Total Wadah Budidaya</span>
                <div class="wstat-value-row">
                    <strong class="wstat-num">{{ $totalDevices }}</strong>
                    <span class="wstat-unit">Unit</span>
                </div>
                <span class="wstat-sub">Node telemetri terpasang</span>
            </div>

            <div class="wstat-card">
                <span class="wstat-label">Kondisi Air Optimal</span>
                <div class="wstat-value-row">
                    <strong class="wstat-num text-green">{{ $optimalCount }}</strong>
                    <span class="wstat-unit">Wadah</span>
                </div>
                <span class="wstat-sub text-green">Skor kualitas &ge; 70 (Aman)</span>
            </div>

            <div class="wstat-card">
                <span class="wstat-label">Perlu Perhatian</span>
                <div class="wstat-value-row">
                    <strong class="wstat-num {{ $warningCount > 0 ? 'text-amber' : '' }}">{{ $warningCount }}</strong>
                    <span class="wstat-unit">Wadah</span>
                </div>
                <span class="wstat-sub {{ $warningCount > 0 ? 'text-amber' : '' }}">
                    {{ $warningCount > 0 ? 'Butuh inspeksi sirkulasi/suhu' : 'Semua parameter normal' }}
                </span>
            </div>

            <div class="wstat-card">
                <span class="wstat-label">Rata-Rata Kualitas Klaster</span>
                <div class="wstat-value-row">
                    <strong class="wstat-num">{{ $avgQuality }}</strong>
                    <span class="wstat-unit">/ 100</span>
                </div>
                <span class="wstat-sub">Indeks gabungan klaster</span>
            </div>
        </section>

        {{-- Toolbar Pencarian --}}
        <div class="wadah-toolbar">
            <div class="wadah-search-box">
                <i class="bi bi-search"></i>
                <input type="text" id="deviceSearchInput" class="wadah-search-input" placeholder="Cari ID, nama wadah, atau lokasi...">
            </div>
            <div class="wadah-count-info">
                Menampilkan <span id="displayedCount">{{ $totalDevices }}</span> dari {{ $totalDevices }} unit wadah
            </div>
        </div>

        {{-- Grid Kartu Wadah (3 Kolom Desktop Sesuai Figma) --}}
        <div class="wadah-cards-grid" id="devicesGrid">
            @foreach ($devices as $index => $dev)
                @php
                    $indeksFloat = (float) ($dev['indeks'] ?? 0);
                    $indeksFmt = number_format($indeksFloat, 1, ',', '.');
                    $kualitasUpper = strtoupper($dev['kualitas'] ?? 'BAIK');
                    $badgeColorClass = match ($kualitasUpper) {
                        'SANGAT BAIK' => 'status-pill-green',
                        'BAIK'        => 'status-pill-cyan',
                        'KURANG BAIK' => 'status-pill-amber',
                        'BURUK'       => 'status-pill-red',
                        default       => 'status-pill-cyan',
                    };
                @endphp
                <article class="wadah-card device-list-item"
                         data-name="{{ strtolower($dev['nama'] . ' ' . $dev['lokasi']) }}"
                         data-id="{{ strtolower($dev['id']) }}"
                         data-status="{{ $dev['status'] }}"
                         data-index="{{ $index }}">

                    <div class="wadah-card-top">
                        <span class="wadah-id-chip">{{ $dev['id'] }}</span>
                        <span class="wadah-status-pill {{ $dev['status'] === 'online' ? 'online' : 'offline' }}">
                            <i class="dot"></i> {{ strtoupper($dev['status']) }}
                        </span>
                    </div>

                    <h3 class="wadah-card-title">{{ $dev['nama'] }}</h3>
                    <div class="wadah-card-loc">
                        <i class="bi bi-geo-alt"></i>
                        <span>{{ $dev['lokasi'] }}</span>
                    </div>

                    <div class="wadah-quality-box">
                        <div class="wq-left">
                            <span class="wq-label">Status Kualitas Air</span>
                            <strong class="wq-score">{{ $indeksFmt }}</strong>
                        </div>
                        <div class="wq-right">
                            <span class="wq-status-badge {{ $badgeColorClass }}">
                                {{ $kualitasUpper }}
                            </span>
                        </div>
                    </div>

                    <div class="wadah-info-table">
                        <div class="wit-row">
                            <span class="wit-label">Pembaruan Terakhir:</span>
                            <code class="wit-mono">{{ $dev['last_seen'] }}</code>
                        </div>
                    </div>

                    <div class="wadah-card-footer">
                        <button type="button" class="btn-info-node btn-trigger-info-node"
                                data-id="{{ $dev['id'] }}"
                                data-nama="{{ $dev['nama'] }}"
                                data-lokasi="{{ $dev['lokasi'] }}"
                                data-token="{{ $dev['token'] }}"
                                data-status="{{ $dev['status'] }}"
                                data-last="{{ $dev['last_seen'] }}"
                                title="Informasi & Kredensial Node">
                            <i class="bi bi-info-circle"></i>
                            <span>Info Node</span>
                        </button>

                        <a href="{{ route('dashboard', ['device' => $dev['id']]) }}" class="btn-pantau-wadah" title="Buka Monitoring Wadah Ini">
                            <span>Pantau Wadah Ini</span>
                            <i class="bi bi-arrow-right"></i>
                        </a>
                    </div>
                </article>
            @endforeach
        </div>

        <div id="noDevicesFound" style="display: none; background: #ffffff; border: 1px dashed var(--line); border-radius: 18px; padding: 48px 24px; text-align: center; margin-top: 14px;">
            <i class="bi bi-search" style="font-size: 32px; color: #94a3b8; display: block; margin-bottom: 12px;"></i>
            <h4 style="font-size: 16px; font-weight: 700; color: var(--ink); margin-bottom: 6px;">Wadah tidak ditemukan</h4>
            <p style="font-size: 13.5px; color: var(--muted);">Tidak ada wadah budidaya yang cocok dengan kata kunci pencarian.</p>
        </div>
    @endif
@endif

@include('partials.modal-tambah-perangkat')
@include('partials.modal-edit-perangkat')
@include('partials.modal-hapus-perangkat')
@include('partials.modal-info-node')

@endsection

@push('scripts')
@if ($selectedDevice)
<script>
    window.TELEMETRI_TREND = @json($telemetriTrend);
</script>
<script src="{{ asset('js/dashboard.js') }}?v={{ @filemtime(public_path('js/dashboard.js')) ?: time() }}"></script>
@endif
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modalTambah = document.getElementById('modalTambahPerangkat');
    const modalSimulasi = document.getElementById('modalSimulasiTelemetri');
    const modalEdit = document.getElementById('modalEditPerangkat');
    const modalHapus = document.getElementById('modalHapusPerangkat');
    const modalInfoNode = document.getElementById('modalInfoNode');

    document.querySelectorAll('.btn-trigger-tambah').forEach(btn => {
        btn.addEventListener('click', () => {
            if (modalTambah) modalTambah.classList.add('ka-modal-open');
        });
    });
    document.getElementById('btnTutupModal')?.addEventListener('click', () => modalTambah?.classList.remove('ka-modal-open'));

    document.querySelectorAll('.btn-trigger-simulasi').forEach(btn => {
        btn.addEventListener('click', () => modalSimulasi?.classList.add('ka-modal-open'));
    });
    document.getElementById('btnTutupSimulasi')?.addEventListener('click', () => modalSimulasi?.classList.remove('ka-modal-open'));

    const formEdit = document.getElementById('formEditPerangkat');
    const inputEditNama = document.getElementById('editNamaPerangkat');
    const inputEditLokasi = document.getElementById('editLokasiPerangkat');
    document.querySelectorAll('.btn-edit-device').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            if (formEdit) formEdit.action = '/perangkat/update/' + encodeURIComponent(id);
            if (inputEditNama) inputEditNama.value = this.getAttribute('data-nama') || '';
            if (inputEditLokasi) inputEditLokasi.value = this.getAttribute('data-lokasi') || '';
            modalInfoNode?.classList.remove('ka-modal-open');
            modalEdit?.classList.add('ka-modal-open');
        });
    });
    document.getElementById('btnBatalEdit')?.addEventListener('click', () => modalEdit?.classList.remove('ka-modal-open'));

    const formHapus = document.getElementById('formHapusPerangkat');
    const labelHapusNama = document.getElementById('hapusNamaPerangkat');
    document.querySelectorAll('.btn-delete-device').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id');
            const nama = this.getAttribute('data-nama');
            if (formHapus) formHapus.action = '/perangkat/delete/' + encodeURIComponent(id);
            if (labelHapusNama) labelHapusNama.textContent = nama + ' (' + id + ')';
            modalInfoNode?.classList.remove('ka-modal-open');
            modalHapus?.classList.add('ka-modal-open');
        });
    });
    document.getElementById('btnBatalHapus')?.addEventListener('click', () => modalHapus?.classList.remove('ka-modal-open'));

    document.querySelectorAll('.btn-trigger-info-node').forEach(btn => {
        btn.addEventListener('click', function () {
            const id = this.getAttribute('data-id') || '-';
            const nama = this.getAttribute('data-nama') || '-';
            const lokasi = this.getAttribute('data-lokasi') || '-';
            const token = this.getAttribute('data-token') || '-';
            const status = this.getAttribute('data-status') || 'online';

            document.getElementById('infoNodeTitle') && (document.getElementById('infoNodeTitle').textContent = nama);
            document.getElementById('infoNodeId') && (document.getElementById('infoNodeId').textContent = id);
            document.getElementById('infoNodeLokasi') && (document.getElementById('infoNodeLokasi').textContent = lokasi);
            const stEl = document.getElementById('infoNodeStatus');
            if (stEl) {
                const isOnline = status.toLowerCase() === 'online';
                stEl.textContent = isOnline ? 'ONLINE (MQTT TLS)' : 'OFFLINE';
                stEl.style.color = isOnline ? '#16a34a' : '#64748b';
            }
            document.getElementById('infoNodeToken') && (document.getElementById('infoNodeToken').textContent = token);
            const copyBtn = document.getElementById('btnCopyInfoToken');
            if (copyBtn) {
                copyBtn.setAttribute('data-token', token);
                copyBtn.onclick = function () {
                    navigator.clipboard?.writeText(token);
                    copyBtn.textContent = 'Tersalin!';
                    setTimeout(() => copyBtn.textContent = 'Salin', 1500);
                };
            }
            const bEdit = document.getElementById('btnInfoEdit');
            if (bEdit) {
                bEdit.setAttribute('data-id', id);
                bEdit.setAttribute('data-nama', nama);
                bEdit.setAttribute('data-lokasi', lokasi);
            }
            const bDel = document.getElementById('btnInfoDelete');
            if (bDel) {
                bDel.setAttribute('data-id', id);
                bDel.setAttribute('data-nama', nama);
            }
            modalInfoNode?.classList.add('ka-modal-open');
        });
    });
    document.getElementById('btnTutupInfoNode')?.addEventListener('click', () => modalInfoNode?.classList.remove('ka-modal-open'));

    [modalTambah, modalSimulasi, modalEdit, modalHapus, modalInfoNode].forEach(m => {
        m?.addEventListener('click', e => { if (e.target === m) m.classList.remove('ka-modal-open'); });
    });

    const searchInput = document.getElementById('deviceSearchInput');
    const cards = document.querySelectorAll('.device-list-item');
    const noFound = document.getElementById('noDevicesFound');
    const displayedCount = document.getElementById('displayedCount');

    searchInput?.addEventListener('input', function () {
        const q = this.value.trim().toLowerCase();
        let count = 0;
        cards.forEach(c => {
            const match = !q || (c.dataset.name || '').includes(q) || (c.dataset.id || '').includes(q);
            c.style.display = match ? '' : 'none';
            if (match) count++;
        });
        if (displayedCount) displayedCount.textContent = count;
        if (noFound) noFound.style.display = (count === 0 && cards.length > 0) ? 'block' : 'none';
    });
});
</script>
@endpush
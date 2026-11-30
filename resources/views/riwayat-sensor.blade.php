@extends('layouts.app')

@section('title', 'Riwayat dan Laporan')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? 'AQ-BOX-A1';
    $unitName = $selectedDevice['nama'] ?? 'Unit 01 — Jerigen Bioreaktor 20L A1';
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Riwayat dan Laporan',
    'pageTitle'         => 'Riwayat dan Laporan',
    'pageSubtitle'      => "Log data telemetri historis {$unitName} dengan filter rentang waktu, ekspor CSV, dan unduh laporan berkala.",
    'switchRoute'       => 'riwayat-sensor',
])

{{-- 1. TOOLBAR RENTANG WAKTU GRAFIK --}}
<section class="riwayat-subcard-header">
    <div class="rsh-left">
        <h2 class="rsh-title">Riwayat dan Laporan Kualitas Air</h2>
        <p class="rsh-device">Wadah Terpilih: <strong>{{ $unitName }}</strong> <code>({{ $unitCode }})</code></p>
    </div>

    <div class="rsh-actions">
        <div class="rsh-range-pills" id="timeRangeFilter">
            <button type="button" class="rsh-pill" data-range="1h">1 Jam</button>
            <button type="button" class="rsh-pill active" data-range="24h">24 Jam</button>
            <button type="button" class="rsh-pill" data-range="7d">7 Hari</button>
            <button type="button" class="rsh-pill" data-range="30d">30 Hari</button>
        </div>
    </div>
</section>

{{-- 2. GRAFIK DINAMIKA 6 PARAMETER AIR (SESUAI FIGMA 1:290) --}}
<section class="riwayat-chart-card">
    <div class="rcc-head">
        <div class="rcc-info">
            <h3 class="rcc-title" id="rccTitle">Dinamika Parameter Air (24 Jam Terakhir)</h3>
            <p class="rcc-subtitle">Grafik fluktuasi multi-parameter pada {{ $unitName }}</p>
        </div>

        <div class="rcc-legend">
            <span class="rcc-legend-item"><i class="legend-dot" style="background:#22c55e;"></i> pH</span>
            <span class="rcc-legend-item"><i class="legend-dot" style="background:#0284c7;"></i> DO (mg/L)</span>
            <span class="rcc-legend-item"><i class="legend-dot" style="background:#ea580c;"></i> Suhu (°C)</span>
            <span class="rcc-legend-item"><i class="legend-dot" style="background:#8b5cf6;"></i> Salinitas (ppt)</span>
            <span class="rcc-legend-item"><i class="legend-dot" style="background:#eab308;"></i> Kekeruhan (NTU)</span>
            <span class="rcc-legend-item"><i class="legend-dot" style="background:#06b6d4;"></i> Level Air (%)</span>
        </div>
    </div>

    <div class="rcc-canvas-wrap">
        <canvas id="chartRiwayatDinamika" height="220"></canvas>
    </div>

    <div class="rcc-x-axis-labels">
        <span>Mulai Periode</span>
        <span>Tengah Periode</span>
        <span>Sekarang</span>
    </div>
</section>

{{-- 3. 3 TAB JENIS RIWAYAT (SESUAI FIGMA 1:325) --}}
<div class="rw-history-tabs" id="historyTypeTabs">
    <button type="button" class="rw-htab {{ $activeTab === 'parameter' ? 'active' : '' }}" data-tab="parameter">
        <i class="bi bi-bar-chart-line"></i>
        <span>Riwayat Parameter Air</span>
    </button>
    <button type="button" class="rw-htab {{ $activeTab === 'fuzzy' ? 'active' : '' }}" data-tab="fuzzy">
        <i class="bi bi-file-earmark-text"></i>
        <span>Riwayat Inferensi Fuzzy</span>
    </button>
    <button type="button" class="rw-htab {{ $activeTab === 'aktuator' ? 'active' : '' }}" data-tab="aktuator">
        <i class="bi bi-sliders"></i>
        <span>Riwayat Aktuator</span>
    </button>
</div>

{{-- 4. KARTU TABEL RIWAYAT & EKSPOR --}}
<section class="card-table">
    <div class="card-table-head">
        <div>
            <h2 id="tableSectionTitle">Riwayat Parameter Air</h2>
            <p>{{ $totalEntri }} data tercatat &bull; {{ $tanggal }}</p>
        </div>

        <div class="card-head-actions">
            <form method="GET" action="{{ route('riwayat-sensor') }}" class="riwayat-filters-inline" id="formFilterTanggal">
                <input type="hidden" name="device" value="{{ $unitCode }}">
                <div class="date-box" id="boxStartDate">
                    <span class="date-tag">FROM</span>
                    <input type="date" name="start_date" value="{{ $startDate }}" id="filterStartDate" aria-label="Tanggal Awal" onchange="this.form.submit()">
                    <i class="bi bi-calendar3"></i>
                </div>

                <div class="date-box" id="boxEndDate">
                    <span class="date-tag">TO</span>
                    <input type="date" name="end_date" value="{{ $endDate }}" id="filterEndDate" aria-label="Tanggal Akhir" onchange="this.form.submit()">
                    <i class="bi bi-calendar3"></i>
                </div>

                <button type="button" class="btn-rsh-csv" id="btnUnduhCsv"
                        data-url="{{ route('riwayat-sensor.csv') }}"
                        data-device="{{ $unitCode }}">
                    <i class="bi bi-download"></i>
                    <span>Ekspor CSV</span>
                </button>

                <button type="button" class="btn-rsh-pdf" id="btnUnduhPdf"
                        data-url="{{ route('riwayat-sensor.pdf') }}"
                        data-device="{{ $unitCode }}">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Unduh Laporan PDF</span>
                </button>
            </form>

            <span class="badge-entri">{{ $totalEntri }} entri</span>
        </div>
    </div>

    {{-- TAB 1: RIWAYAT PARAMETER AIR --}}
    <div class="rw-tab-panel" id="panel-parameter" style="{{ $activeTab === 'parameter' ? '' : 'display:none;' }}">
        <div class="table-wrap" id="tableViewContainer">
            <table class="sensor-table">
                <thead>
                    <tr>
                        <th class="th-waktu">Waktu &amp; Tanggal</th>
                        <th>pH</th>
                        <th>Sal</th>
                        <th>DO</th>
                        <th>Suhu</th>
                        <th>NTU</th>
                        <th>Level</th>
                        <th>Skor</th>
                        <th>Status</th>
                        <th>Aksi Aktuator</th>
                    </tr>
                </thead>
                <tbody id="sensorTableBody">
                    @foreach ($readings as $index => $r)
                        <tr class="sensor-row" data-page="{{ intdiv($index, 8) }}">
                            <td class="cell-time">
                                <span class="time-main">{{ $r['waktu'] }}</span>
                                <span class="time-sub">{{ $r['tanggal_format'] }}</span>
                            </td>
                            <td><strong>{{ $r['ph'] }}</strong></td>
                            <td>{{ $r['sal'] }} <small class="text-muted">ppt</small></td>
                            <td>{{ $r['do'] }} <small class="text-muted">mg/L</small></td>
                            <td>{{ $r['suhu'] }} <small class="text-muted">°C</small></td>
                            <td>{{ $r['ntu'] }} <small class="text-muted">NTU</small></td>
                            <td>{{ $r['level'] }}%</td>
                            <td><strong>{{ $r['skor'] }}</strong></td>
                            <td>
                                <span class="badge-status {{ $r['status'] }}">
                                    <i class="dot"></i>{{ $r['status_label'] }}
                                </span>
                            </td>
                            <td>{{ $r['aktuator'] }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>

        <div class="sensor-cards-container" id="cardsViewContainer">
            @foreach ($readings as $index => $r)
                <article class="sensor-card-mobile sensor-card-item" data-page="{{ intdiv($index, 8) }}">
                    <div class="scm-head">
                        <div class="scm-time-box">
                            <span class="scm-time">{{ $r['waktu'] }}</span>
                            <span class="scm-date"><i class="bi bi-calendar3"></i> {{ $r['tanggal_format'] }}</span>
                        </div>
                        <span class="badge-status {{ $r['status'] }}">
                            <i class="dot"></i>{{ $r['status_label'] }}
                        </span>
                    </div>
                    <div class="scm-grid">
                        <div class="scm-pill"><span class="scm-lbl">pH Air</span><strong class="scm-val">{{ $r['ph'] }}</strong></div>
                        <div class="scm-pill"><span class="scm-lbl">Salinitas</span><strong class="scm-val">{{ $r['sal'] }} <small>ppt</small></strong></div>
                        <div class="scm-pill"><span class="scm-lbl">Oksigen (DO)</span><strong class="scm-val">{{ $r['do'] }} <small>mg/L</small></strong></div>
                        <div class="scm-pill"><span class="scm-lbl">Suhu Air</span><strong class="scm-val">{{ $r['suhu'] }} <small>°C</small></strong></div>
                        <div class="scm-pill"><span class="scm-lbl">Kekeruhan</span><strong class="scm-val">{{ $r['ntu'] }} <small>NTU</small></strong></div>
                        <div class="scm-pill"><span class="scm-lbl">Level Air</span><strong class="scm-val">{{ $r['level'] }} <small>%</small></strong></div>
                    </div>
                    <div class="scm-foot">
                        <div class="scm-foot-item"><span class="scm-foot-lbl">Skor SKA</span><strong class="scm-foot-score">{{ $r['skor'] }}</strong></div>
                        <div class="scm-foot-item"><span class="scm-foot-lbl">Aksi Aktuator</span><span class="scm-foot-act">{{ $r['aktuator'] }}</span></div>
                    </div>
                </article>
            @endforeach
        </div>

        <div class="table-foot">
            <span class="foot-info" id="footInfo">
                Menampilkan 1&ndash;{{ min(8, $totalEntri) }} dari {{ $totalEntri }} data &bull; Halaman 1 dari {{ max(1, ceil($totalEntri / 8)) }}
            </span>
            <div class="riwayat-pager">
                <button class="pg-btn" id="pgPrev" aria-label="Sebelumnya"><i class="bi bi-chevron-left"></i></button>
                @for ($p = 0; $p < max(1, ceil($totalEntri / 8)); $p++)
                    <button class="pg-btn {{ $p === 0 ? 'active' : '' }}" data-page="{{ $p }}">{{ $p + 1 }}</button>
                @endfor
                <button class="pg-btn" id="pgNext" aria-label="Berikutnya"><i class="bi bi-chevron-right"></i></button>
            </div>
        </div>
    </div>

    {{-- TAB 2: RIWAYAT INFERENSI FUZZY --}}
    <div class="rw-tab-panel" id="panel-fuzzy" style="{{ $activeTab === 'fuzzy' ? '' : 'display:none;' }}">
        <div class="table-wrap">
            <table class="sensor-table">
                <thead>
                    <tr>
                        <th>Waktu &amp; Tanggal</th>
                        <th>FIS-1 (IK)</th>
                        <th>FIS-2 (IO)</th>
                        <th>FIS-3 (IF)</th>
                        <th>Skor Centroid z*</th>
                        <th>Status SKA</th>
                        <th>Aturan Menyulut</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach (array_slice($readings, 0, 15) as $r)
                        <tr>
                            <td class="cell-time">
                                <span class="time-main">{{ $r['waktu'] }}</span>
                                <span class="time-sub">{{ $r['tanggal_format'] }}</span>
                            </td>
                            <td><strong>{{ $r['ik'] }}</strong></td>
                            <td><strong>{{ $r['io'] }}</strong></td>
                            <td><strong>{{ $r['if_fisik'] }}</strong></td>
                            <td><strong>{{ $r['skor'] }}</strong></td>
                            <td><span class="badge-status {{ $r['status'] }}"><i class="dot"></i>{{ $r['status_label'] }}</span></td>
                            <td><code>{{ $r['aturan'] }}</code></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    {{-- TAB 3: RIWAYAT AKTUATOR --}}
    <div class="rw-tab-panel" id="panel-aktuator" style="{{ $activeTab === 'aktuator' ? '' : 'display:none;' }}">
        <div class="table-wrap">
            <table class="sensor-table">
                <thead>
                    <tr>
                        <th>Waktu Eksekusi</th>
                        <th>Aktuator</th>
                        <th>Aksi</th>
                        <th>Durasi</th>
                        <th>Sumber Pemicu</th>
                        <th>Aturan / Catatan</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($kontrolLogs as $kl)
                        <tr>
                            <td><strong>{{ $kl->executed_at->format('d M Y, H:i') }}</strong></td>
                            <td>{{ $kl->aktuator }}</td>
                            <td><span class="fz-rule-badge">{{ $kl->aksi }}</span></td>
                            <td>{{ $kl->durasi > 0 ? $kl->durasi . ' dtk' : '-' }}</td>
                            <td>{{ strtoupper($kl->trigger_sumber) }} ({{ $kl->operator ?? 'ESP32' }})</td>
                            <td>{{ $kl->aturan_aktif }} &mdash; {{ $kl->catatan }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" style="text-align:center; padding:18px; color:#64748b;">Belum ada log kontrol aktuator.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</section>

@endsection

@push('scripts')
<script>
    window.aquacrabChartPayload = @json($chartData ?? []);
</script>
<script src="{{ asset('js/riwayat-sensor.js') }}?v={{ @filemtime(public_path('js/riwayat-sensor.js')) ?: time() }}"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tabs = document.querySelectorAll('#historyTypeTabs .rw-htab');
    const titleEl = document.getElementById('tableSectionTitle');
    const titles = {
        parameter: 'Riwayat Parameter Air',
        fuzzy: 'Riwayat Inferensi Fuzzy (FIS-1 s/d FIS-4)',
        aktuator: 'Riwayat Eksekusi & Audit Aktuator'
    };

    tabs.forEach(btn => {
        btn.addEventListener('click', function () {
            tabs.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            const target = this.dataset.tab;
            ['parameter', 'fuzzy', 'aktuator'].forEach(k => {
                const p = document.getElementById('panel-' + k);
                if (p) p.style.display = (k === target) ? '' : 'none';
            });
            if (titleEl && titles[target]) titleEl.textContent = titles[target];
        });
    });
});
</script>
@endpush

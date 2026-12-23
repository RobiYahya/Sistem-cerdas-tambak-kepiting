@extends('layouts.app')

@section('title', 'Riwayat dan Laporan')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? null;
    $temperatureOnly = $selectedModel?->sensor_profile === 'ds18b20';
    $unitName = $selectedDevice['nama'] ?? null;
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Riwayat dan Laporan',
    'pageTitle'         => 'Riwayat dan Laporan',
    'pageSubtitle'      => 'Lihat pembacaan, pilih periode, dan simpan laporan.',
])

@if ($unitCode === null)
    @include('partials.module-empty', ['title' => 'Belum ada perangkat', 'description' => 'Tambahkan perangkat untuk mulai mencatat pembacaan.'])
    <a class="fz-btn-outline-green" href="{{ route('perangkat.create') }}">Tambah Perangkat</a>
@else
{{-- 1. TOOLBAR RENTANG WAKTU GRAFIK --}}
<section class="riwayat-subcard-header">
    <div class="rsh-left">
        <h2 class="rsh-title">Riwayat dan Laporan Kualitas Air</h2>
        <p class="rsh-device">Wadah Terpilih: <strong>{{ $unitName }}</strong> <code>({{ $unitCode }})</code></p>
    </div>

    <div class="rsh-actions">
        <div class="rsh-range-pills" id="timeRangeFilter">
            @foreach (['1h' => '1 jam', '24h' => '24 jam', '7d' => '7 hari', '30d' => '30 hari'] as $period => $label)
                <a class="rsh-pill {{ $chartRange === $period ? 'active' : '' }}" @if ($chartRange === $period) aria-current="true" @endif href="{{ request()->fullUrlWithQuery(['range' => $period, 'events_page' => null]) }}">{{ $label }}</a>
            @endforeach
        </div>
    </div>
</section>

{{-- 2. GRAFIK DINAMIKA 6 PARAMETER AIR (SESUAI FIGMA 1:290) --}}
<section class="riwayat-chart-card">
    <div class="rcc-head">
        <div class="rcc-info">
            <h3 class="rcc-title">{{ $temperatureOnly ? 'Tren suhu air' : 'Tren parameter air' }}</h3>
            <p class="rcc-subtitle">Perubahan nilai sensor selama periode yang dipilih</p>
        </div>

        <div class="rcc-legend">
            <span class="rcc-legend-item"><i class="legend-dot" style="background:#ea580c;"></i> Suhu (°C)</span>
            @if (! $temperatureOnly)
                <span class="rcc-legend-item"><i class="legend-dot" style="background:#22c55e;"></i> pH</span>
                <span class="rcc-legend-item"><i class="legend-dot" style="background:#0284c7;"></i> DO (mg/L)</span>
                <span class="rcc-legend-item"><i class="legend-dot" style="background:#8b5cf6;"></i> Salinitas (ppt)</span>
                <span class="rcc-legend-item"><i class="legend-dot" style="background:#eab308;"></i> Kekeruhan (NTU)</span>
                <span class="rcc-legend-item"><i class="legend-dot" style="background:#06b6d4;"></i> Level Air (%)</span>
            @endif
        </div>
    </div>

    @if ($chartData['labels'] === [])
        @include('partials.module-empty', ['title' => 'Tidak ada pembacaan pada periode ini', 'description' => 'Pilih rentang lain untuk melihat tren sensor.'])
    @else
    <div class="rcc-canvas-wrap">
        <canvas id="chartRiwayatDinamika" height="220"></canvas>
    </div>
    @endif
    @if ($chartData['events'] !== [])
        <details class="release-disclosure" id="pager-events" @if (request()->has('events_page')) open @endif>
            <summary>Penanda ungu · {{ $chartEvents->total() }} kejadian aktuator terkonfirmasi</summary>
            @if ($chartEvents->total() > count($chartData['events']))
                <p>Grafik menandai {{ count($chartData['events']) }} kejadian terbaru. Daftar ini mencakup seluruh periode grafik.</p>
            @endif
            <ul class="release-events">
                @foreach ($chartEvents as $event)
                    <li>{{ $event['label'] }} WIB · {{ $event['actuator'] }} · {{ $event['action'] }}</li>
                @endforeach
            </ul>
            <x-pager :rows="$chartEvents" label="Halaman penanda grafik" />
        </details>
    @endif
</section>

{{-- 3. 3 TAB JENIS RIWAYAT (SESUAI FIGMA 1:325) --}}
@if (! $temperatureOnly)
<nav class="rw-history-tabs" aria-label="Jenis riwayat">
    @foreach (['parameter' => 'Parameter Air', 'fuzzy' => 'Inferensi Fuzzy', 'aktuator' => 'Aktuator'] as $tab => $label)
        <a href="{{ request()->fullUrlWithQuery(['tab' => $tab, 'page' => 1]) }}"
           class="rw-htab {{ $activeTab === $tab ? 'active' : '' }}" @if ($activeTab === $tab) aria-current="page" @endif>{{ $label }}</a>
    @endforeach
</nav>
@endif

{{-- 4. KARTU TABEL RIWAYAT & EKSPOR --}}
<section class="card-table" id="pager-history">
    <div class="card-table-head">
        <div>
            <h2>{{ match ($activeTab) {
                'fuzzy' => 'Riwayat Inferensi Fuzzy',
                'aktuator' => 'Riwayat Aktuator',
                default => $temperatureOnly ? 'Riwayat Suhu Air' : 'Riwayat Parameter Air',
            } }}</h2>
            <p>{{ $totalEntri }} data tercatat &bull; {{ $tanggal }}</p>
        </div>

        <div class="card-head-actions">
            <form method="GET" action="{{ route('riwayat-sensor') }}" class="riwayat-filters-inline" id="formFilterTanggal">
                <input type="hidden" name="device" value="{{ $unitCode }}">
                <input type="hidden" name="range" value="{{ $chartRange }}">
                <input type="hidden" name="tab" value="{{ $activeTab }}">
                <div class="date-box" id="boxStartDate">
                    <span class="date-tag">Mulai</span>
                    <input type="date" name="start_date" value="{{ $startDate }}" id="filterStartDate" aria-label="Tanggal awal">
                </div>

                <div class="date-box" id="boxEndDate">
                    <span class="date-tag">Akhir</span>
                    <input type="date" name="end_date" value="{{ $endDate }}" id="filterEndDate" aria-label="Tanggal akhir">
                </div>

                <button type="submit" class="btn-rsh-csv">Terapkan</button>
                <button type="submit" class="btn-rsh-csv" formaction="{{ route('riwayat-sensor.csv') }}">
                    <i class="bi bi-download"></i>
                    <span>Ekspor CSV</span>
                </button>

                <button type="submit" class="btn-rsh-pdf" formaction="{{ route('riwayat-sensor.pdf') }}" formtarget="_blank">
                    <i class="bi bi-file-earmark-text"></i>
                    <span>Cetak PDF</span>
                </button>
            </form>

        </div>
    </div>

    {{-- TAB 1: RIWAYAT PARAMETER AIR --}}
    <div class="rw-tab-panel" id="panel-parameter" style="{{ $activeTab === 'parameter' ? '' : 'display:none;' }}">
        @if ($temperatureOnly && count($readings))
            <table class="temperature-log">
                <thead>
                    <tr><th scope="col">Waktu (WIB)</th><th scope="col">Suhu air</th></tr>
                </thead>
                <tbody>
                    @foreach ($readings as $r)
                        <tr>
                            <td>{{ $r['waktu'] }} <span>{{ $r['tanggal_format'] }}</span></td>
                            <td><strong>{{ $r['suhu'] }} °C</strong></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @elseif (count($readings))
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
                    @foreach ($readings as $r)
                        <tr class="sensor-row">
                            <td class="cell-time">
                                <span class="time-main">{{ $r['waktu'] }}</span>
                                <span class="time-sub">{{ $r['tanggal_format'] }}</span>
                                <span class="time-sub">{{ $r['source_label'] }}</span>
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
            @foreach ($readings as $r)
                <article class="sensor-card-mobile sensor-card-item">
                    <div class="scm-head">
                        <div class="scm-time-box">
                            <span class="scm-time">{{ $r['waktu'] }}</span>
                            <span class="scm-date"><i class="bi bi-calendar3"></i> {{ $r['tanggal_format'] }}</span>
                            <span class="scm-date">{{ $r['source_label'] }}</span>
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

        @else
            @include('partials.module-empty', ['title' => 'Belum ada pembacaan', 'description' => 'Pilih tanggal lain atau periksa koneksi perangkat.'])
        @endif
    </div>

    @if (! $temperatureOnly)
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
                    @foreach ($readings as $r)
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
    @endif
    @if (! $temperatureOnly)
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
    @endif
    <x-pager :rows="$activeTab === 'aktuator' ? $kontrolLogs : $sensorLogs" label="Halaman riwayat" />
</section>
@endif

@endsection

@push('scripts')
<script>
    window.aquacrabChartPayload = @json($chartData ?? []);
</script>
<script src="{{ asset('js/riwayat-sensor.js') }}?v={{ @filemtime(public_path('js/riwayat-sensor.js')) ?: time() }}"></script>
@endpush

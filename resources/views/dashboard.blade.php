@extends('layouts.app')

@section('title', 'Dashboard Wadah')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/wadah.css') }}?v={{ filemtime(public_path('css/wadah.css')) }}">
@endpush

@section('content')
    @php
        $temperatureOnly = $selectedModel->sensor_profile === 'ds18b20';
        $dashboardSensors = $temperatureOnly
            ? ['suhu' => ['Suhu DS18B20', '°C']]
            : ['ph' => ['pH', ''], 'do' => ['Oksigen Terlarut (DO)', 'mg/L'], 'salinitas' => ['Salinitas', 'ppt'], 'suhu' => ['Suhu', '°C'], 'kekeruhan' => ['Kekeruhan', 'NTU'], 'level_air' => ['Level Air', '%']];
        $deviceRoute = ['device' => $selectedDevice['id']];
        $trendColors = ['ph' => '#00b884', 'do' => '#007fbe', 'salinitas' => '#8b5cf6', 'suhu' => '#f97316', 'kekeruhan' => '#d49400', 'level_air' => '#00a7c5'];
    @endphp
    <div class="wadah-screen wadah-dashboard-screen" data-prototype-url="{{ route('dashboard.telemetry', $deviceRoute, absolute: false) }}" data-dashboard-telemetry>
        @include('partials.wadah-page-header', [
            'pageTitle' => 'Dashboard Wadah',
            'breadcrumbCurrent' => 'Dashboard Wadah',
            'pageSubtitle' => $temperatureOnly ? 'Pemantauan suhu air dari sensor DS18B20.' : 'Pantau enam parameter kualitas air dan status perangkat.',
            'dashboardHeading' => true,
        ])

        <section class="device-subcard-header" aria-labelledby="dashboard-device-name">
            <div class="dsh-left">
                <div class="dsh-title-group">
                    <div class="dsh-top-meta">
                        <span class="wadah-id-chip">{{ $selectedDevice['id'] }}</span>
                        <span class="dsh-type-text">{{ $selectedDevice['tipe'] }}</span>
                    </div>
                    <h2 id="dashboard-device-name" class="dsh-main-title">{{ $selectedDevice['nama'] }}</h2>
                    <div class="dsh-meta-row">
                        <span class="dsh-meta-item"><img src="{{ asset('images/figma/location.svg') }}" alt=""> {{ $selectedDevice['lokasi'] ?: 'Lokasi belum ditetapkan' }}</span>
                        <span>Petambak <strong>{{ $selectedDevice['petambak'] }}</strong></span>
                    </div>
                    <p class="dsh-meta-row">{{ $selectedDevice['populasi'] }} <span class="dsh-meta-sep" aria-hidden="true">·</span> Interval {{ $selectedModel->interval_akuisisi }} detik</p>
                </div>
            </div>
            <div class="dsh-right">
                <div class="dsh-tabs">
                    <a href="#telemetri-wadah" class="dsh-tab active">Data sensor</a>
                    <a href="{{ route('perangkat.show', $deviceRoute) }}" class="dsh-tab">Informasi Perangkat</a>
                </div>
                <span class="wadah-status-pill offline" data-prototype-status role="status">Memuat telemetri</span>
                <span class="dsh-updated" data-prototype-time>Menunggu pembacaan</span>
            </div>
        </section>

        @if ($activeWarning)
            <section class="alert-banner-amber" aria-label="Peringatan wadah">
                <div class="aba-left">
                    <div class="aba-icon"><img src="{{ asset('images/figma/shield-warning.svg') }}" alt=""></div>
                    <div class="aba-content">
                        <strong>{{ $activeWarning->judul }}</strong>
                        <p>{{ $activeWarning->pesan }}</p>
                    </div>
                </div>
                <a href="{{ route('notifikasi-wadah', $deviceRoute) }}" class="aba-btn">Lihat Peringatan</a>
            </section>
        @endif

        @unless ($temperatureOnly)
            <section class="card-status-forest" aria-labelledby="dashboard-quality-heading">
                <div class="csf-head">
                    <div>
                        <h2 id="dashboard-quality-heading">Status Kualitas Air</h2>
                        <p>Indeks kualitas air berdasarkan pembacaan enam sensor.</p>
                    </div>
                    <span class="csf-badge-white" data-dashboard-quality>Belum tersedia</span>
                </div>

                <div class="csf-center">
                    <div class="csf-left-val">
                        <span class="csf-val-lbl">Nilai indeks</span>
                        <strong class="csf-val-big" data-dashboard-score>—</strong>
                    </div>
                    <div class="csf-gauge" data-dashboard-gauge aria-hidden="true" hidden>
                        <div class="csf-gauge-text">
                            <strong data-dashboard-gauge-value>—</strong>
                            <span>Indeks Kualitas</span>
                        </div>
                    </div>
                </div>

                <dl class="csf-subcards">
                    @foreach (['IK' => 'Indeks Kimia', 'IO' => 'Indeks Osmotik', 'IF' => 'Indeks Fisik'] as $key => $label)
                        <div class="csf-subcard">
                            <dt class="csfs-lbl">{{ $label }} ({{ $key }})</dt>
                            <dd class="csfs-val" data-dashboard-index="{{ $key }}">—</dd>
                        </div>
                    @endforeach
                </dl>
            </section>
        @endunless

        <section class="card-six-parameters" id="telemetri-wadah" aria-labelledby="telemetri-wadah-title">
            <div class="csp-head">
                <div>
                    <h2 id="telemetri-wadah-title">{{ $temperatureOnly ? 'Suhu Air Wadah' : 'Enam Parameter Kualitas Air Wadah' }}</h2>
                    <p>{{ $temperatureOnly ? 'Pembacaan terbaru dari sensor suhu air.' : 'Pembacaan sensor dan hasil fuzzifikasi pada '.$selectedDevice['nama'].'.' }}</p>
                </div>
                @unless ($temperatureOnly)
                    <a class="csp-link-fuzzy" href="{{ route('analisis-kualitas-air', $deviceRoute) }}">
                        Telusuri Fuzzifikasi <img src="{{ asset('images/figma/arrow-external.svg') }}" alt="">
                    </a>
                @endunless
            </div>
            <dl class="csp-grid">
                @foreach ($dashboardSensors as $sensor => [$label, $unit])
                    <div class="csp-item-card" style="--sensor-color: {{ $trendColors[$sensor] }}">
                        <dt class="csp-param-name">{{ $label }}</dt>
                        <dd class="csp-param-val">
                            <strong data-sensor="{{ $sensor }}"
                                data-optimal-min="{{ $optimalRanges[$sensor][0] }}"
                                data-optimal-max="{{ $optimalRanges[$sensor][1] }}"
                                data-optimal-inclusive="{{ (int) $optimalRanges[$sensor][2] }}">—</strong>
                            <small>{{ $unit }}</small>
                        </dd>
                        <dd class="csp-param-fuzzy" data-sensor-state="{{ $sensor }}">Optimal {{ $sensorSpecs[$sensor]['optimal'] }}</dd>
                        @unless ($temperatureOnly)
                            <dd class="csp-param-fuzzy" data-sensor-membership="{{ $sensor }}">Fuzzifikasi belum tersedia</dd>
                        @endunless
                    </div>
                @endforeach
            </dl>
        </section>

        <div class="dashboard-split-row">
            <section class="card-chart-telemetri" aria-labelledby="dashboard-trend-heading">
                <div class="cct-head">
                    <div>
                        <h2 id="dashboard-trend-heading">{{ $temperatureOnly ? 'Tren suhu air' : 'Tren kualitas air' }}</h2>
                        <p data-prototype-trend-label>Menunggu pembacaan sensor</p>
                    </div>
                    @unless ($temperatureOnly)
                        <div class="cct-filter-tabs" aria-label="Parameter grafik">
                            <button type="button" class="cct-filter-btn active" data-chart-filter="all" aria-pressed="true">Semua</button>
                            @foreach (['ph' => 'pH', 'do' => 'DO', 'salinitas' => 'Salinitas', 'suhu' => 'Suhu', 'kekeruhan' => 'Kekeruhan', 'level_air' => 'Level'] as $key => $label)
                                <button type="button" class="cct-filter-btn" data-chart-filter="{{ $key }}" aria-pressed="false">{{ $label }}</button>
                            @endforeach
                        </div>
                    @endunless
                </div>
                <div class="cct-canvas-wrap prototype-plot" data-prototype-plot hidden>
                    <canvas data-prototype-trend aria-label="Grafik pembacaan sensor terakhir" role="img"></canvas>
                </div>
                <div class="cct-legend-grid" data-dashboard-chart-legend hidden>
                    @foreach ($dashboardSensors as $key => [$label, $unit])
                        <div class="cct-legend-item" data-trend-series="{{ $key }}" data-trend-label="{{ $label }} {{ $unit }}" data-trend-color="{{ $trendColors[$key] }}">
                            <span class="cct-legend-line" style="background-color: {{ $trendColors[$key] }}"></span>
                            <span>{{ $label }} @if ($unit) ({{ $unit }}) @endif</span>
                        </div>
                    @endforeach
                </div>
            </section>

            @unless ($temperatureOnly)
                <section class="card-aktuator-wadah" aria-labelledby="dashboard-actuator-heading">
                    <div class="caw-head">
                        <div>
                            <h2 id="dashboard-actuator-heading">Status Aktuator Wadah</h2>
                            <p>Konfirmasi terakhir dari perangkat</p>
                        </div>
                        <img src="{{ asset('images/figma/actuator-power.svg') }}" alt="">
                    </div>
                    <ul class="dashboard-relays">
                        @foreach ($dashboardActuatorLabels as $key => $label)
                            <li>
                                <span>{{ $label }}</span>
                                <span class="wadah-status-pill offline" data-dashboard-relay="{{ $key }}">Belum dilaporkan</span>
                            </li>
                        @endforeach
                    </ul>
                    @if ($isTeknisi)
                        <a class="csp-link-fuzzy" href="{{ route('kontrol-aktuator', $deviceRoute) }}">Buka Kontrol Aktuator</a>
                    @endif
                </section>
            @endunless
        </div>

        <div class="release-actions">
            <a class="fz-btn-outline-green" href="{{ route('analisis-kualitas-air', $deviceRoute) }}">Analisis Kualitas Air</a>
            <a class="fz-btn-outline-green" href="{{ route('diagnostik-kalibrasi', $deviceRoute) }}">Diagnostik &amp; Kalibrasi</a>
            <a class="fz-btn-outline-green" href="{{ route('riwayat-sensor', $deviceRoute) }}">Riwayat &amp; Laporan</a>
        </div>


        @if ($selectedModel->sensor_profile !== 'ds18b20')
            <section class="fz-section-card">
                <div class="fz-sec-head">
                    <h2 id="pager-decisions">Keputusan kualitas air</h2>
                    <a href="{{ route('riwayat-sensor', ['device' => $selectedDevice['id'], 'tab' => 'fuzzy']) }}">Riwayat keputusan</a>
                </div>
                @if ($dashboardDecisions->isNotEmpty())
                    <div style="overflow-x:auto">
                        <table class="table">
                            <thead><tr><th scope="col">Waktu (WIB)</th><th scope="col">SKA</th><th scope="col">Status</th><th scope="col">Keputusan</th></tr></thead>
                            <tbody>
                                @foreach ($dashboardDecisions as $decision)
                                    <tr>
                                        <td>{{ $decision->recorded_at->copy()->timezone('Asia/Jakarta')->format('d/m H:i') }}</td>
                                        <td>{{ $decision->skor_fuzzy }}</td><td>{{ $decision->status_fuzzy }}</td>
                                        <td>{{ $decision->aksi_ringkas ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <p>Belum ada keputusan dari enam sensor.</p>
                @endif
                <x-pager :rows="$dashboardDecisions" label="Halaman keputusan" />
                <h3 id="pager-actuations">Aktuasi terkonfirmasi</h3>
                <ul class="release-events">
                    @forelse ($dashboardActuations as $event)
                        <li>{{ $event->aktuator }} · {{ $event->aksi }} · {{ $event->executed_at->copy()->timezone('Asia/Jakarta')->format('d/m H:i') }} WIB</li>
                    @empty
                        <li>Belum ada konfirmasi perangkat.</li>
                    @endforelse
                </ul>
                <x-pager :rows="$dashboardActuations" label="Halaman aktuasi" />
                @if ($isTeknisi)
                    <a href="{{ route('kontrol-aktuator', ['device' => $selectedDevice['id']]) }}">Panel kendali aktuator</a>
                @endif
            </section>
        @endif
        <section class="fz-section-card">
            <div class="fz-sec-head">
                <h2 id="pager-alerts">Notifikasi wadah</h2>
                <a href="{{ route('notifikasi-wadah', ['device' => $selectedDevice['id']]) }}">Buka notifikasi</a>
            </div>
            <ul class="release-events">
                @forelse ($dashboardAlerts as $alert)
                    <li>{{ ucfirst($alert->prioritas) }} · {{ $alert->judul }}</li>
                @empty
                    <li>Belum ada notifikasi.</li>
                @endforelse
            </ul>
            <x-pager :rows="$dashboardAlerts" label="Halaman notifikasi wadah" />
        </section>
        @if ($comparisonDevices->total() > 1)
            <section class="fz-section-card">
                <details class="release-disclosure" id="pager-compare" @if (request()->has('compare_page')) open @endif>
                    <summary>Bandingkan wadah · {{ $selectedDevice['lokasi'] ?: $selectedDevice['petambak'] }}</summary>
                    <div style="overflow-x:auto">
                        <table class="table">
                            <thead><tr><th scope="col">Wadah</th><th scope="col">Data (WIB)</th><th scope="col">pH</th><th scope="col">DO</th><th scope="col">Suhu</th><th scope="col">Salinitas</th><th scope="col">NTU</th><th scope="col">Level (%)</th><th scope="col">SKA</th></tr></thead>
                            <tbody>
                                @foreach ($comparisonDevices as $item)
                                    <tr>
                                        <th scope="row"><a href="{{ route('dashboard', ['device' => $item['id']]) }}">{{ $item['nama'] }}</a></th>
                                        <td>{{ $item['recorded_at'] ?? '—' }}</td>
                                        <td>{{ $item['ph'] }}</td><td>{{ $item['do'] }}</td><td>{{ $item['suhu'] }}</td>
                                        <td>{{ $item['salinitas'] }}</td><td>{{ $item['ntu_raw'] ?? '—' }}</td><td>{{ $item['level_raw'] ?? '—' }}</td>
                                        <td>{{ $item['indeks'] ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <x-pager :rows="$comparisonDevices" label="Halaman perbandingan wadah" />
                </details>
            </section>
        @endif
    </div>
@endsection

@if (isset($selectedDevice))
    @push('styles')
        <link rel="stylesheet" href="{{ asset('css/prototype-monitor.css') }}">
    @endpush
    @push('scripts')
        <script defer src="{{ asset('js/prototype-monitor.js') }}?v={{ filemtime(public_path('js/prototype-monitor.js')) }}"></script>
    @endpush
@endif

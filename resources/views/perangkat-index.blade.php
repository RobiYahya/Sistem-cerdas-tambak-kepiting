@extends('layouts.app')

@section('title', 'Perangkat Saya')

@push('scripts')
    <script defer src="{{ asset('js/perangkat.js') }}?v={{ filemtime(public_path('js/perangkat.js')) }}"></script>
@endpush

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/perangkat.css') }}?v={{ filemtime(public_path('css/perangkat.css')) }}">
    <link rel="stylesheet" href="{{ asset('css/wadah.css') }}?v={{ filemtime(public_path('css/wadah.css')) }}">
@endpush

@section('content')
    <div class="wadah-screen wadah-list-screen">
        <header class="wadah-list-heading">
            <div class="wadah-head-bar">
                <div>
                    <h1 class="wadah-main-title">
                        Manajemen Perangkat Wadah
                        <span class="badge-role-pill">{{ $isTeknisi ? 'Teknisi' : 'Nelayan' }}</span>
                    </h1>
                    @if ($totalUnits > 0)
                        <p>Pilih wadah untuk melihat kondisi air dan pembacaan sensor.</p>
                    @else
                        <p>Belum ada perangkat terdaftar.</p>
                    @endif
                </div>
                <div class="wadah-head-actions">
                    <button type="button" class="btn-notif-bell" aria-label="Pusat Notifikasi, {{ $unreadNotifCount }} belum dikonfirmasi">
                        <i class="bi bi-bell" aria-hidden="true"></i>
                        @if ($unreadNotifCount > 0)
                            <span class="notif-badge-dot">{{ $unreadNotifCount }}</span>
                        @endif
                    </button>
                </div>
            </div>
        </header>

        <section class="wadah-hero-card" aria-label="Hubungkan ESP32">
            <div class="whc-content">
                <h2><i class="bi bi-wifi" aria-hidden="true"></i> Hubungkan ESP32 lewat MQTT</h2>
                <p>Daftarkan wadah, pilih sensor yang terpasang, lalu uji pengiriman data dari ESP32 ke server MQTT.</p>
            </div>
            <button type="button" class="btn-add-device-hero" aria-haspopup="dialog" aria-controls="add-device">
                <img src="{{ asset('images/figma/add.svg') }}" alt=""> Tambah Perangkat Baru
            </button>
        </section>

        <details class="device-pending" id="pager-pending" @if (! $pendingCodes->total()) hidden @endif @if (request()->has('pending_page')) open @endif>
            <summary>Lanjutkan pendaftaran <span data-pending-count>{{ $pendingCodes->total() }}</span></summary>
            <div class="device-actions" data-pending-links>
                @foreach ($pendingCodes as $code)
                    <a class="device-button" href="{{ route('perangkat.show', $code) }}">{{ $code }}</a>
                @endforeach
            </div>
            <x-pager :rows="$pendingCodes" label="Pendaftaran tertunda" />
        </details>

        @include('perangkat-tambah')

        @if ($totalUnits > 0)
        <dl class="wadah-stats-grid" aria-label="Ringkasan wadah">
            <div class="wstat-card">
                <dt class="wstat-label"><i class="bi bi-layers" aria-hidden="true"></i>Total Wadah Budidaya</dt>
                <dd class="wstat-value-row"><strong class="wstat-num">{{ $totalUnits }}</strong><span class="wstat-unit">Unit</span></dd>
                <dd class="wstat-sub">Wadah terdaftar</dd>
            </div>
            <div class="wstat-card">
                <dt class="wstat-label"><i class="bi bi-check-circle" aria-hidden="true"></i>Kondisi Air Optimal</dt>
                <dd class="wstat-value-row"><strong class="wstat-num text-green">{{ $averageScore !== null ? $optimalCount : '—' }}</strong><span class="wstat-unit">Wadah</span></dd>
                <dd class="wstat-sub">Baik atau sangat baik</dd>
            </div>
            <div class="wstat-card">
                <dt class="wstat-label"><i class="bi bi-exclamation-triangle" aria-hidden="true"></i>Perlu Perhatian</dt>
                <dd class="wstat-value-row"><strong class="wstat-num text-amber">{{ $averageScore !== null ? $warningCount : '—' }}</strong><span class="wstat-unit">Wadah</span></dd>
                <dd class="wstat-sub">Kurang baik atau buruk</dd>
            </div>
            <div class="wstat-card">
                <dt class="wstat-label"><i class="bi bi-bar-chart" aria-hidden="true"></i>Rata-Rata Kualitas Klaster</dt>
                <dd class="wstat-value-row"><strong class="wstat-num">{{ $averageScore !== null ? number_format($averageScore, 1, ',', '.') : '—' }}</strong><span class="wstat-unit">/ 100</span></dd>
                <dd class="wstat-sub">Dari skor kualitas air terakhir</dd>
            </div>
        </dl>

        <div class="wadah-toolbar" id="pager-devices">
            <form class="wadah-search-box" role="search" method="GET" action="{{ route('perangkat.index') }}">
                <input class="wadah-search-input" name="q" aria-label="Cari perangkat" type="search" value="{{ $search }}" placeholder="Cari wadah atau lokasi…" maxlength="120">
                <button type="submit" aria-label="Cari"><img src="{{ asset('images/figma/search.svg') }}" alt=""></button>
            </form>
            <div class="wadah-toolbar-right">
                @if ($search !== '')
                    <a class="wadah-filter-link" href="{{ route('perangkat.index') }}">Hapus pencarian</a>
                @endif
                <span class="wadah-count-info">Menampilkan {{ $records->count() }} dari {{ $records->total() }} perangkat</span>
            </div>
        </div>
        @endif

        <div class="wadah-cards-grid">
            @foreach ($records as $record)
                @php
                    $device = $record['device'];
                    $status = $record['status'];
                    $log = $device->sensor_profile !== 'ds18b20' ? $device->latestSensorLog : null;
                @endphp
                @include('partials.wadah-list-card', [
                    'url' => route('dashboard', ['device' => $device->kode_unit]),
                    'code' => $device->kode_unit,
                    'name' => $device->nama,
                    'location' => $device->lokasi ?: 'Lokasi belum ditetapkan',
                    'state' => $status['state'],
                    'stateLabel' => $status['label'],
                    'readingLabel' => $device->sensor_profile === 'ds18b20' ? 'Sensor suhu DS18B20' : 'Skor Kualitas Air Terakhir',
                    'reading' => $device->sensor_profile === 'ds18b20'
                        ? $status['active_sensors'].' / 1 aktif'
                        : ($log?->skor_fuzzy !== null ? number_format($log->skor_fuzzy, 1, ',', '.') : '—'),
                    'quality' => $log?->skor_fuzzy !== null ? $log->status_fuzzy : null,
                    'updated' => $log?->recorded_at?->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i T') ?? $status['last_seen'],
                ])
            @endforeach
        </div>

        @if ($records->isEmpty() && $search !== '')
            <section class="module-empty">
                <div>
                    <h2>Tidak ada perangkat yang cocok</h2>
                    <p>Coba kata kunci lain atau hapus pencarian.</p>
                </div>
            </section>
        @endif

        <x-pager :rows="$records" label="Halaman perangkat" />
    </div>
@endsection

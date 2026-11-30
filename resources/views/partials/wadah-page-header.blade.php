@php
    $hdrDevice = $selectedDevice ?? null;
    $hdrRole = ($userRole ?? session('user_role', 'teknisi')) === 'teknisi' ? 'TEKNISI' : 'NELAYAN';
    $hdrUnread = $selectedUnreadCount ?? $unreadNotifCount ?? 0;
    $hdrSwitchRoute = $switchRoute ?? Route::currentRouteName() ?: 'dashboard';
    $hdrQual = strtoupper($hdrDevice['kualitas'] ?? 'BAIK');
    $hdrBadgeClass = match ($hdrQual) {
        'SANGAT BAIK', 'BAIK' => 'hdsp-badge-good',
        'KURANG BAIK'         => 'hdsp-badge-warn',
        'BURUK'               => 'hdsp-badge-bad',
        default               => 'hdsp-badge-good',
    };
@endphp

<header class="page-head figma-page-head">
    <div class="wadah-detail-breadcrumb">
        <a href="{{ route('dashboard') }}" class="wdb-link">Perangkat Saya</a>
        @if ($hdrDevice)
            <span class="wdb-sep">&rsaquo;</span>
            <a href="{{ route('dashboard', ['device' => $hdrDevice['id']]) }}" class="wdb-device">{{ Str::limit($hdrDevice['nama'], 28) }}</a>
            <span class="wdb-sep">&rsaquo;</span>
            <span class="wdb-current">{{ $breadcrumbCurrent ?? $pageTitle ?? 'Dashboard Wadah' }}</span>
        @endif
    </div>

    <div class="figma-head-row">
        <div class="figma-head-left">
            <h1 class="figma-head-title">
                {{ $pageTitle ?? 'Dashboard Wadah' }}@if ($hdrDevice) &mdash; {{ $hdrDevice['nama'] }}@endif
            </h1>
            <div class="figma-head-meta">
                <span class="badge-role-pill">{{ $hdrRole }}</span>
                @if ($hdrDevice)
                    <span class="combined-telemetry-pill">
                        <span class="ctp-item"><i class="bi bi-wifi"></i> {{ $hdrDevice['rssi'] ?? '-68 dBm' }}</span>
                        <span class="ctp-sep">&middot;</span>
                        <span class="ctp-item"><i class="bi bi-clock"></i> {{ $hdrDevice['uptime'] ?? '3h 3j' }} &middot; {{ $hdrDevice['firmware'] ?? 'v2.4.1-esp32' }}</span>
                    </span>
                @endif
            </div>
        </div>

        <div class="wadah-head-actions">
            <button type="button" class="btn-notif-bell {{ ($bellActive ?? false) ? 'btn-notif-bell-active' : '' }}" title="Pusat Notifikasi ({{ $hdrUnread }} Belum Dikonfirmasi)">
                <i class="bi {{ ($bellActive ?? false) ? 'bi-bell-fill' : 'bi-bell' }}"></i>
                @if ($hdrUnread > 0)
                    <span class="notif-badge-dot">{{ $hdrUnread }}</span>
                @endif
            </button>

            @if ($hdrDevice && !empty($devices))
                <div class="header-device-selector-pill">
                    <i class="bi bi-layers hdsp-icon"></i>
                    <span class="hdsp-name">{{ Str::limit($hdrDevice['nama'], 24) }}</span>
                    <span class="hdsp-badge {{ $hdrBadgeClass }}">{{ $hdrQual }}</span>
                    <i class="bi bi-chevron-down hdsp-chevron"></i>
                    <select class="hdsp-select" onchange="window.location.href='{{ route($hdrSwitchRoute) }}?device=' + encodeURIComponent(this.value)" title="Pilih Wadah Budidaya">
                        @foreach ($devices as $dev)
                            <option value="{{ $dev['id'] }}" {{ $dev['id'] === $hdrDevice['id'] ? 'selected' : '' }}>
                                {{ $dev['nama'] }} ({{ $dev['id'] }})
                            </option>
                        @endforeach
                    </select>
                </div>
            @endif
        </div>
    </div>

    @if (!empty($pageSubtitle))
        <p class="figma-head-subtitle">{{ $pageSubtitle }}</p>
    @endif
</header>

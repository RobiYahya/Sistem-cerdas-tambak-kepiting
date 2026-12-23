@php
    $hdrDevice = $selectedDevice ?? null;
    $hdrUnread = $selectedUnreadCount ?? $unreadNotifCount ?? 0;
@endphp

<header class="page-head figma-page-head">
    <div class="wadah-detail-breadcrumb">
        <a href="{{ route('perangkat.index') }}" class="wdb-link">Perangkat Saya</a>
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
                {{ $pageTitle ?? 'Dashboard Wadah' }}
            </h1>
            @if (!empty($pageSubtitle))
                <p class="figma-head-subtitle">{{ $pageSubtitle }}</p>
            @endif
            @if (($dashboardHeading ?? false) && $hdrDevice)
                <div class="figma-head-meta">
                    <span class="wadah-connection-meta">
                        <img src="{{ asset('images/figma/wifi.svg') }}" alt=""> <span data-dashboard-connection>Menunggu status koneksi</span>
                    </span>
                </div>
            @endif
        </div>

        <div class="wadah-head-actions">
            <button type="button" class="btn-notif-bell {{ ($bellActive ?? false) ? 'btn-notif-bell-active' : '' }}" title="Pusat Notifikasi ({{ $hdrUnread }} Belum Dikonfirmasi)">
                <i class="bi bi-bell" aria-hidden="true"></i>
                @if ($hdrUnread > 0)
                    <span class="notif-badge-dot">{{ $hdrUnread }}</span>
                @endif
            </button>

            @if ($hdrDevice)
                <span class="current-device-name">{{ $hdrDevice['nama'] }}</span>
            @endif
        </div>
    </div>

</header>

<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#163329">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="AquaCrab">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/icons/apple-touch-icon.png">
    <title>@yield('title', 'AquaCrab') - IoT Monitoring System</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('css/aquacrab.css') }}?v={{ @filemtime(public_path('css/aquacrab.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('css/figma-pages.css') }}?v={{ @filemtime(public_path('css/figma-pages.css')) ?: time() }}">
    @stack('styles')
</head>
<body>
<div class="app">

    @php
        $activeRole = $userRole ?? session('user_role', 'teknisi');
        $isTeknisiRole = ($activeRole === 'teknisi');
        $userName = $isTeknisiRole ? 'operator_tambak' : 'pak_robi_nelayan';
        $userEmail = $isTeknisiRole ? 'budi.santoso@aquacrab.io' : 'robi.petambak@aquacrab.io';
        $userAvatar = $isTeknisiRole ? 'TK' : 'NL';
        $roleLabel = $isTeknisiRole ? 'TEKNISI' : 'NELAYAN';
        $currentDev = $selectedDevice ?? null;
        $badgeNotif = $selectedUnreadCount ?? $unreadNotifCount ?? 0;
        $devParam = $currentDev ? ['device' => $currentDev['id']] : [];
    @endphp

    {{-- ========== OVERLAY SIDEBAR MOBILE ========== --}}
    <div class="mobile-sidebar-overlay" id="mobileSidebarOverlay"></div>

    {{-- ========== SIDEBAR SESUAI FIGMA (DRAWER DI HP) ========== --}}
    <aside class="sidebar" id="appSidebar">
        <div class="sidebar-top">
            <div class="brand">
                <div class="brand-logo">A</div>
                <div style="min-width:0; flex:1;">
                    <div class="brand-title-wrap">
                        <span class="brand-name">AquaCrab</span>
                        <span class="brand-ver-badge">v2.4</span>
                    </div>
                    <div class="brand-sub">IOT MONITORING SYSTEM</div>
                </div>
                <button type="button" class="sidebar-mobile-close" id="btnCloseMobileSidebar" aria-label="Tutup menu">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            @if ($currentDev)
                <div class="sidebar-device-box">
                    <a href="{{ route('dashboard') }}" class="btn-sidebar-back" title="Kembali ke Daftar Perangkat">
                        <i class="bi bi-arrow-left"></i>
                        <span>Kembali ke Perangkat</span>
                    </a>

                    <div class="sidebar-device-divider"></div>

                    <div class="sadc-top">
                        <span class="sadc-lbl">Wadah Aktif:</span>
                        <span class="sadc-status-{{ $currentDev['status'] === 'online' ? 'online' : 'offline' }}">
                            <i class="dot"></i> {{ strtoupper($currentDev['status']) }}
                        </span>
                    </div>

                    <div class="sidebar-active-device-card" title="Klik untuk beralih jerigen budidaya">
                        <div class="sadc-name-row">
                            <strong class="sadc-name">{{ Str::limit($currentDev['nama'], 21) }}</strong>
                            <i class="bi bi-chevron-down sadc-chevron"></i>
                        </div>
                        <div class="sadc-meta-row">
                            <span class="sadc-code">{{ $currentDev['id'] }}</span>
                            <span class="sadc-dot">&middot;</span>
                            <span class="sadc-skor">Skor {{ number_format((float) ($currentDev['indeks'] ?? 78.6), 1, ',', '.') }}</span>
                        </div>
                        <select class="sadc-select-overlay" onchange="window.location.href='{{ route(Route::currentRouteName() ?: 'dashboard') }}?device=' + encodeURIComponent(this.value)" title="Pilih Jerigen Budidaya">
                            @foreach ($devices ?? [] as $dev)
                                <option value="{{ $dev['id'] }}" {{ $dev['id'] === $currentDev['id'] ? 'selected' : '' }}>
                                    {{ $dev['nama'] }} ({{ $dev['id'] }})
                                </option>
                            @endforeach
                        </select>
                    </div>
                </div>

                {{-- MONITORING WADAH --}}
                <div class="sidebar-nav-group">
                    <span class="sidebar-nav-heading">MONITORING WADAH</span>
                    <nav class="menu">
                        <a href="{{ route('dashboard', $devParam) }}" class="menu-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                            <i class="bi bi-grid-fill"></i>
                            <span>Dashboard Wadah</span>
                        </a>
                        <a href="{{ route('inferensi-fuzzy', $devParam) }}" class="menu-item {{ request()->routeIs('inferensi-fuzzy') ? 'active' : '' }}">
                            <i class="bi bi-water"></i>
                            <span>Analisis Kualitas Air</span>
                        </a>
                        <a href="{{ route('riwayat-sensor', $devParam) }}" class="menu-item {{ request()->routeIs('riwayat-sensor') ? 'active' : '' }}">
                            <i class="bi bi-file-earmark-text"></i>
                            <span>Riwayat &amp; Laporan</span>
                        </a>
                        <a href="{{ route('notifikasi-wadah', $devParam) }}" class="menu-item menu-item-badge {{ request()->routeIs('notifikasi-wadah', 'notifikasi-alarm') ? 'active' : '' }}">
                            <i class="bi bi-bell"></i>
                            <span>Notifikasi Wadah</span>
                            <span class="menu-badge-red" id="sidebarNotifBadge">{{ $badgeNotif }}</span>
                        </a>
                    </nav>
                </div>

                {{-- Tampilan App Android (PWA) sesuai Figma --}}
                <a href="{{ route('mobile-app', $devParam) }}" class="sidebar-pwa-preview-btn {{ request()->routeIs('mobile-app') ? 'active' : '' }}">
                    <i class="bi bi-phone"></i>
                    <div>
                        <span>Tampilan App</span>
                        <span>Android (PWA)</span>
                    </div>
                </a>

                {{-- KENDALI & INFERENSI --}}
                <div class="sidebar-nav-group">
                    <span class="sidebar-nav-heading">KENDALI &amp; INFERENSI</span>
                    <nav class="menu">
                        <a href="{{ route('kontrol-aktuator', $devParam) }}" class="menu-item {{ request()->routeIs('kontrol-aktuator') ? 'active' : '' }}">
                            <i class="bi bi-sliders"></i>
                            <span>Kontrol Aktuator</span>
                        </a>
                        <a href="{{ route('analisis-fuzzy-detail', $devParam) }}" class="menu-item {{ request()->routeIs('analisis-fuzzy-detail') ? 'active' : '' }}">
                            <i class="bi bi-bezier2"></i>
                            <span>Analisis Fuzzy Detail</span>
                        </a>
                    </nav>
                </div>

                {{-- KONFIGURASI & KALIBRASI (KHUSUS TEKNISI) --}}
                @if ($isTeknisiRole)
                    <div class="sidebar-nav-group">
                        <span class="sidebar-nav-heading">KONFIGURASI &amp; KALIBRASI</span>
                        <nav class="menu">
                            <a href="{{ route('kalibrasi-sensor', $devParam) }}" class="menu-item {{ request()->routeIs('kalibrasi-sensor') && !request()->boolean('diagnostik') ? 'active' : '' }}">
                                <i class="bi bi-bullseye"></i>
                                <span>Kalibrasi Sensor</span>
                            </a>
                            <a href="{{ route('pengaturan', $devParam) }}" class="menu-item {{ request()->routeIs('pengaturan') ? 'active' : '' }}">
                                <i class="bi bi-gear"></i>
                                <span>Konfigurasi Fuzzy</span>
                            </a>
                            <a href="{{ route('diagnostik-hardware', $devParam) }}#diagnostik-hardware" class="menu-item {{ request()->routeIs('diagnostik-hardware') || request()->boolean('diagnostik') ? 'active' : '' }}">
                                <i class="bi bi-cpu"></i>
                                <span>Diagnostik Hardware</span>
                            </a>
                        </nav>
                    </div>
                @endif

                {{-- AKUN PENGGUNA & SWITCH ROLE --}}
                <div class="sidebar-nav-group">
                    <span class="sidebar-nav-heading">AKUN PENGGUNA</span>
                    <div class="sidebar-mini-role-box">
                        <span class="suc-role-pill"><i class="dot"></i> {{ $roleLabel }}</span>
                        <a href="{{ route('switch-role') }}" class="suc-switch-role" title="Ganti Peran Teknisi / Nelayan">
                            <i class="bi bi-arrow-repeat"></i> Ganti Peran
                        </a>
                    </div>
                </div>

            @else
                {{-- MODE GLOBAL: PERANGKAT SAYA --}}
                <div class="sidebar-user-card">
                    <div class="suc-top">
                        <div class="suc-avatar">{{ $userAvatar }}</div>
                        <div class="suc-info">
                            <strong class="suc-name">{{ $userName }}</strong>
                            <span class="suc-email" title="{{ $userEmail }}">{{ $userEmail }}</span>
                        </div>
                    </div>
                    <div class="suc-bottom">
                        <span class="suc-role-pill"><i class="dot"></i> {{ $roleLabel }}</span>
                        <a href="{{ route('switch-role') }}" class="suc-switch-role" title="Beralih peran: Nelayan / Teknisi">
                            <i class="bi bi-arrow-repeat"></i> Ganti Peran
                        </a>
                    </div>
                </div>

                <div class="sidebar-nav-group">
                    <span class="sidebar-nav-heading">DAFTAR PERANGKAT</span>
                    <nav class="menu">
                        <a href="{{ route('dashboard') }}" class="menu-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
                            <i class="bi bi-hdd-network"></i>
                            <span>Perangkat Saya</span>
                        </a>
                    </nav>
                </div>

                <a href="{{ route('mobile-app') }}" class="sidebar-pwa-preview-btn {{ request()->routeIs('mobile-app') ? 'active' : '' }}">
                    <i class="bi bi-phone"></i>
                    <div>
                        <span>Tampilan App</span>
                        <span>Android (PWA)</span>
                    </div>
                </a>
            @endif
        </div>

        <div class="sidebar-bottom">
            <button type="button" class="sidebar-install-pwa-btn" id="btnInstallPwa" data-fallback-url="{{ route('mobile-app', $devParam) }}">
                <i class="bi bi-download"></i>
                <div>
                    <strong>Install Aplikasi AquaCrab</strong>
                    <span>(Android/PWA)</span>
                </div>
            </button>

            <div class="sidebar-iot-telemetry">
                <div class="sit-head">
                    <span class="sit-title">Telemetri IoT Live</span>
                    <span class="sit-badge">LIVE</span>
                </div>
                <div class="sit-meta">MQTT &bull; TLS 1.3 &bull; 24ms</div>
            </div>

            <a href="{{ route('logout') }}" class="sidebar-logout-link" title="Keluar Sesi">
                <i class="bi bi-box-arrow-right"></i>
                <span>Keluar Sesi</span>
            </a>
        </div>
    </aside>

    {{-- ========== TOP BAR MOBILE (LAYAR HP & MODE STANDALONE PWA) ========== --}}
    <header class="mobile-top-bar">
        <div class="mobile-top-brand">
            <button type="button" class="mobile-menu-trigger" id="btnOpenMobileSidebar" aria-label="Buka menu navigasi">
                <i class="bi bi-list"></i>
            </button>
            <a href="{{ $currentDev ? route('dashboard', $devParam) : route('dashboard') }}" class="mobile-brand-link">
                <div class="brand-logo-mini">A</div>
                <div>
                    <span class="mobile-brand-title">AquaCrab</span>
                    <span class="mobile-brand-sub">{{ $currentDev ? $currentDev['id'] . ' · ' . strtoupper($currentDev['status']) : 'IoT Monitoring' }}</span>
                </div>
            </a>
        </div>
        <div class="mobile-top-actions">
            <button type="button" class="mobile-top-icon-btn btn-install-pwa-trigger" title="Install Aplikasi ke HP">
                <i class="bi bi-download"></i>
            </button>
            <button type="button" class="mobile-top-icon-btn btn-notif-bell" title="Notifikasi">
                <i class="bi bi-bell"></i>
                @if ($badgeNotif > 0)
                    <span class="notif-badge-dot mobile-top-badge">{{ $badgeNotif }}</span>
                @endif
            </button>
            <a href="{{ route('switch-role') }}" class="mobile-status-dot" title="Ganti Peran">
                <i class="dot"></i> {{ $roleLabel }}
            </a>
        </div>
    </header>

    {{-- ========== KONTEN UTAMA ========== --}}
    <main class="content">
        @if (session('pesan_warning'))
            <div class="flash-banner flash-warning">
                <i class="bi bi-exclamation-circle-fill"></i>
                <span>{{ session('pesan_warning') }}</span>
            </div>
        @endif

        @if (session('pesan_sukses'))
            <div class="flash-banner flash-success">
                <i class="bi bi-check-circle-fill"></i>
                <span>{{ session('pesan_sukses') }}</span>
            </div>
        @endif

        @if ($errors->any())
            <div class="flash-banner flash-warning">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        @yield('content')
    </main>

    {{-- ========== BOTTOM NAV (KHUSUS LAYAR HP / PWA) ========== --}}
    <nav class="mobile-nav">
        <a href="{{ $currentDev ? route('dashboard', $devParam) : route('dashboard') }}" class="mobile-nav-item {{ request()->routeIs('dashboard') ? 'active' : '' }}">
            <i class="bi bi-grid-fill"></i>
            <span>Beranda</span>
        </a>
        <a href="{{ route('inferensi-fuzzy', $devParam) }}" class="mobile-nav-item {{ request()->routeIs('inferensi-fuzzy', 'analisis-fuzzy-detail') ? 'active' : '' }}">
            <i class="bi bi-bezier2"></i>
            <span>Fuzzy</span>
        </a>
        <a href="{{ route('kontrol-aktuator', $devParam) }}" class="mobile-nav-item {{ request()->routeIs('kontrol-aktuator') ? 'active' : '' }}">
            <i class="bi bi-sliders"></i>
            <span>Kontrol</span>
        </a>
        <a href="{{ route('riwayat-sensor', $devParam) }}" class="mobile-nav-item {{ request()->routeIs('riwayat-sensor') ? 'active' : '' }}">
            <i class="bi bi-clock-history"></i>
            <span>Riwayat</span>
        </a>
        <a href="{{ route('notifikasi-wadah', $devParam) }}" class="mobile-nav-item {{ request()->routeIs('notifikasi-wadah') ? 'active' : '' }}" style="position:relative;">
            <i class="bi bi-bell"></i>
            <span>Alarm</span>
            @if ($badgeNotif > 0)
                <em class="mobile-nav-badge notif-badge-dot">{{ $badgeNotif }}</em>
            @endif
        </a>
        <a href="{{ route('mobile-app', array_merge($devParam, ['standalone' => 1])) }}" class="mobile-nav-item {{ request()->routeIs('mobile-app') ? 'active' : '' }}">
            <i class="bi bi-phone"></i>
            <span>Mode HP</span>
        </a>
    </nav>

    {{-- ========== MODAL PANDUAN INSTALL PWA (ANDROID & iOS) ========== --}}
    <div class="ka-modal-backdrop" id="modalInstallPwa" aria-hidden="true">
        <div class="ka-modal" style="max-width: 440px; width: 92%; text-align: left;" role="dialog" aria-modal="true">
            <div style="display:flex; align-items:center; gap:12px; margin-bottom:14px;">
                <img src="/icons/icon-192.png" alt="AquaCrab" width="48" height="48" style="border-radius:12px; flex-shrink:0;">
                <div>
                    <h3 style="margin:0; font-size:17px;">Install Aplikasi AquaCrab di HP</h3>
                    <p style="margin:2px 0 0; font-size:12px; color:#64748b;">Akses layar penuh seperti aplikasi Android/iOS asli</p>
                </div>
            </div>

            <div style="background:#f8fafc; border:1px solid #e2e8f0; border-radius:14px; padding:12px 14px; font-size:12.5px; color:#334155; display:flex; flex-direction:column; gap:10px; margin-bottom:16px;">
                <div>
                    <strong style="color:#0f172a; display:block; margin-bottom:2px;"><i class="bi bi-android2" style="color:#16a34a;"></i> Android (Chrome / Edge):</strong>
                    Ketuk ikon menu <strong>&#8942; (titik tiga)</strong> di pojok kanan atas browser, lalu pilih <strong>"Tambahkan ke layar utama"</strong> atau <strong>"Install aplikasi"</strong>.
                </div>
                <div style="border-top:1px dashed #cbd5e1; padding-top:8px;">
                    <strong style="color:#0f172a; display:block; margin-bottom:2px;"><i class="bi bi-apple" style="color:#0f172a;"></i> iPhone / iPad (Safari):</strong>
                    Ketuk tombol <strong>Bagikan (Share <i class="bi bi-box-arrow-up"></i>)</strong> di bagian bawah layar, lalu pilih <strong>"Tambah ke Layar Utama (Add to Home Screen)"</strong>.
                </div>
                <div style="border-top:1px dashed #cbd5e1; padding-top:8px; font-size:11.5px; color:#64748b;">
                    <i class="bi bi-wifi"></i> Membuka dari HP di jaringan Wi-Fi yang sama: jalankan <code>php artisan serve --host=0.0.0.0 --port=8000</code> lalu akses IP laptop Anda dari browser HP.
                </div>
            </div>

            <div class="ka-modal-actions" style="display:flex; gap:8px; justify-content:flex-end;">
                <button type="button" class="ka-btn-cancel" id="btnCloseInstallModal">Tutup</button>
                <a href="{{ route('mobile-app', array_merge($devParam, ['standalone' => 1])) }}" class="ka-btn-confirm" style="text-decoration:none; display:inline-flex; align-items:center; gap:6px;">
                    <i class="bi bi-phone"></i> Buka Mode App HP
                </a>
            </div>
        </div>
    </div>

    {{-- ========== NOTIFICATION DRAWER (DINAMIS DARI DATABASE) ========== --}}
    <div class="notif-drawer-overlay" id="notifDrawerOverlay"></div>
    <aside class="notif-drawer" id="notifDrawer" role="dialog" aria-label="Notifikasi & Peringatan">
        <div class="nd-header">
            <div class="nd-header-left">
                <i class="bi bi-bell nd-bell-icon"></i>
                <div>
                    <h3 class="nd-title">Notifikasi &amp; Peringatan</h3>
                    <p class="nd-subtitle" id="ndSubtitle">{{ $unreadNotifCount ?? 0 }} belum dikonfirmasi</p>
                </div>
            </div>
            <button class="nd-close-btn" id="notifDrawerClose" title="Tutup">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="nd-tabs">
            <button class="nd-tab active" data-filter="all">Semua</button>
            <button class="nd-tab" data-filter="kritis">Kritis</button>
            <button class="nd-tab" data-filter="tinggi">Tinggi</button>
            <button class="nd-tab" data-filter="sedang">Sedang</button>
            <div class="nd-tab-spacer"></div>
            <button class="nd-mark-all" id="ndMarkAll" title="Tandai semua selesai">
                <i class="bi bi-check2-all"></i> Tandai Selesai
            </button>
        </div>

        <div class="nd-list" id="ndList">
            @forelse ($drawerNotifs ?? [] as $dn)
                @php
                    $dnPrio = strtolower($dn->prioritas);
                    $dnPending = $dn->status_konfirmasi === 'pending';
                    $dnClass = in_array($dnPrio, ['kritis', 'tinggi']) ? 'nd-item-high' : 'nd-item-medium';
                @endphp
                <article class="nd-item {{ $dnClass }} {{ !$dnPending ? 'nd-item-done' : '' }}"
                         data-id="{{ $dn->id }}"
                         data-filter="{{ $dnPrio }}"
                         data-status="{{ $dnPending ? 'pending' : 'done' }}">
                    <div class="nd-item-left">
                        @if (in_array($dnPrio, ['kritis', 'tinggi']))
                            <i class="bi bi-exclamation-triangle-fill nd-icon-high"></i>
                        @else
                            <i class="bi bi-info-circle-fill nd-icon-medium"></i>
                        @endif
                    </div>
                    <div class="nd-item-body">
                        <div class="nd-item-top">
                            <strong class="nd-item-title">{{ $dn->judul }}</strong>
                            <span class="nd-item-time">{{ $dn->triggered_at ? $dn->triggered_at->diffForHumans() : 'Baru saja' }}</span>
                        </div>
                        <p class="nd-item-desc">{{ $dn->pesan }}</p>
                        <div class="nd-item-footer">
                            <span class="nd-item-device">{{ $dn->jerigen?->nama ?? 'Unit Bioreaktor' }}</span>
                            @if ($dnPending)
                                <button class="nd-btn-confirm" data-nd-confirm data-id="{{ $dn->id }}">Konfirmasi</button>
                            @else
                                <span class="nd-btn-done"><i class="bi bi-check-circle-fill"></i> Selesai</span>
                            @endif
                        </div>
                    </div>
                </article>
            @empty
                <div style="padding: 32px 16px; text-align: center; color: #64748b; font-size: 13px;">
                    Belum ada notifikasi tercatat.
                </div>
            @endforelse
        </div>

        <div class="nd-footer">
            <i class="bi bi-cpu nd-footer-icon"></i>
            <span>Routing otomatis Push, Telegram Bot API &amp; WhatsApp Gateway</span>
        </div>
    </aside>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.3/dist/chart.umd.min.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // Register Service Worker untuk PWA
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/sw.js').catch(function () {});
    }

    // Install PWA Handler + Mobile Sidebar Drawer
    let deferredPrompt = null;
    const modalInstallPwa = document.getElementById('modalInstallPwa');
    window.addEventListener('beforeinstallprompt', function (e) {
        e.preventDefault();
        deferredPrompt = e;
    });

    function triggerInstallPwa() {
        if (deferredPrompt) {
            deferredPrompt.prompt();
            deferredPrompt.userChoice.finally(function () { deferredPrompt = null; });
        } else if (modalInstallPwa) {
            modalInstallPwa.classList.add('ka-modal-open');
        }
    }

    document.getElementById('btnInstallPwa')?.addEventListener('click', triggerInstallPwa);
    document.querySelectorAll('.btn-install-pwa-trigger').forEach(function (btn) {
        btn.addEventListener('click', triggerInstallPwa);
    });
    document.getElementById('btnCloseInstallModal')?.addEventListener('click', function () {
        modalInstallPwa?.classList.remove('ka-modal-open');
    });
    modalInstallPwa?.addEventListener('click', function (e) {
        if (e.target === modalInstallPwa) modalInstallPwa.classList.remove('ka-modal-open');
    });

    // Mobile Sidebar Navigation Drawer
    const appSidebar = document.getElementById('appSidebar');
    const mobileSidebarOverlay = document.getElementById('mobileSidebarOverlay');
    function openMobileSidebar() {
        appSidebar?.classList.add('mobile-open');
        mobileSidebarOverlay?.classList.add('open');
        document.body.style.overflow = 'hidden';
    }
    function closeMobileSidebar() {
        appSidebar?.classList.remove('mobile-open');
        mobileSidebarOverlay?.classList.remove('open');
        document.body.style.overflow = '';
    }
    document.getElementById('btnOpenMobileSidebar')?.addEventListener('click', openMobileSidebar);
    document.getElementById('btnCloseMobileSidebar')?.addEventListener('click', closeMobileSidebar);
    mobileSidebarOverlay?.addEventListener('click', closeMobileSidebar);

    // Notification Drawer
    const drawer   = document.getElementById('notifDrawer');
    const overlay  = document.getElementById('notifDrawerOverlay');
    const closeBtn = document.getElementById('notifDrawerClose');
    const ndList   = document.getElementById('ndList');
    const ndSubtitle = document.getElementById('ndSubtitle');

    function openDrawer() {
        if (!drawer) return;
        drawer.classList.add('open');
        overlay.classList.add('open');
        document.body.style.overflow = 'hidden';
    }

    function closeDrawer() {
        if (!drawer) return;
        drawer.classList.remove('open');
        overlay.classList.remove('open');
        document.body.style.overflow = '';
    }

    document.querySelectorAll('.btn-notif-bell').forEach(function (bell) {
        bell.addEventListener('click', function (e) {
            e.preventDefault();
            openDrawer();
        });
    });

    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (overlay) overlay.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') closeDrawer();
    });

    document.querySelectorAll('.nd-tab').forEach(function (tab) {
        tab.addEventListener('click', function () {
            document.querySelectorAll('.nd-tab').forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            const filter = this.dataset.filter;
            document.querySelectorAll('#ndList .nd-item').forEach(function (item) {
                item.style.display = (filter === 'all' || item.dataset.filter === filter) ? '' : 'none';
            });
        });
    });

    function updateSubtitle() {
        const n = document.querySelectorAll('#ndList .nd-item[data-status="pending"]').length;
        if (ndSubtitle) ndSubtitle.textContent = n > 0 ? n + ' belum dikonfirmasi' : 'Semua sudah dikonfirmasi';
        document.querySelectorAll('.notif-badge-dot, #sidebarNotifBadge').forEach(function (badge) {
            badge.textContent = n;
            if (badge.classList.contains('notif-badge-dot')) {
                badge.style.display = n === 0 ? 'none' : '';
            }
        });
    }

    function confirmDrawerItem(item) {
        if (!item || item.dataset.status === 'done') return;
        const id = item.dataset.id;
        item.dataset.status = 'done';
        const btn = item.querySelector('[data-nd-confirm]');
        if (btn) {
            btn.outerHTML = '<span class="nd-btn-done"><i class="bi bi-check-circle-fill"></i> Selesai</span>';
        }
        item.classList.add('nd-item-done');
        updateSubtitle();

        if (id) {
            fetch('/notifikasi-wadah/konfirmasi/' + encodeURIComponent(id), {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            }).catch(function () {});
        }
    }

    if (ndList) {
        ndList.addEventListener('click', function (e) {
            const btn = e.target.closest('[data-nd-confirm]');
            if (btn) confirmDrawerItem(btn.closest('.nd-item'));
        });
    }

    const ndMarkAll = document.getElementById('ndMarkAll');
    if (ndMarkAll) {
        ndMarkAll.addEventListener('click', function () {
            document.querySelectorAll('#ndList .nd-item[data-status="pending"]').forEach(confirmDrawerItem);
            fetch('/notifikasi-wadah/konfirmasi-semua', {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            }).catch(function () {});
        });
    }
});
</script>
@stack('scripts')
</body>
</html>

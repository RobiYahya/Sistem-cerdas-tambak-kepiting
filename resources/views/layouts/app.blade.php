<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="session-status" content="{{ route('session.status') }}">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <meta name="theme-color" content="#173328">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-status-bar-style" content="black-translucent">
    <meta name="apple-mobile-web-app-title" content="AquaCrab">
    @include('partials.pwa-assets')
    <title>@yield('title', 'Pemantauan IoT') · AquaCrab</title>


    <link rel="stylesheet" href="{{ asset('css/aquacrab.css') }}?v={{ @filemtime(public_path('css/aquacrab.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('css/figma-pages.css') }}?v={{ @filemtime(public_path('css/figma-pages.css')) ?: time() }}">
    @vite('resources/css/aquacrab.css')
    @stack('styles')
    <link rel="stylesheet" href="{{ asset('css/design-system.css') }}?v={{ filemtime(public_path('css/design-system.css')) }}">
</head>
<body>
<a class="skip-link" href="#main-content">Langsung ke konten</a>
<div class="app">

    @php
        $isTeknisiRole = ($userRole ?? session('user_role')) === 'teknisi';
        $roleLabel = $isTeknisiRole ? 'Teknisi' : 'Nelayan';
        $currentDev = $selectedDevice ?? null;
        $badgeNotif = $unreadNotifCount ?? 0;
        $dashboardLink = $currentDev ? route('dashboard', ['device' => $currentDev['id']]) : route('perangkat.index');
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
                    </div>
                    <div class="brand-sub">Pemantauan Budidaya</div>
                </div>
                <button type="button" class="sidebar-mobile-close" id="btnCloseMobileSidebar" aria-label="Tutup menu">
                    <i class="bi bi-x-lg"></i>
                </button>
            </div>

            @if ($currentDev)
                <a class="sidebar-device-back" href="{{ route('perangkat.index') }}">
                    <i class="bi bi-arrow-left" aria-hidden="true"></i><span>Kembali ke Perangkat</span>
                </a>
                <div class="sidebar-current-device">
                    <span class="sidebar-current-code">{{ $currentDev['id'] }}</span>
                    <span class="sidebar-current-name">{{ $currentDev['nama'] }}</span>
                </div>
            @endif

            <div class="sidebar-nav-group">
                <span class="sidebar-nav-heading">Utama</span>
                <nav class="menu" aria-label="Utama">
                    @foreach ([
                        ['dashboard', 'Dashboard', 'grid'],
                        ['perangkat.index', 'Perangkat Saya', 'hdd-network'],
                        ['analisis-kualitas-air', 'Analisis Kualitas Air', 'activity'],
                        ['riwayat-sensor', 'Riwayat & Laporan', 'clock-history'],
                        ['notifikasi-wadah', 'Notifikasi', 'bell'],
                    ] as [$itemRoute, $label, $icon])
                        @continue(($currentDev !== null) === ($itemRoute === 'perangkat.index'))
                        @php
                            $navParams = $itemRoute === 'perangkat.index' ? [] : $devParam;
                            $active = $itemRoute === 'perangkat.index'
                                ? request()->routeIs('perangkat.*')
                                : request()->routeIs($itemRoute);
                        @endphp
                        <a href="{{ route($itemRoute, $navParams) }}" class="menu-item {{ $active ? 'active' : '' }}" @if($active) aria-current="page" @endif>
                            <i class="bi bi-{{ $icon }}" aria-hidden="true"></i><span>{{ $label }}</span>
                            @if ($itemRoute === 'notifikasi-wadah' && $badgeNotif > 0)
                                <span class="menu-badge-red" id="sidebarNotifBadge">{{ $badgeNotif }}</span>
                            @endif
                        </a>
                    @endforeach
                </nav>
            </div>

            @if ($currentDev)
            <div class="sidebar-nav-group">
                <span class="sidebar-nav-heading">Teknis</span>
                <nav class="menu" aria-label="Teknis">
                    <a href="{{ route('diagnostik-kalibrasi', $devParam) }}" class="menu-item {{ request()->routeIs('diagnostik-kalibrasi') ? 'active' : '' }}">
                        <i class="bi bi-crosshair" aria-hidden="true"></i><span>Diagnostik &amp; Kalibrasi</span>
                    </a>
                    @if ($isTeknisiRole && $currentDev)
                        <a href="{{ route('kontrol-aktuator', $devParam) }}" class="menu-item {{ request()->routeIs('kontrol-aktuator') ? 'active' : '' }}">
                            <i class="bi bi-sliders2" aria-hidden="true"></i><span>Kontrol Aktuator</span>
                        </a>
                        <a href="{{ route('pengaturan', $devParam) }}" class="menu-item {{ request()->routeIs('pengaturan') ? 'active' : '' }}">
                            <i class="bi bi-gear" aria-hidden="true"></i><span>Pengaturan Sistem</span>
                        </a>
                    @endif
                </nav>
            </div>

            @endif

            <div class="sidebar-nav-group">
                <span class="sidebar-nav-heading">Akun</span>
                <nav class="menu" aria-label="Akun">
                    <a href="{{ route('mobile-app') }}" class="menu-item {{ request()->routeIs('mobile-app') ? 'active' : '' }}">
                        <i class="bi bi-download" aria-hidden="true"></i><span>Instal AquaCrab</span>
                    </a>
                </nav>
            </div>
        </div>

        <div class="sidebar-bottom">
            <a href="{{ route('profil') }}" class="suc-top" @if(request()->routeIs('profil')) aria-current="page" @endif>
                <span class="suc-avatar">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <span class="suc-info"><span class="suc-name">{{ auth()->user()->name }}</span><span>Profil · {{ $roleLabel }}</span></span>
                <i class="bi bi-chevron-right" aria-hidden="true"></i>
            </a>
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <button type="submit" class="sidebar-logout-link">
                    <i class="bi bi-box-arrow-right" aria-hidden="true"></i><span>Keluar</span>
                </button>
            </form>
        </div>
    </aside>

    {{-- ========== TOP BAR MOBILE (LAYAR HP & MODE STANDALONE PWA) ========== --}}
    <header class="mobile-top-bar">
        <div class="mobile-top-brand">
            <button type="button" class="mobile-menu-trigger" id="btnOpenMobileSidebar" aria-label="Buka menu navigasi" aria-controls="appSidebar" aria-expanded="false">
                <i class="bi bi-list"></i>
            </button>
            <a href="{{ $dashboardLink }}" class="mobile-brand-link">
                <div class="brand-logo-mini">A</div>
                <div>
                    <span class="mobile-brand-title">AquaCrab</span>
                    <span class="mobile-brand-sub">{{ $currentDev['nama'] ?? 'Budidaya' }}</span>
                </div>
            </a>
        </div>
        <div class="mobile-top-actions">
            <button type="button" class="mobile-top-icon-btn btn-notif-bell" title="Notifikasi">
                <i class="bi bi-bell"></i>
                @if ($badgeNotif > 0)
                    <span class="notif-badge-dot mobile-top-badge">{{ $badgeNotif }}</span>
                @endif
            </button>
            <span class="mobile-status-dot"><i class="dot"></i> {{ $roleLabel }}</span>
        </div>
    </header>

    {{-- ========== KONTEN UTAMA ========== --}}
    <main class="content" id="main-content">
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

        @if ($errors->any() && old('_device_form') !== 'create')
            <div class="flash-banner flash-warning">
                <i class="bi bi-exclamation-triangle-fill"></i>
                <span>{{ $errors->first() }}</span>
            </div>
        @endif

        @yield('content')
    </main>

    {{-- ========== BOTTOM NAV (KHUSUS LAYAR HP / PWA) ========== --}}
    <nav class="mobile-nav" aria-label="Navigasi utama">
        @if ($currentDev)
        <a href="{{ $dashboardLink }}" class="mobile-nav-item {{ request()->routeIs('dashboard', 'dashboard.prototype') ? 'active' : '' }}">
            <i class="bi bi-grid-fill"></i>
            <span>Beranda</span>
        </a>
        <a href="{{ route('analisis-kualitas-air', $devParam) }}" class="mobile-nav-item {{ request()->routeIs('analisis-kualitas-air') ? 'active' : '' }}">
            <i class="bi bi-bezier2"></i>
            <span>Analisis</span>
        </a>
        @endif
        <a href="{{ route('perangkat.index') }}" class="mobile-nav-item {{ request()->routeIs('perangkat.*') ? 'active' : '' }}">
            <i class="bi bi-hdd-network"></i><span>Perangkat</span>
        </a>
        @if ($currentDev)
        <a href="{{ route('riwayat-sensor', $devParam) }}" class="mobile-nav-item {{ request()->routeIs('riwayat-sensor') ? 'active' : '' }}">
            <i class="bi bi-clock-history"></i>
            <span>Riwayat</span>
        </a>
        <a href="{{ route('notifikasi-wadah', $devParam) }}" class="mobile-nav-item {{ request()->routeIs('notifikasi-wadah') ? 'active' : '' }}" style="position:relative;">
            <i class="bi bi-bell"></i>
            <span>Notifikasi</span>
            @if ($badgeNotif > 0)
                <em class="mobile-nav-badge notif-badge-dot">{{ $badgeNotif }}</em>
            @endif
        </a>
        @else
        <a href="{{ route('mobile-app') }}" class="mobile-nav-item">
            <i class="bi bi-download" aria-hidden="true"></i><span>Instal</span>
        </a>
        <a href="{{ route('profil') }}" class="mobile-nav-item {{ request()->routeIs('profil') ? 'active' : '' }}">
            <i class="bi bi-person-circle" aria-hidden="true"></i><span>Profil</span>
        </a>
        @endif
    </nav>

    {{-- ========== NOTIFICATION DRAWER (DINAMIS DARI DATABASE) ========== --}}
    <div class="notif-drawer-overlay" id="notifDrawerOverlay"></div>
    <aside class="notif-drawer" id="notifDrawer" role="dialog" aria-modal="true" aria-label="Notifikasi & Peringatan" inert>
        <div class="nd-header">
            <div class="nd-header-left">
                <i class="bi bi-bell nd-bell-icon"></i>
                <div>
                    <h3 class="nd-title">Notifikasi &amp; Peringatan</h3>
                    <p class="nd-subtitle" id="ndSubtitle">{{ $unreadNotifCount ?? 0 }} belum dikonfirmasi</p>
                </div>
            </div>
            <button type="button" class="nd-close-btn" id="notifDrawerClose" aria-label="Tutup notifikasi">
                <i class="bi bi-x-lg"></i>
            </button>
        </div>

        <div class="nd-tabs">
            <button class="nd-tab active" data-filter="all">Semua</button>
            <button class="nd-tab" data-filter="kritis">Kritis</button>
            <button class="nd-tab" data-filter="tinggi">Tinggi</button>
            <button class="nd-tab" data-filter="sedang">Sedang</button>
            <button class="nd-tab" data-filter="rendah">Rendah</button>
            <div class="nd-tab-spacer"></div>
            <button type="button" class="nd-mark-all" id="ndMarkAll" data-action="{{ route('notifikasi-wadah.confirm-all') }}" @disabled($badgeNotif === 0)>
                <i class="bi bi-check2-all"></i> Tandai Selesai
            </button>
        </div>

        <div class="nd-list" id="ndList" data-url="{{ route('notifikasi-wadah.panel') }}"></div>
        <p id="ndResult" role="status" class="nd-footer"></p>
        <div class="nd-footer">
            <i class="bi bi-cpu nd-footer-icon"></i>
            <span>Notifikasi perangkat yang dapat Anda akses</span>
        </div>
    </aside>

</div>

@vite("resources/js/app.js")
<script>
document.addEventListener('DOMContentLoaded', function () {
    const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';

    // Mobile Sidebar Navigation Drawer
    const appSidebar = document.getElementById('appSidebar');
    const mobileSidebarOverlay = document.getElementById('mobileSidebarOverlay');
    const sidebarTrigger = document.getElementById('btnOpenMobileSidebar');
    const sidebarClose = document.getElementById('btnCloseMobileSidebar');
    const mobileLayout = window.matchMedia('(max-width: 820px)');
    appSidebar.inert = mobileLayout.matches;
    mobileLayout.addEventListener('change', () => {
        if (appSidebar.classList.contains('mobile-open')) closeMobileSidebar();
        appSidebar.inert = mobileLayout.matches || drawer.classList.contains('open');
    });
    function openMobileSidebar() {
        appSidebar.inert = false;
        dialogBackground.forEach(element => { element.inert = element !== appSidebar; });
        appSidebar?.classList.add('mobile-open');
        mobileSidebarOverlay?.classList.add('open');
        sidebarTrigger?.setAttribute('aria-expanded', 'true');
        document.body.style.overflow = 'hidden';
        sidebarClose?.focus();
    }
    function closeMobileSidebar() {
        dialogBackground.forEach(element => { element.inert = false; });
        appSidebar.inert = mobileLayout.matches;
        appSidebar?.classList.remove('mobile-open');
        mobileSidebarOverlay?.classList.remove('open');
        sidebarTrigger?.setAttribute('aria-expanded', 'false');
        document.body.style.overflow = '';
        sidebarTrigger?.focus();
    }
    sidebarTrigger?.addEventListener('click', openMobileSidebar);
    sidebarClose?.addEventListener('click', closeMobileSidebar);
    mobileSidebarOverlay?.addEventListener('click', closeMobileSidebar);

    // Notification Drawer
    const drawer   = document.getElementById('notifDrawer');
    const overlay  = document.getElementById('notifDrawerOverlay');
    const closeBtn = document.getElementById('notifDrawerClose');
    const ndList   = document.getElementById('ndList');
    const ndSubtitle = document.getElementById('ndSubtitle');
    const ndMarkAll = document.getElementById('ndMarkAll');
    const dialogBackground = document.querySelectorAll('#appSidebar, .mobile-top-bar, #main-content, .mobile-nav, .skip-link');
    let unreadCount = {{ (int) $badgeNotif }};
    let drawerTrigger = null;

    function openDrawer(trigger) {
        if (!drawer) return;
        drawerTrigger = trigger;
        drawer.inert = false;
        loadNotifications();
        dialogBackground.forEach(element => { element.inert = true; });
        drawer.classList.add('open');
        overlay.classList.add('open');
        document.body.style.overflow = 'hidden';
        closeBtn.focus();
    }

    function closeDrawer() {
        if (!drawer) return;
        drawer.classList.remove('open');
        overlay.classList.remove('open');
        document.body.style.overflow = '';
        drawer.inert = true;
        dialogBackground.forEach(element => { element.inert = false; });
        appSidebar.inert = mobileLayout.matches;
        drawerTrigger?.focus();
    }

    document.querySelectorAll('.btn-notif-bell').forEach(function (bell) {
        bell.addEventListener('click', function (e) {
            e.preventDefault();
            openDrawer(bell);
        });
    });

    if (closeBtn) closeBtn.addEventListener('click', closeDrawer);
    if (overlay) overlay.addEventListener('click', closeDrawer);
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape' && drawer?.classList.contains('open')) closeDrawer();
        else if (e.key === 'Escape' && appSidebar?.classList.contains('mobile-open')) closeMobileSidebar();
    });

    let panelRequest;
    async function loadNotifications(pageUrl) {
        panelRequest?.abort();
        const controller = new AbortController();
        panelRequest = controller;
        const url = new URL(pageUrl || ndList.dataset.url);
        if (!pageUrl) url.searchParams.set('priority', drawer.querySelector('.nd-tab.active').dataset.filter);
        const feedback = document.getElementById('ndResult');
        feedback.textContent = 'Memuat notifikasi…';
        ndList.setAttribute('aria-busy', 'true');
        try {
            const response = await fetch(url, { signal: controller.signal, redirect: 'error', cache: 'no-store' });
            if (!response.ok) throw new Error();
            const html = await response.text();
            if (controller.signal.aborted) return;
            ndList.innerHTML = html;
            ndList.scrollTop = 0;
            feedback.textContent = '';
        } catch {
            if (controller.signal.aborted) return;
            ndList.replaceChildren();
            feedback.textContent = 'Gagal memuat notifikasi. Pilih ulang prioritas atau masuk kembali.';
        } finally {
            if (!controller.signal.aborted) ndList.removeAttribute('aria-busy');
        }
    }

    document.querySelectorAll('.nd-tab').forEach(tab => {
        tab.addEventListener('click', () => {
            drawer.querySelector('.nd-tab.active')?.classList.remove('active');
            tab.classList.add('active');
            loadNotifications();
        });
    });
    ndList?.addEventListener('click', event => {
        const link = event.target.closest('.aq-pager a');
        if (!link) return;
        event.preventDefault();
        loadNotifications(link.href);
    });

    function updateSubtitle() {
        if (ndSubtitle) ndSubtitle.textContent = unreadCount > 0 ? unreadCount + ' belum dikonfirmasi' : 'Semua sudah dikonfirmasi';
        document.querySelectorAll('.notif-badge-dot, #sidebarNotifBadge').forEach(function (badge) {
            badge.textContent = unreadCount;
            badge.style.display = unreadCount === 0 ? 'none' : '';
        });
    }

    function markDrawerItem(item) {
        item.dataset.status = 'confirmed';
        const button = item.querySelector('[data-nd-confirm]');
        if (button) {
            const label = document.createElement('span');
            label.className = 'nd-btn-done';
            label.textContent = 'Selesai';
            button.replaceWith(label);
        }
        item.classList.add('nd-item-done');
    }

    async function submitDrawerConfirmation(button, items, all = false) {
        button.disabled = true;
        const feedback = document.getElementById('ndResult');
        feedback.textContent = '';
        try {
            const response = await fetch(button.dataset.action, {
                method: 'POST',
                headers: { 'X-CSRF-TOKEN': csrfToken, 'Accept': 'application/json' }
            });
            if (!response.ok) throw new Error('Confirmation failed');
            const result = await response.json();
            if (!result.ok) throw new Error('Confirmation failed');
            items.forEach(markDrawerItem);
            unreadCount = Math.max(0, unreadCount - (all ? result.updated : 1));
            updateSubtitle();
            feedback.textContent = 'Konfirmasi disimpan.';
        } catch {
            feedback.textContent = 'Konfirmasi gagal. Periksa koneksi atau masuk kembali.';
        } finally {
            button.disabled = false;
            ndMarkAll.disabled = unreadCount === 0;
        }
    }

    ndList?.addEventListener('click', (event) => {
        const button = event.target.closest('[data-nd-confirm]');
        const item = button?.closest('.nd-item[data-status="pending"]');
        if (item) {
            submitDrawerConfirmation(button, [item]);
        }
    });

    ndMarkAll?.addEventListener('click', () => {
        const items = [...ndList.querySelectorAll('.nd-item[data-status="pending"]')];
        submitDrawerConfirmation(ndMarkAll, items, true);
    });
});
</script>
@stack('scripts')
</body>
</html>

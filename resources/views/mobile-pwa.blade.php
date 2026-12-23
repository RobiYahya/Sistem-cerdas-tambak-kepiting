<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#173328">
    <meta name="apple-mobile-web-app-title" content="AquaCrab">
    @include('partials.pwa-assets')
    @vite('resources/css/aquacrab.css')
    <link rel="stylesheet" href="{{ asset('css/pwa.css') }}?v={{ filemtime(public_path('css/pwa.css')) }}">
    <title>Instal AquaCrab</title>
</head>
<body>
    <header class="pwa-header">
        <a class="pwa-brand" href="{{ route('perangkat.index') }}">
            <img src="{{ asset('icons/icon-192.png') }}" width="38" height="38" alt=""> AquaCrab
        </a>
        <a href="{{ route('perangkat.index') }}">Buka aplikasi <i class="bi bi-arrow-up-right" aria-hidden="true"></i></a>
    </header>

<<<<<<< HEAD
    <main id="pwa-install">
        <div class="pwa-hero">
=======
@section('title', 'Aplikasi Android / PWA — AquaCrab')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? 'AQ-BOX-A1';
    $unitName = $selectedDevice['nama'] ?? 'Unit 01 — Jerigen Bioreaktor 20L A1';
    $isStandalone = request()->boolean('standalone', false);

    $mParams = [
        ['lbl' => 'Derajat keasaman', 'val' => number_format($inputs['ph'], 2, ',', '.'), 'unit' => 'pH', 'opt' => 'optimal 7,5 – 8,5', 'fz' => $eval['fuzz_summary']['ph']],
        ['lbl' => 'Oksigen terlarut', 'val' => number_format($inputs['do'], 2, ',', '.'), 'unit' => 'mg/L', 'opt' => 'optimal 5 – 8', 'fz' => $eval['fuzz_summary']['do']],
        ['lbl' => 'Salinitas', 'val' => number_format($inputs['salinitas'], 1, ',', '.'), 'unit' => 'ppt', 'opt' => 'optimal 25 – 30', 'fz' => $eval['fuzz_summary']['salinitas']],
        ['lbl' => 'Suhu air', 'val' => number_format($inputs['suhu'], 1, ',', '.'), 'unit' => '°C', 'opt' => 'optimal 28 – 32', 'fz' => $eval['fuzz_summary']['suhu']],
        ['lbl' => 'Kekeruhan', 'val' => number_format($inputs['kekeruhan'], 0, ',', '.'), 'unit' => 'NTU', 'opt' => 'optimal < 50', 'fz' => $eval['fuzz_summary']['kekeruhan']],
        ['lbl' => 'Level air', 'val' => number_format($inputs['level_air'], 0, ',', '.'), 'unit' => '%', 'opt' => 'optimal 65 – 90', 'fz' => $eval['fuzz_summary']['level_air']],
    ];

    $mActs = [
        'solenoid_valve'  => ['nama' => 'Solenoid Valve',  'ket' => $eval['actuators']['solenoid_valve']['catatan'] ?? 'Standby'],
        'aerator'         => ['nama' => 'Aerator',         'ket' => $eval['actuators']['aerator']['catatan'] ?? 'Aktif'],
        'pompa_sirkulasi' => ['nama' => 'Pompa Sirkulasi', 'ket' => $eval['actuators']['pompa_sirkulasi']['catatan'] ?? 'Aktif'],
        'dosing_pump'     => ['nama' => 'Dosing Pump',     'ket' => $eval['actuators']['dosing_pump']['catatan'] ?? 'Standby'],
    ];
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Aplikasi Android (PWA)',
    'pageTitle'         => 'Aplikasi Android / PWA Lapangan',
    'pageSubtitle'      => 'Antarmuka ringkas 3 layar utama budidaya kepiting bakau (Scylla serrata) Jerigen 20L: Beranda, Penelusuran Inferensi Fuzzy, serta Kontrol Aktuator & Notifikasi.',
    'switchRoute'       => 'mobile-app',
])

{{-- TOOLBAR PEMILIH TAMPILAN (3 LAYAR BRIEFING VS MODE INTERAKTIF 1 HP) --}}
<div class="mpwa-mode-toolbar">
    <div class="mpwa-view-switch" id="mpwaViewSwitch">
        <button type="button" class="mpwa-vs-btn {{ !$isStandalone ? 'active' : '' }}" data-view="three">
            <i class="bi bi-columns-gap"></i> <span>Pratinjau 3 Layar Briefing</span>
        </button>
        <button type="button" class="mpwa-vs-btn {{ $isStandalone ? 'active' : '' }}" data-view="single">
            <i class="bi bi-phone-fill"></i> <span>Mode Aplikasi Interaktif HP</span>
        </button>
    </div>

    <button type="button" class="mpwa-install-chip btn-install-pwa-trigger">
        <i class="bi bi-download"></i> <span>Install ke Layar Utama HP</span>
    </button>
</div>

{{-- TAB SWITCHER KHUSUS MODE 1 HP (OTOMATIS AKTIF DI LAYAR SMARTPHONE < 820px) --}}
<div class="mpwa-single-tabs" id="mpwaSingleTabs">
    <button type="button" class="mpwa-stab active" data-screen="beranda">
        <i class="bi bi-speedometer2"></i>
        <span>Beranda</span>
    </button>
    <button type="button" class="mpwa-stab" data-screen="fuzzy">
        <i class="bi bi-bezier2"></i>
        <span>Fuzzy 4-Tahap</span>
    </button>
    <button type="button" class="mpwa-stab" data-screen="kontrol">
        <i class="bi bi-sliders"></i>
        <span>Kontrol &amp; Alert</span>
    </button>
</div>

<div class="mpwa-showcase-grid {{ $isStandalone ? 'single-phone-mode' : '' }}" id="mpwaShowcaseGrid">
    {{-- LAYAR 1: BERANDA — RINCIAN ENAM PARAMETER --}}
    <section class="mpwa-phone mpwa-screen-active" data-phone-screen="beranda">
        <div class="mpwa-statusbar">
            <span>{{ now()->format('H:i') }}</span>
            <span><i class="bi bi-reception-4"></i> <i class="bi bi-wifi"></i> 12V OK</span>
        </div>
        <div class="mpwa-topbar">
            <div style="min-width:0; flex:1;">
                <strong>AquaCrab</strong>
                <span>{{ Str::limit($unitName, 26) }}</span>
            </div>
            <span class="mpwa-online-dot"><i class="dot"></i> {{ $selectedDevice['status'] ?? 'online' }}</span>
        </div>

        <div class="mpwa-body">
            @if (!empty($belumAdaData))
                <div style="background:#fff3cd;color:#7a5b00;padding:8px 10px;border-radius:8px;font-size:12px;margin-bottom:8px;">
                    Belum ada data dari perangkat. Angka di bawah hanya contoh.
                </div>
            @endif
            @if (!empty($devices) && count($devices) > 1)
                <select class="mpwa-unit-select" onchange="window.location.href='{{ route('mobile-app') }}?standalone=1&device=' + encodeURIComponent(this.value)" aria-label="Pilih Unit Jerigen">
                    @foreach ($devices as $dv)
                        <option value="{{ $dv['id'] }}" {{ $dv['id'] === $unitCode ? 'selected' : '' }}>
                            {{ $dv['nama'] }} ({{ $dv['id'] }})
                        </option>
                    @endforeach
                </select>
            @endif

            <div class="mpwa-ska-card">
                <span class="mpwa-ska-lbl">STATUS KUALITAS AIR</span>
                <div class="mpwa-ska-row">
                    <strong>{{ number_format($eval['skor'], 1, ',', '.') }}</strong>
                    <span class="mpwa-ska-badge">{{ strtoupper($eval['status']) }}</span>
                </div>
                <small>skor fuzzy Mamdani &middot; diperbarui {{ now()->format('H:i:s') }}</small>
                <div class="mpwa-sub-strip">
                    <div><span>IK</span><strong>{{ number_format($eval['ik'], 1, ',', '.') }}</strong></div>
                    <div><span>IO</span><strong>{{ number_format($eval['io'], 1, ',', '.') }}</strong></div>
                    <div><span>IF</span><strong>{{ number_format($eval['if_fisik'], 1, ',', '.') }}</strong></div>
                </div>
            </div>

            <div class="mpwa-sec-title">ENAM PARAMETER — RINCIAN</div>

            @foreach ($mParams as $mp)
                <div class="mpwa-param-row">
                    <div class="mpwa-pr-top">
                        <span>{{ $mp['lbl'] }}</span>
                        <small>{{ $mp['fz'] }}</small>
                    </div>
                    <div class="mpwa-pr-bot">
                        <strong>{{ $mp['val'] }} <small>{{ $mp['unit'] }}</small></strong>
                        <span>{{ $mp['opt'] }}</span>
                    </div>
                </div>
            @endforeach
        </div>

        <div class="mpwa-caption">(a) Beranda — rincian enam parameter</div>
    </section>

    {{-- LAYAR 2: PENELUSURAN PENALARAN FUZZY --}}
    <section class="mpwa-phone" data-phone-screen="fuzzy">
        <div class="mpwa-statusbar">
            <span>{{ now()->format('H:i') }}</span>
            <span><i class="bi bi-reception-4"></i> <i class="bi bi-wifi"></i> 12V OK</span>
        </div>
        <div class="mpwa-topbar">
>>>>>>> origin/main
            <div>
                <h1>Instal AquaCrab</h1>
                <p>Pantau kualitas air dan peringatan tambak langsung dari layar utama. Pasang lewat browser tanpa mengunduh APK.</p>
                <button class="aq-btn" type="button" data-pwa-install hidden>
                    <i class="bi bi-download" aria-hidden="true"></i> Instal sekarang
                </button>
            </div>
            <img src="{{ asset('images/figma/login-crab.png') }}" width="192" height="192" alt="">
        </div>
        <p class="aq-card" data-pwa-status role="status" hidden></p>
        <div class="pwa-guides">
            <section class="aq-card" data-pwa-platform="desktop">
                <h2><i class="bi bi-laptop" aria-hidden="true"></i> Di komputer</h2>
                <ol>
                    <li>Buka halaman ini di Chrome atau Edge.</li>
                    <li>Klik ikon instal di ujung bilah alamat atau cari <strong>Instal AquaCrab</strong> di menu browser.</li>
                    <li>Pilih <strong>Instal</strong> untuk membuka aplikasi di jendela sendiri.</li>
                </ol>
            </section>
            <section class="aq-card" data-pwa-platform="desktop">
                <h2><i class="bi bi-phone" aria-hidden="true"></i> Di ponsel</h2>
                @if ($productionUrl !== null)
                    @if ($qrUrl !== null)
                        <img class="pwa-qr" src="{{ $qrUrl }}" width="164" height="164" alt="Kode QR untuk membuka AquaCrab di ponsel">
                        <p>Pindai kode QR atau buka tautan berikut di ponsel.</p>
                    @else
                        <p>Buka tautan berikut di ponsel, lalu pilih <strong>Instal AquaCrab</strong>.</p>
                    @endif
                    <a href="{{ $productionUrl }}">{{ $productionUrl }}</a>
                @else
                    <p>Untuk memasang di ponsel, buka alamat HTTPS AquaCrab yang disediakan teknisi.</p>
                    <p>Gunakan Chrome di Android atau Safari di iPhone dan iPad.</p>
                @endif
            </section>
            <section class="aq-card" data-pwa-platform="android">
                <h2><i class="bi bi-android2" aria-hidden="true"></i> Di Android</h2>
                <ol>
                    <li>Buka halaman ini di Chrome.</li>
                    <li>Ketuk menu tiga titik, lalu pilih <strong>Tambahkan ke layar utama</strong> atau <strong>Instal aplikasi</strong>.</li>
                    <li>Konfirmasi, lalu buka ikon AquaCrab di layar utama.</li>
                </ol>
            </section>
            <section class="aq-card" data-pwa-platform="ios">
                <h2><i class="bi bi-apple" aria-hidden="true"></i> Di iPhone atau iPad</h2>
                <ol>
                    <li>Buka halaman ini di Safari.</li>
                    <li>Ketuk <strong>Bagikan</strong> lalu pilih <strong>Tambah ke Layar Utama</strong>.</li>
                    <li>Ketuk <strong>Tambah</strong> untuk menyimpan ikon AquaCrab.</li>
                </ol>
            </section>
        </div>
<<<<<<< HEAD
    </main>
</body>
</html>
=======

        <div class="mpwa-caption">(b) Penelusuran penalaran fuzzy</div>
    </section>

    {{-- LAYAR 3: KONTROL AKTUATOR & NOTIFIKASI --}}
    <section class="mpwa-phone" data-phone-screen="kontrol">
        <div class="mpwa-statusbar">
            <span>{{ now()->format('H:i') }}</span>
            <span><i class="bi bi-reception-4"></i> <i class="bi bi-wifi"></i> 12V OK</span>
        </div>
        <div class="mpwa-topbar">
            <div>
                <strong>&lsaquo; Kontrol &amp; Notifikasi</strong>
                <span>Relay 4-Channel &amp; Alert Prioritas</span>
            </div>
        </div>

        <div class="mpwa-body">
            <div class="mpwa-mode-banner" style="display:flex; justify-content:space-between; align-items:center; gap:8px;">
                <span><i class="dot"></i> {{ $modeOtomatis ? 'MODE OTOMATIS (Fuzzy)' : 'MODE MANUAL OPERATOR' }}</span>
                <form method="POST" action="{{ route('kontrol-aktuator.mode') }}" style="margin:0;">
                    @csrf
                    <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
                    <input type="hidden" name="mode" value="{{ $modeOtomatis ? 'manual' : 'auto' }}">
                    <button type="submit" class="mpwa-mode-switch-btn">
                        {{ $modeOtomatis ? 'Ubah Manual' : 'Aktifkan Auto' }}
                    </button>
                </form>
            </div>

            @foreach ($mActs as $k => $ma)
                @php
                    $isOn = (bool) ($actStates[$k]['aktif'] ?? ($eval['actuators'][$k]['aktif'] ?? false));
                @endphp
                <div class="mpwa-act-card">
                    <div style="min-width:0; flex:1;">
                        <strong>{{ $ma['nama'] }}</strong>
                        <span>{{ $ma['ket'] }}</span>
                    </div>
                    <form method="POST" action="{{ route('kontrol-aktuator.toggle') }}" style="margin:0;">
                        @csrf
                        <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
                        <input type="hidden" name="aktuator" value="{{ $k }}">
                        <input type="hidden" name="state" value="{{ $isOn ? 'off' : 'on' }}">
                        <button type="submit" class="mpwa-mini-toggle {{ $isOn ? 'on' : 'off' }}">
                            <span>{{ $isOn ? 'ON' : 'OFF' }}</span>
                        </button>
                    </form>
                </div>
            @endforeach

            <div class="mpwa-sec-title" style="margin-top:12px;">NOTIFIKASI TERKINI</div>
            @forelse ($notifs->take(3) as $nt)
                <div class="mpwa-notif-item prio-{{ strtolower($nt->prioritas) }}">
                    <div style="display:flex; justify-content:space-between; align-items:flex-start; gap:6px;">
                        <strong>{{ $nt->judul }} ({{ $nt->triggered_at?->format('H:i') }})</strong>
                        @if ($nt->status_konfirmasi === 'pending')
                            <form method="POST" action="{{ route('notifikasi-wadah.confirm', $nt->id) }}" style="margin:0;">
                                @csrf
                                <button type="submit" class="mpwa-ack-btn">Konfirmasi</button>
                            </form>
                        @endif
                    </div>
                    <p>{{ Str::limit($nt->pesan, 110) }}</p>
                </div>
            @empty
                <div class="mpwa-white-card">Semua parameter dalam batas optimal.</div>
            @endforelse
        </div>

        <div class="mpwa-caption">(c) Kontrol aktuator dan notifikasi</div>
    </section>
</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const grid = document.getElementById('mpwaShowcaseGrid');
    const viewBtns = document.querySelectorAll('#mpwaViewSwitch .mpwa-vs-btn');
    const singleTabs = document.getElementById('mpwaSingleTabs');
    const stabBtns = document.querySelectorAll('#mpwaSingleTabs .mpwa-stab');
    const phones = document.querySelectorAll('#mpwaShowcaseGrid .mpwa-phone');

    function syncSingleVisibility() {
        const isMobileViewport = window.matchMedia('(max-width: 820px)').matches;
        const isSingle = isMobileViewport || grid?.classList.contains('single-phone-mode');
        if (singleTabs) {
            singleTabs.style.display = isSingle ? 'grid' : 'none';
        }
    }

        // Refresh tiap 60 dtk, kecuali di layar Kontrol, tab tersembunyi, atau offline
    setInterval(function () {
        const aktif = document.querySelector('.mpwa-phone.mpwa-screen-active');
        const layar = aktif ? aktif.dataset.phoneScreen : null;
        if (layar === 'kontrol' || document.hidden || !navigator.onLine) return;
        location.reload();
    }, 60000);

    // Pita offline + nonaktifkan tombol kontrol
    const bar = document.createElement('div');
    bar.textContent = 'Offline — data tidak diperbarui';
    bar.style.cssText = 'display:none;position:fixed;top:0;left:0;right:0;z-index:9999;' +
        'background:#b00020;color:#fff;text-align:center;padding:6px;font-size:13px;';
    document.body.appendChild(bar);

    function syncOnline() {
        const off = !navigator.onLine;
        bar.style.display = off ? 'block' : 'none';
        document.querySelectorAll('.mpwa-mini-toggle, .mpwa-mode-switch-btn')
            .forEach(function (b) { b.disabled = off; b.style.opacity = off ? '0.5' : ''; });
    }
    window.addEventListener('online', syncOnline);
    window.addEventListener('offline', syncOnline);
    syncOnline();

    viewBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            viewBtns.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            if (this.dataset.view === 'single') {
                grid?.classList.add('single-phone-mode');
            } else {
                grid?.classList.remove('single-phone-mode');
            }
            syncSingleVisibility();
        });
    });

    stabBtns.forEach(function (tab) {
        tab.addEventListener('click', function () {
            stabBtns.forEach(t => t.classList.remove('active'));
            this.classList.add('active');
            const target = this.dataset.screen;
            phones.forEach(function (p) {
                p.classList.toggle('mpwa-screen-active', p.dataset.phoneScreen === target);
            });
        });
    });

    window.addEventListener('resize', syncSingleVisibility);
    syncSingleVisibility();
});
</script>
@endpush
>>>>>>> origin/main

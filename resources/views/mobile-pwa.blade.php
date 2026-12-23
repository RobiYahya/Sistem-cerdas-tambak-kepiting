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

    <main id="pwa-install">
        <div class="pwa-hero">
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
    </main>
</body>
</html>

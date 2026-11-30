<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#133125">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    <link rel="manifest" href="/manifest.json">
    <link rel="icon" type="image/png" sizes="192x192" href="/icons/icon-192.png">
    <link rel="apple-touch-icon" sizes="180x180" href="/icons/apple-touch-icon.png">
    <title>Login - AquaCrab IoT Monitoring System</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
    <script src="{{ asset('js/login.js') }}" defer></script>
</head>
<body class="login-page">
<div class="login-shell">

    {{-- ========== PANEL HIJAU KIRI (SESUAI FIGMA LOGIN 2 — 1:730) ========== --}}
    <aside class="login-brand-panel">
        <div class="lbp-brand">
            <div class="lbp-logo">A</div>
            <div>
                <div class="lbp-brand-name">AquaCrab</div>
                <div class="lbp-brand-sub">IoT Monitoring System</div>
            </div>
        </div>

        <div class="lbp-hero">
            <div class="lbp-eyebrow">
                <i class="lbp-eyebrow-bar"></i>Real-Time IoT
            </div>
            <h1>Pantau Kualitas Air<br>Secara Real-Time</h1>
            <p>
                Sistem pemantauan IoT terpadu untuk parameter air laut,<br>notifikasi otomatis, dan inferensi fuzzy.
            </p>
        </div>

        <div class="lbp-showcase-card">
            <div class="lbp-crab-stage">
                @include('partials.crab-pixel')
            </div>
            <div class="lbp-crab-stats">
                <div class="lbp-stat-col">
                    <strong>Air Laut</strong>
                    <span>Pemantauan</span>
                </div>
                <div class="lbp-stat-col">
                    <strong>Notifikasi</strong>
                    <span>Otomatis</span>
                </div>
                <div class="lbp-stat-col">
                    <strong>Fuzzy</strong>
                    <span>Inferensi</span>
                </div>
            </div>
        </div>

        <div class="lbp-footer">
            <i class="lbp-footer-dot"></i>AquaCrab &middot; IoT Monitoring System
        </div>
    </aside>

    {{-- ========== FORM LOGIN KANAN (SESUAI FIGMA LOGIN 2 — 1:730) ========== --}}
    <main class="login-form-area">
        <div class="login-mobile-banner">
            <div class="lbp-logo">A</div>
            <div>
                <strong>AquaCrab IoT</strong>
                <span>Monitoring Kualitas Air Kepiting Bakau</span>
            </div>
        </div>
        <section class="login-card">

            <div class="login-card-head">
                <span class="login-lock-circle">
                    <i class="bi bi-lock"></i>
                </span>
                <h2>Login</h2>
                <p>Masuk sebagai admin atau operator</p>
            </div>

            <form method="POST" action="{{ route('login.submit') }}" class="login-form" novalidate>
                @csrf

                <div class="login-field">
                    <label for="username">Username</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-person login-input-icon"></i>
                        <input type="text" id="username" name="username" placeholder="Masukkan username"
                               value="{{ old('username') }}" autocomplete="username" required
                               class="login-input">
                    </div>
                </div>

                <div class="login-field">
                    <label for="password">Password</label>
                    <div class="login-input-wrap">
                        <i class="bi bi-lock login-input-icon"></i>
                        <input type="password" id="password" name="password" placeholder="Masukkan password"
                               autocomplete="current-password" required
                               class="login-input">
                        <button type="button" id="togglePassword" aria-label="Tampilkan password" class="login-eye-btn">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                </div>

                <div class="login-row-meta">
                    <label class="login-remember">
                        <input type="checkbox" name="remember">
                        <span>Ingat saya</span>
                    </label>
                    <a href="#" onclick="document.getElementById('username').value='teknisi';document.getElementById('password').value='aquacrab2026';return false;" class="login-forgot-link" title="Klik untuk isi otomatis akun Teknisi">Lupa Password?</a>
                </div>

                <button type="submit" class="login-submit-btn">
                    <span>Masuk</span>
                    <i class="bi bi-arrow-right"></i>
                </button>

                <div class="login-demo-pills" aria-label="Akun cepat pengujian">
                    <button type="button" class="login-demo-pill" onclick="document.getElementById('username').value='teknisi';document.getElementById('password').value='aquacrab2026';">
                        <i class="bi bi-shield-check"></i> Akun Teknisi / Admin
                    </button>
                    <button type="button" class="login-demo-pill" onclick="document.getElementById('username').value='nelayan';document.getElementById('password').value='aquacrab2026';">
                        <i class="bi bi-person-badge"></i> Akun Nelayan
                    </button>
                </div>
            </form>

            <div class="login-help-note">
                <span>Butuh bantuan? Hubungi administrator.</span>
            </div>
        </section>
    </main>

</div>
</body>
</html>

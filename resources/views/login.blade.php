<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#133125">
    <meta name="mobile-web-app-capable" content="yes">
    <meta name="apple-mobile-web-app-capable" content="yes">
    @include('partials.pwa-assets')
    <title>Login - AquaCrab IoT Monitoring System</title>

    @vite('resources/css/aquacrab.css')
    <link rel="stylesheet" href="{{ asset('css/login.css') }}?v={{ @filemtime(public_path('css/login.css')) ?: time() }}">
    <link rel="stylesheet" href="{{ asset('css/design-system.css') }}?v={{ filemtime(public_path('css/design-system.css')) }}">
    <script src="{{ asset('js/login.js') }}" defer></script>
</head>
<body class="login-page">
<div class="login-shell">

    <aside class="login-brand-panel">
        <div class="lbp-brand"><div class="lbp-logo">A</div>AquaCrab</div>
        <div class="lbp-hero">
            <h1>Pantau kualitas air<br><span>tambak kepiting.</span></h1>
            <p>Lihat kondisi setiap wadah dan peringatan sensor dari satu tempat.</p>
        </div>
        <div class="lbp-crab-stage" aria-hidden="true">
            <img src="{{ asset('images/figma/login-crab.png') }}" alt="" width="320" height="320">
        </div>
        <div class="lbp-features">
            <span><i class="bi bi-water"></i> Kualitas air</span>
            <span><i class="bi bi-graph-up"></i> Tren sensor</span>
            <span><i class="bi bi-bell"></i> Peringatan</span>
        </div>
    </aside>
    <main class="login-form-area">
        <section class="login-card">
            <div class="login-mobile-banner">
                <div class="lbp-brand"><div class="lbp-logo">A</div>AquaCrab</div>
                <img src="{{ asset('images/figma/login-crab.png') }}" width="96" height="96" alt="">
            </div>
            <div class="login-card-head">
                <h2>Selamat datang</h2>
                <p>Masuk dengan akun AquaCrab Anda.</p>
            </div>

            <form method="POST" action="{{ route('login.submit') }}" class="login-form">
                @csrf

                <div class="login-field">
                    <label for="username">Email</label>
                    <div class="login-input-wrap">
                        <img class="login-input-icon" src="{{ asset('images/figma/login-user.svg') }}" alt="">
                        <input type="email" id="username" name="username"
                               value="{{ old('username') }}" placeholder="nama@email.com" autocomplete="username" required
                               class="login-input">
                    </div>
                </div>

                @error('username')
                    <p role="alert">{{ $message }}</p>
                @enderror

                <div class="login-field">
                    <label for="password">Kata sandi</label>
                    <div class="login-input-wrap">
                        <img class="login-input-icon" src="{{ asset('images/figma/login-password.svg') }}" alt="">
                        <input type="password" id="password" name="password" placeholder="Kata sandi"
                               autocomplete="current-password" required
                               class="login-input">
                        <button type="button" id="togglePassword" aria-label="Tampilkan kata sandi" class="login-eye-btn">
                            <img src="{{ asset('images/figma/login-eye.svg') }}" alt="">
                            <i class="bi bi-eye-slash" aria-hidden="true" hidden></i>
                        </button>
                    </div>
                </div>

                <button type="submit" class="login-submit-btn">
                    <span>Masuk</span>
                    <img src="{{ asset('images/figma/login-arrow.svg') }}" alt="">
                </button>

            </form>
            <a class="login-install" href="{{ route('mobile-app') }}"><i class="bi bi-download" aria-hidden="true"></i> Instal AquaCrab</a>

            <div class="login-help-note">
                <span>Butuh bantuan? Hubungi teknisi.</span>
            </div>
        </section>
    </main>

</div>
</body>
</html>

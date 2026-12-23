@extends('layouts.app')

@section('title', 'Profil Pengguna')

@section('content')
    <header class="figma-page-head">
        <h1 class="figma-head-title">Profil Pengguna</h1>
        <p class="figma-head-subtitle">Informasi akun dan akses perangkat AquaCrab.</p>
    </header>

    <div class="profile-grid">
        <section class="aq-card profile-data" aria-labelledby="account-title">
            <div class="profile-heading">
                <span class="profile-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr(auth()->user()->name, 0, 1)) }}</span>
                <div>
                    <h2 id="account-title">{{ auth()->user()->name }}</h2>
                    <span class="aq-badge aq-badge-primary aq-badge-soft">{{ $isTeknisi ? 'Teknisi' : 'Nelayan' }}</span>
                </div>
            </div>
            <dl class="account-summary">
                <div><dt>Email</dt><dd>{{ auth()->user()->email }}</dd></div>
                <div><dt>Wadah yang dapat diakses</dt><dd>{{ count($devices) }} wadah</dd></div>
            </dl>
            <a class="profile-link" href="{{ route('perangkat.index') }}">Perangkat Saya <i class="bi bi-arrow-right" aria-hidden="true"></i></a>
        </section>

        <section class="aq-card profile-app">
            <img src="{{ asset('images/figma/login-crab.png') }}" width="96" height="96" alt="">
            <h2>AquaCrab di perangkat Anda</h2>
            <p>Buka pemantauan langsung dari layar utama ponsel atau desktop.</p>
            <a class="aq-btn aq-btn-primary" href="{{ route('mobile-app') }}"><i class="bi bi-download" aria-hidden="true"></i> Instal AquaCrab</a>
        </section>
    </div>
    <form method="POST" action="{{ route('logout') }}" class="profile-logout">
        @csrf
        <button class="aq-btn aq-btn-ghost" type="submit"><i class="bi bi-box-arrow-right" aria-hidden="true"></i> Keluar dari akun</button>
    </form>
@endsection

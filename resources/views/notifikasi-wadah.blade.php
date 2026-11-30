@extends('layouts.app')

@section('title', 'Pusat Notifikasi & Peringatan')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? 'AQ-BOX-A1';
    $unitName = $selectedDevice['nama'] ?? 'Unit 01 — Jerigen Bioreaktor 20L A1';
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Pusat Notifikasi & Peringatan',
    'pageTitle'         => 'Pusat Notifikasi & Peringatan',
    'pageSubtitle'      => 'Peringatan terstruktur berbasis prioritas Kritis, Tinggi, Sedang, dan Rendah yang dipicu oleh sensor wadah.',
    'switchRoute'       => 'notifikasi-wadah',
    'bellActive'        => true,
])

{{-- 1. HERO CARD RINGKASAN PUSAT NOTIFIKASI --}}
<section class="notif-hero-card">
    <div class="nhc-left">
        <div class="nhc-title-row">
            <h3>Pusat Notifikasi &amp; Peringatan Tambak</h3>
            <span class="badge-butuh-tindakan" id="actionCounter">{{ $stats['butuh_tindakan'] ?? 0 }} Butuh Tindakan</span>
        </div>
        <p>Log peringatan real-time dengan routing otomatis Push In-App, Telegram Bot API, dan WhatsApp Gateway.</p>
    </div>

    <form method="POST" action="{{ route('notifikasi-wadah.confirm-all') }}" id="formMarkAllDone">
        @csrf
        <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
        <button type="submit" class="btn-tandai-semua" id="btnMarkAllDone">
            <i class="bi bi-check2-all"></i>
            <span>Tandai Semua Selesai</span>
        </button>
    </form>
</section>

{{-- 2. 4 STAT CARDS PRIORITAS --}}
<section class="notif-stats-grid">
    <div class="nstat-card nstat-kritis">
        <div class="nstat-icon-wrap"><i class="bi bi-exclamation-octagon-fill"></i></div>
        <span class="nstat-label">Kritis (Critical)</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-red">{{ $stats['kritis'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>

    <div class="nstat-card nstat-tinggi">
        <div class="nstat-icon-wrap"><i class="bi bi-exclamation-triangle-fill"></i></div>
        <span class="nstat-label">Tinggi (High)</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-orange">{{ $stats['tinggi'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>

    <div class="nstat-card nstat-sedang">
        <div class="nstat-icon-wrap"><i class="bi bi-info-circle-fill"></i></div>
        <span class="nstat-label">Sedang (Medium)</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-blue">{{ $stats['sedang'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>

    <div class="nstat-card nstat-rendah">
        <div class="nstat-icon-wrap"><i class="bi bi-bell-fill"></i></div>
        <span class="nstat-label">Rendah / Info (Low)</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-slate">{{ $stats['rendah'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>
</section>

{{-- 3. TOOLBAR PENCARIAN & FILTER PRIORITAS --}}
<section class="notif-toolbar-card">
    <div class="notif-search-wrap">
        <i class="bi bi-search"></i>
        <input type="text" id="notifSearchInput" class="notif-search-input" placeholder="Cari teks notifikasi atau wadah...">
    </div>

    <div class="notif-filter-tabs" id="notifFilterTabs">
        <button type="button" class="nft-tab-btn active" data-filter="all">Semua Prioritas</button>
        <button type="button" class="nft-tab-btn" data-filter="kritis">Kritis</button>
        <button type="button" class="nft-tab-btn" data-filter="tinggi">Tinggi</button>
        <button type="button" class="nft-tab-btn" data-filter="sedang">Sedang</button>
        <button type="button" class="nft-tab-btn" data-filter="rendah">Rendah</button>
    </div>
</section>

{{-- 4. DAFTAR KARTU NOTIFIKASI DENGAN KANAL ROUTING (SESUAI FIGMA 1:1475) --}}
<div class="notif-cards-list" id="notifCardsList">
    @foreach ($notifikasiList as $item)
        <article class="notif-item-card {{ $item['card_class'] }}"
                 data-id="{{ $item['id'] }}"
                 data-level="{{ $item['level'] }}"
                 data-status="{{ $item['status'] }}"
                 data-title="{{ strtolower($item['judul']) }}"
                 data-desc="{{ strtolower($item['deskripsi']) }}"
                 data-wadah="{{ strtolower($item['wadah']) }}">

            <div class="nic-left">
                <div class="nic-top-meta">
                    <span class="nic-priority-badge {{ $item['badge_class'] }}">{{ $item['badge'] }}</span>
                    <strong class="nic-device-name">{{ $item['wadah'] }}</strong>
                    <span class="nic-time-sep">&middot;</span>
                    <span class="nic-time-ago">{{ $item['waktu'] }}</span>
                </div>

                <h4 class="nic-title">{{ $item['judul'] }}</h4>

                <div class="nic-trigger-box">
                    <span class="nic-trigger-lbl">Nilai Pemicu:</span>
                    <code class="nic-trigger-val">{{ $item['pemicu'] }}</code>
                </div>

                {{-- Badge Kanal Notifikasi Sesuai Figma & Hal. 20 PDF --}}
                <div class="nic-channels-row">
                    @if (in_array('push', $item['kanal']))
                        <span class="nic-ch-pill ch-push"><i class="bi bi-arrow-clockwise"></i> Push In-App</span>
                    @endif
                    @if (in_array('telegram', $item['kanal']))
                        <span class="nic-ch-pill ch-telegram"><i class="bi bi-telegram"></i> Telegram</span>
                    @endif
                    @if (in_array('whatsapp', $item['kanal']))
                        <span class="nic-ch-pill ch-wa"><i class="bi bi-whatsapp"></i> WhatsApp</span>
                    @endif
                    @if (in_array('bot_call', $item['kanal']))
                        <span class="nic-ch-pill ch-call"><i class="bi bi-telephone-fill"></i> Panggilan Bot</span>
                    @endif
                    <span class="nic-ch-info">{{ $item['info_pengiriman'] }}</span>
                </div>

                <p class="nic-desc">{{ $item['deskripsi'] }}</p>

                @if ($item['konfirmasi'])
                    <div class="nic-confirmed-note">
                        <i class="bi bi-check-circle-fill"></i>
                        <span>{{ $item['konfirmasi'] }}</span>
                    </div>
                @endif
            </div>

            <div class="nic-right">
                @if ($item['status'] === 'pending')
                    <form method="POST" action="{{ route('notifikasi-wadah.confirm', ['id' => $item['id']]) }}" class="form-confirm-notif">
                        @csrf
                        <button type="submit" class="btn-confirm-action btn-trigger-confirm" data-id="{{ $item['id'] }}">
                            Konfirmasi Tindakan
                        </button>
                    </form>
                @else
                    <button type="button" class="btn-done-action" disabled>
                        <i class="bi bi-check-circle"></i> Selesai
                    </button>
                @endif
            </div>
        </article>
    @endforeach
</div>

<div id="noNotifFound" style="display: none; background: #ffffff; border: 1px dashed var(--line); border-radius: 18px; padding: 48px 24px; text-align: center; margin-top: 16px;">
    <i class="bi bi-bell-slash" style="font-size: 32px; color: #94a3b8; display: block; margin-bottom: 12px;"></i>
    <h4 style="font-size: 16px; font-weight: 700; color: var(--ink); margin-bottom: 6px;">Tidak ada notifikasi</h4>
    <p style="font-size: 13.5px; color: var(--muted);">Tidak ada log notifikasi yang cocok dengan filter atau kata kunci pencarian.</p>
</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('notifSearchInput');
    const filterTabs  = document.querySelectorAll('#notifFilterTabs .nft-tab-btn');
    const cards       = document.querySelectorAll('.notif-item-card');
    const noFound     = document.getElementById('noNotifFound');

    let currentFilter = 'all';
    let searchQuery   = '';

    function applyFilters() {
        let visible = 0;
        cards.forEach(card => {
            const matchFilter = currentFilter === 'all' || card.dataset.level === currentFilter;
            const matchSearch = !searchQuery
                || (card.dataset.title || '').includes(searchQuery)
                || (card.dataset.desc || '').includes(searchQuery)
                || (card.dataset.wadah || '').includes(searchQuery);

            card.style.display = (matchFilter && matchSearch) ? '' : 'none';
            if (matchFilter && matchSearch) visible++;
        });
        if (noFound) noFound.style.display = visible === 0 ? 'block' : 'none';
    }

    searchInput?.addEventListener('input', function () {
        searchQuery = this.value.trim().toLowerCase();
        applyFilters();
    });

    filterTabs.forEach(btn => {
        btn.addEventListener('click', function () {
            filterTabs.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            currentFilter = this.dataset.filter;
            applyFilters();
        });
    });
});
</script>
@endpush

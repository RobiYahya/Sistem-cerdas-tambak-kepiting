@extends('layouts.app')

@section('title', 'Pusat Notifikasi & Peringatan')

@section('content')

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Pusat Notifikasi & Peringatan',
    'pageTitle'         => 'Pusat Notifikasi & Peringatan',
    'pageSubtitle'      => 'Periksa peringatan sensor menurut tingkat prioritasnya.',
    'bellActive'        => true,
])

{{-- 1. HERO CARD RINGKASAN PUSAT NOTIFIKASI --}}
<section class="notif-hero-card">
    <div class="nhc-left">
        <div class="nhc-title-row">
            <h3>Peringatan aktif</h3>
            <span class="badge-butuh-tindakan" id="actionCounter">{{ $stats['butuh_tindakan'] ?? 0 }} Butuh Tindakan</span>
        </div>
        <p>Periksa peringatan aktif dan konfirmasi setelah ditangani.</p>
    </div>

    @if (($stats['butuh_tindakan'] ?? 0) > 0)
    <form method="POST" action="{{ route('notifikasi-wadah.confirm-all') }}" id="formMarkAllDone">
        @csrf
        <input type="hidden" name="kode_unit" value="{{ $selectedDevice['id'] ?? '' }}">
        <button type="submit" class="btn-tandai-semua" id="btnMarkAllDone">
            <i class="bi bi-check2-all"></i>
            <span>Tandai Semua Selesai</span>
        </button>
    </form>
    <dialog class="release-confirm-dialog" id="confirmAllAlerts" aria-labelledby="confirmAllAlertsTitle">
        <h2 id="confirmAllAlertsTitle">Tandai semua peringatan selesai?</h2>
        <p>Semua peringatan aktif pada wadah ini akan dikonfirmasi dan eskalasinya dihentikan.</p>
        <form method="dialog" class="release-actions">
            <button type="submit" class="fz-btn-outline-green" value="cancel" autofocus>Batal</button>
            <button type="submit" class="btn-tandai-semua" value="confirm">Tandai selesai</button>
        </form>
    </dialog>
    @endif
</section>

@if ($pushKey)
    <section class="fz-section-card" data-web-push data-key="{{ $pushKey }}" data-url="{{ route('notifikasi-wadah.push') }}">
        <button type="button" class="fz-btn-outline-green" data-action="subscribe" hidden>Aktifkan Web Push</button>
        <button type="button" class="fz-btn-outline-green" data-action="unsubscribe" hidden>Nonaktifkan Web Push</button>
        <p role="status" data-push-status></p>
    </section>
    @push('scripts')
        <script defer src="{{ asset('js/web-push.js') }}"></script>
    @endpush
@endif

{{-- 2. 4 STAT CARDS PRIORITAS --}}
<section class="notif-stats-grid">
    <div class="nstat-card nstat-kritis">
        <div class="nstat-icon-wrap"><i class="bi bi-exclamation-octagon-fill"></i></div>
        <span class="nstat-label">Kritis</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-red">{{ $stats['kritis'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>

    <div class="nstat-card nstat-tinggi">
        <div class="nstat-icon-wrap"><i class="bi bi-exclamation-triangle-fill"></i></div>
        <span class="nstat-label">Tinggi</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-orange">{{ $stats['tinggi'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>

    <div class="nstat-card nstat-sedang">
        <div class="nstat-icon-wrap"><i class="bi bi-info-circle-fill"></i></div>
        <span class="nstat-label">Sedang</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-blue">{{ $stats['sedang'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>

    <div class="nstat-card nstat-rendah">
        <div class="nstat-icon-wrap"><i class="bi bi-bell-fill"></i></div>
        <span class="nstat-label">Rendah</span>
        <div class="nstat-val-row">
            <strong class="nstat-num text-slate">{{ $stats['rendah'] ?? 0 }}</strong>
            <span class="nstat-unit">Peringatan</span>
        </div>
    </div>
</section>

{{-- 3. TOOLBAR PENCARIAN & FILTER PRIORITAS --}}
<form method="get" action="{{ route('notifikasi-wadah') }}#pager-notifs" class="notif-toolbar-card" id="pager-notifs">
    <input type="hidden" name="device" value="{{ $selectedDevice['id'] }}">
    <div class="notif-search-wrap">
        <i class="bi bi-search"></i>
        <input type="search" aria-label="Cari notifikasi" class="notif-search-input" name="q" value="{{ $search }}" maxlength="120" placeholder="Cari notifikasi atau wadah">
        <button class="nft-tab-btn active" type="submit" name="priority" value="{{ $priority }}">Cari</button>
    </div>
    <div class="notif-filter-tabs">
        @foreach (['all' => 'Semua prioritas', 'kritis' => 'Kritis', 'tinggi' => 'Tinggi', 'sedang' => 'Sedang', 'rendah' => 'Rendah'] as $level => $text)
            <button type="submit" name="priority" value="{{ $level }}" aria-pressed="{{ $priority === $level ? 'true' : 'false' }}"
                @class(['nft-tab-btn', 'active' => $priority === $level])>{{ $text }}</button>
        @endforeach
    </div>
</form>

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

<x-pager :rows="$notifikasiList" label="Halaman notifikasi" />
@if ($notifikasiList->isEmpty())
<div id="noNotifFound" style="background: #ffffff; border: 1px dashed var(--line); border-radius: 18px; padding: 48px 24px; text-align: center; margin-top: 16px;">
    <i class="bi bi-bell-slash" style="font-size: 32px; color: #94a3b8; display: block; margin-bottom: 12px;"></i>
    <h4 style="font-size: 16px; font-weight: 700; color: var(--ink); margin-bottom: 6px;">Tidak ada notifikasi</h4>
    <p style="font-size: 13.5px; color: var(--muted);">Tidak ada log notifikasi yang cocok dengan filter atau kata kunci pencarian.</p>
</div>

@endif
@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const markAll = document.getElementById('formMarkAllDone');
    const confirmAll = document.getElementById('confirmAllAlerts');
    if (markAll && typeof confirmAll?.showModal === 'function') {
        markAll.addEventListener('submit', event => {
            event.preventDefault();
            confirmAll.returnValue = '';
            confirmAll.showModal();
        });
        confirmAll.addEventListener('close', () => {
            if (confirmAll.returnValue === 'confirm') markAll.submit();
        });
    }

});
</script>
@endpush

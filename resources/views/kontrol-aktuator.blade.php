@extends('layouts.app')

@section('title', 'Kontrol Aktuator Wadah')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? 'AQ-BOX-A1';
    $unitName = $selectedDevice['nama'] ?? 'Unit 01 — Jerigen Bioreaktor 20L A1';
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Kontrol Aktuator Wadah',
    'pageTitle'         => 'Kontrol Aktuator Wadah',
    'pageSubtitle'      => "Pengendalian perangkat aerator, pompa sirkulasi, dosing pump, dan solenoid valve {$unitName}.",
    'switchRoute'       => 'kontrol-aktuator',
])

{{-- 1. HERO CARD: STATUS KENDALI AKTUATOR WADAH (SESUAI FIGMA 1:44) --}}
<section class="ka-forest-hero">
    <div class="kfh-top">
        <div class="kfh-unit-meta">
            <span class="kfh-code">{{ $unitCode }}</span>
            <span class="kfh-name">&bull; {{ $unitName }}</span>
        </div>

        <button type="button" class="kfh-mode-pill {{ $modeOtomatis ? 'auto' : 'manual' }}" id="btnTriggerModeModal" title="Klik untuk beralih mode Otomatis / Manual">
            <span class="dot"></span>
            <span>{{ $modeOtomatis ? 'AUTO AUTOPILOT' : 'MANUAL OPERATOR' }}</span>
        </button>
    </div>

    <div class="kfh-body">
        <div class="kfh-left">
            <h2>Status Kendali Aktuator Wadah</h2>
            <p>Pengaturan otomasi aerator, pompa sirkulasi, dosing pump, dan solenoid valve untuk {{ $unitName }}.</p>

            <div class="kfh-operating-count">
                <span class="kfh-op-lbl">Perangkat beroperasi</span>
                <div class="kfh-op-val">
                    <strong>{{ $activeUnitsCount }}</strong>
                    <span>/ 4 Unit</span>
                </div>
            </div>

            <div class="kfh-stat-boxes">
                <div class="kfh-stat-box">
                    <span>Total Daya Listrik</span>
                    <strong>{{ $totalWattActive }} W</strong>
                </div>
                <div class="kfh-stat-box">
                    <span>Mode Otomatis (Fuzzy)</span>
                    <strong>{{ $autoUnitsCount }} Unit</strong>
                </div>
                <div class="kfh-stat-box">
                    <span>Mode Manual Teknisi</span>
                    <strong>{{ $manualUnitsCount }} Unit</strong>
                </div>
            </div>
        </div>

        <div class="kfh-right">
            <div class="kfh-gauge-wrap">
                <svg viewBox="0 0 110 110" width="108" height="108">
                    <circle cx="55" cy="55" r="44" fill="none" stroke="rgba(255,255,255,0.16)" stroke-width="10"/>
                    <circle cx="55" cy="55" r="44" fill="none" stroke="#d9ff62" stroke-width="10" stroke-linecap="round"
                            stroke-dasharray="{{ round(2 * 3.14159 * 44 * $bebanPersen / 100, 2) }} {{ round(2 * 3.14159 * 44, 2) }}"
                            transform="rotate(-90 55 55)"/>
                </svg>
                <div class="kfh-gauge-txt">
                    <strong>{{ $bebanPersen }}%</strong>
                    <span>Beban Sistem</span>
                </div>
            </div>

            <form method="POST" action="{{ route('kontrol-aktuator.dosing') }}">
                @csrf
                <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
                <button type="submit" class="kfh-dosing-btn" title="Injeksi Buffer pH Terukur 2 mL (QoS 2)">
                    <i class="bi bi-droplet-fill"></i>
                    <span>Injeksi Dosing Instan &rarr;</span>
                </button>
            </form>
        </div>
    </div>
</section>

{{-- 2. DAFTAR PERANGKAT AKTUATOR FISIK TAMBAK (GRID 2x2 SESUAI FIGMA 1:74) --}}
<div class="ka-list-heading">
    <div>
        <h2>Daftar Perangkat Aktuator Fisik Tambak</h2>
        <p>Dapat dialihkan antara Otomatis (Autopilot Fuzzy) atau Manual Operator</p>
    </div>

    <form method="POST" action="{{ route('kontrol-aktuator.mode') }}" id="formSwitchMode">
        @csrf
        <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
        <input type="hidden" name="mode" id="inputTargetMode" value="{{ $modeOtomatis ? 'manual' : 'auto' }}">
        <button type="button" class="ka-switch-mode-btn" id="btnSecondaryMode">
            <i class="bi {{ $modeOtomatis ? 'bi-hand-index-thumb' : 'bi-robot' }}"></i>
            <span>{{ $modeOtomatis ? 'Beralih ke Mode Manual' : 'Aktifkan Autopilot Fuzzy' }}</span>
        </button>
    </form>
</div>

<div class="ka-figma-grid">
    @foreach ($aktuatorCards as $alat)
        <article class="ka-figma-card {{ $alat['aktif'] ? 'is-active' : '' }}" id="card-{{ $alat['id'] }}">
            <div class="kafc-top">
                <span class="kafc-mode-pill {{ $alat['mode'] === 'auto' ? 'mode-auto' : 'mode-manual' }}">
                    Mode: {{ $alat['mode'] === 'auto' ? 'Auto' : 'Manual' }}
                </span>
                <span class="kafc-state-pill {{ $alat['aktif'] ? 'state-on' : 'state-off' }}">
                    <i class="dot"></i> {{ $alat['aktif'] ? 'AKTIF' : 'STANDBY' }}
                </span>
            </div>

            <div class="kafc-Identity">
                <div class="kafc-icon {{ $alat['aktif'] ? 'icon-on' : 'icon-off' }}">
                    <i class="bi {{ $alat['icon'] }}"></i>
                </div>
                <div>
                    <h3>{{ $alat['nama'] }}</h3>
                    <span>{{ $alat['kode_alat'] }}</span>
                </div>
            </div>

            <div class="kafc-metrics">
                <div>
                    <span class="kafcm-lbl">Daya Listrik</span>
                    <strong class="kafcm-val">{{ $alat['daya'] }} W</strong>
                </div>
                <div>
                    <span class="kafcm-lbl">Siklus Kerja</span>
                    <strong class="kafcm-val">{{ $alat['siklus'] }}</strong>
                </div>
            </div>

            <div class="kafc-rule-chip">
                <i class="bi bi-cpu"></i>
                <span>{{ $alat['aturan'] }}</span>
            </div>

            <p class="kafc-desc">{{ $alat['deskripsi'] }}</p>

            <div class="kafc-footer">
                <span class="kafc-confirm-txt">
                    <i class="bi bi-clock"></i> {{ $alat['konfirmasi'] }}
                </span>

                <form method="POST" action="{{ route('kontrol-aktuator.toggle') }}" class="form-toggle-actuator" data-auto="{{ $modeOtomatis ? '1' : '0' }}" data-nama="{{ $alat['nama'] }}" data-next="{{ $alat['aktif'] ? 'off' : 'on' }}">
                    @csrf
                    <input type="hidden" name="kode_unit" value="{{ $unitCode }}">
                    <input type="hidden" name="aktuator" value="{{ $alat['id'] }}">
                    <input type="hidden" name="state" value="{{ $alat['aktif'] ? 'off' : 'on' }}">
                    <button type="submit" class="kafc-switch {{ $alat['aktif'] ? 'sw-on' : 'sw-off' }}" title="Klik untuk mengubah status {{ $alat['nama'] }}">
                        <span class="sw-text">{{ $alat['aktif'] ? 'ON' : 'OFF' }}</span>
                        <span class="sw-knob"></span>
                    </button>
                </form>
            </div>
        </article>
    @endforeach
</div>

{{-- 3. LOG AUDIT KEPUTUSAN OTOMATIS & INTERVENSI MANUAL --}}
<section class="fz-section-card" style="margin-top:24px;">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">LOG AUDIT KENDALI</span>
            <h2>Riwayat Eksekusi Aktuator &amp; Perintah MQTT QoS 2</h2>
            <p>Rekam jejak keputusan mesin fuzzy dan intervensi manual operator pada {{ $unitName }}.</p>
        </div>
    </div>

    <div class="table-wrap" style="margin-top:12px;">
        <table class="fz-rules-table">
            <thead>
                <tr>
                    <th>Waktu</th>
                    <th>Aktuator</th>
                    <th>Aksi</th>
                    <th>Pemicu / Aturan</th>
                    <th>Operator</th>
                    <th>Topik MQTT</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($recentLogs as $lg)
                    <tr>
                        <td>{{ $lg->executed_at->format('d M Y, H:i') }}</td>
                        <td><strong>{{ $lg->aktuator }}</strong></td>
                        <td><span class="fz-rule-badge">{{ $lg->aksi }}</span></td>
                        <td>{{ $lg->aturan_aktif }} (Skor {{ number_format((float) $lg->skor_fuzzy, 1, ',', '.') }})</td>
                        <td>{{ $lg->operator ?? 'ESP32' }}</td>
                        <td><code>{{ $lg->mqtt_topic }}</code> (QoS {{ $lg->qos }})</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" style="text-align:center; padding:16px; color:#64748b;">Belum ada riwayat kontrol.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
</section>

{{-- MODAL KONFIRMASI OVERRIDE / MODE MANUAL --}}
<div class="ka-modal-backdrop" id="modalBackdrop" aria-hidden="true">
    <div class="ka-modal" role="dialog" aria-modal="true" aria-labelledby="modalTitle">
        <div class="ka-modal-icon">
            <i class="bi bi-exclamation-triangle-fill"></i>
        </div>
        <h3 id="modalTitle">Konfirmasi Kendali Manual?</h3>
        <p id="modalDesc">Sistem akan beralih ke Mode Manual Operator dan mengirim perintah ke topik <code>crab/{{ $unitCode }}/actuator/cmd</code> (QoS 2).</p>
        <div class="ka-modal-actions">
            <button type="button" class="ka-btn-cancel" id="btnBatalModal">Batal</button>
            <button type="button" class="ka-btn-confirm" id="btnKonfirmasiManual">Ya, Konfirmasi</button>
        </div>
    </div>
</div>

@endsection

@push('scripts')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const modal = document.getElementById('modalBackdrop');
    const modalTitle = document.getElementById('modalTitle');
    const modalDesc = document.getElementById('modalDesc');
    const btnBatal = document.getElementById('btnBatalModal');
    const btnKonfirmasi = document.getElementById('btnKonfirmasiManual');
    const formSwitchMode = document.getElementById('formSwitchMode');
    let pendingForm = null;

    function openConfirm(title, desc, formToSubmit) {
        pendingForm = formToSubmit;
        if (modalTitle) modalTitle.textContent = title;
        if (modalDesc) modalDesc.textContent = desc;
        modal.classList.add('ka-modal-open');
        modal.setAttribute('aria-hidden', 'false');
    }

    function closeConfirm() {
        modal.classList.remove('ka-modal-open');
        modal.setAttribute('aria-hidden', 'true');
        pendingForm = null;
    }

    [document.getElementById('btnTriggerModeModal'), document.getElementById('btnSecondaryMode')].forEach(btn => {
        btn?.addEventListener('click', function () {
            const target = document.getElementById('inputTargetMode')?.value;
            if (target === 'manual') {
                openConfirm(
                    'Beralih ke Mode Manual Operator?',
                    'Kontrol otomatis Fuzzy Mamdani akan dijeda sementara hingga Anda mengaktifkan kembali Autopilot.',
                    formSwitchMode
                );
            } else {
                formSwitchMode?.submit();
            }
        });
    });

    document.querySelectorAll('.form-toggle-actuator').forEach(form => {
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            const nama = this.getAttribute('data-nama');
            const next = (this.getAttribute('data-next') || 'on').toUpperCase();
            openConfirm(
                `Ubah ${nama} ke ${next}?`,
                `Perintah kendali manual untuk ${nama} (${next}) akan dicatat di log audit dan dikirim melalui MQTT QoS 2.`,
                this
            );
        });
    });

    btnBatal?.addEventListener('click', closeConfirm);
    modal?.addEventListener('click', e => { if (e.target === modal) closeConfirm(); });
    btnKonfirmasi?.addEventListener('click', function () {
        if (pendingForm) pendingForm.submit();
    });
});
</script>
@endpush

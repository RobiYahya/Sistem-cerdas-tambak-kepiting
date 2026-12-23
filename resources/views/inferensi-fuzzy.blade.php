@extends('layouts.app')

@section('title', 'Analisis Kualitas Air')

@section('content')

@php
    $unitCode = $selectedDevice['id'] ?? null;
    $unitName = $selectedDevice['nama'] ?? 'DS18B20 test-01';
@endphp

@include('partials.wadah-page-header', [
    'breadcrumbCurrent' => 'Analisis Kualitas Air',
    'pageTitle'         => 'Analisis & Inferensi Fuzzy',
    'pageSubtitle'      => 'Lihat kondisi air, pembacaan terakhir, dan dasar rekomendasi.',
])

@if ($fuzzyAvailable)
<section class="fz-edge-banner">
    <div class="fz-edge-icon">
        <img src="{{ asset('images/figma/fuzzy-chip.svg') }}" alt="">
    </div>
    <div class="fz-edge-body">
        <div class="fz-edge-top">
            <h3>Penelusuran inferensi di Laravel</h3>
            <span class="fz-mqtt-pill">Perangkat fisik</span>
        </div>
        <p>
            Empat tahap berikut menunjukkan cara sistem mengubah enam pembacaan menjadi satu skor. Hasil model tindakan adalah {{ $eval['aksi_ringkas'] ?: 'melanjutkan pemantauan' }}.
        </p>
    </div>
</section>
@endif

@if ($selectedDevice || $legacy)
    <section class="fz-section-card" aria-labelledby="water-summary">
        <h2 id="water-summary">Ringkasan kualitas air</h2>
        @if ($fuzzyAvailable)
            <p><strong>{{ $agregasi['status'] }} · {{ $agregasi['format'] }} dari 100</strong></p>
            <h3>Rekomendasi tindakan</h3>
            <p>{{ match ($agregasi['status']) {
                'Buruk' => 'Periksa kondisi wadah dan pembacaan sensor segera. Hubungi teknisi untuk menentukan penanganan yang aman.',
                'Kurang Baik' => 'Periksa parameter di bawah dan bandingkan dengan pengukuran lapangan sebelum menyesuaikan kondisi air.',
                default => 'Lanjutkan pemantauan dan perhatikan perubahan pembacaan dari waktu ke waktu.',
            } }}</p>
        @else
            <p><strong>Skor belum tersedia.</strong> {{ match (true) {
                $latestStatus === 'sensor_fault' => 'Periksa gangguan sensor di halaman Diagnostik & Kalibrasi.',
                !$complete => 'Analisis membutuhkan pembacaan lengkap dari enam sensor.',
                !$fresh => 'Pembacaan terakhir sudah kedaluwarsa. Periksa koneksi perangkat.',
                default => 'Periksa koneksi, status perangkat, atau pengaturan batas fuzzy.',
            } }}</p>
        @endif
        @if ($sampleAt)
            <p>Pembacaan terakhir {{ $sampleAt->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB.</p>
        @endif
        <dl class="release-facts">
            @foreach ($parameters as $sensor => $parameter)
                <div><dt>{{ $parameter['short'] }}</dt><dd>{{ $inputs[$sensor] === null ? 'Belum ada data' : number_format($inputs[$sensor], 2, ',', '.') . ($sensor === 'ph' ? '' : ' ' . $parameter['unit']) }}</dd></div>
            @endforeach
        </dl>
    </section>

    <section class="fz-section-card">
        <h2>Riwayat {{ strtolower($historyLabel) }}</h2>
        @if ($history->contains(fn ($reading) => $reading['value'] !== null))
            <div class="prototype-plot">
                <canvas id="ska-history" role="img" aria-label="Grafik {{ strtolower($historyLabel) }} dari {{ $history->count() }} pembacaan"></canvas>
            </div>
            @push('styles')
                <link rel="stylesheet" href="{{ asset('css/prototype-monitor.css') }}">
            @endpush
            @push('scripts')
                <script>
                    document.addEventListener('DOMContentLoaded', () => {
                        if (!window.Chart) return;
                        new window.Chart(document.getElementById('ska-history'), {
                            type: 'line',
                            data: {
                                labels: {{ Illuminate\Support\Js::from($history->map(fn ($sample) => Illuminate\Support\Carbon::parse($sample['time'])->timezone('Asia/Jakarta')->format('d/m H:i:s'))) }},
                                datasets: [{label: {{ Illuminate\Support\Js::from($historyLabel . ' (' . $historyUnit . ')') }}, data: {{ Illuminate\Support\Js::from($history->pluck('value')) }}, borderColor: '#13633f', backgroundColor: '#13633f12', fill: true, pointRadius: 2, borderWidth: 2, spanGaps: false}],
                            },
                            options: {maintainAspectRatio: false, plugins: {legend: {display: false}}, scales: {x: {ticks: {maxTicksLimit: 4, maxRotation: 0}, grid: {display: false}}, y: {{ Illuminate\Support\Js::from($historyUnit === '/100' ? ['min' => 0, 'max' => 100] : ['title' => ['display' => true, 'text' => $historyUnit]]) }}}},
                        });
                    });
                </script>
            @endpush
        @else
            <p>Grafik tersedia setelah perangkat mengirim pembacaan yang valid.</p>
        @endif
        @if ($unitCode)
            <a href="{{ route('riwayat-sensor', ['device' => $unitCode]) }}">Buka riwayat pembacaan</a>
        @endif
    </section>
@else
    @include('partials.module-empty', ['title' => 'Belum ada perangkat', 'description' => 'Hubungkan satu wadah dari Perangkat Saya untuk melihat analisis.'])
@endif

@if ($fuzzyAvailable)
<details class="release-disclosure" open>
    <summary>Detail perhitungan fuzzy dan pengaman aktuator</summary>


{{-- 2. TAHAP 1 — FUZZIFIKASI 6 PARAMETER SENSOR & KURVA TRAPESIUM [a, b, c, d] --}}
<section class="fz-section-card">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">TAHAP 1</span>
            <h2>Fuzzifikasi 6 Parameter Sensor &amp; Kurva Trapesium [a, b, c, d]</h2>
            <p>Derajat keanggotaan &mu; &isin; [0, 1] untuk pembacaan terkini pada {{ $unitName }}.</p>
        </div>
        @if ($isTeknisi)
            <a href="{{ route('pengaturan', ['device' => $unitCode]) }}" class="fz-btn-outline-green">
                <i class="bi bi-sliders"></i>
                <span>Pengaturan batas fuzzy</span>
            </a>
        @endif
    </div>

    <div class="fz-param-grid">
        @foreach ($fuzzCards as $fc)
            <article class="fz-param-card">
                <div class="fz-pc-top">
                    <span class="fz-pc-title">{{ $fc['label'] }}</span>
                    <span class="fz-pc-key">{{ $fc['key'] }}</span>
                </div>
                <div class="fz-pc-val">
                    <strong>{{ $fc['nilai'] }}</strong>
                    <small>{{ $fc['satuan'] }}</small>
                </div>

                {{-- Kurva Trapesium Dinamis SVG --}}
                <div class="fz-curve-box">
                    <svg viewBox="0 0 338 66" class="fz-curve-svg" xmlns="http://www.w3.org/2000/svg">
                        <line x1="14" y1="56" x2="324" y2="56" stroke="#cbd5e1" stroke-width="1"/>
                        @foreach ($fc['polygons'] as $poly)
                            <polygon points="{{ $poly['points'] }}" fill="{{ $poly['fill'] }}" stroke="{{ $poly['stroke'] }}" stroke-width="1.6" stroke-linejoin="round"/>
                        @endforeach
                        <line x1="{{ $fc['marker_x'] }}" y1="6" x2="{{ $fc['marker_x'] }}" y2="58" stroke="#0f172a" stroke-width="1.6" stroke-dasharray="3 2"/>
                        <circle cx="{{ $fc['marker_x'] }}" cy="10" r="3.2" fill="#0f172a"/>
                    </svg>
                </div>

                {{-- 3 Himpunan Linguistik & Bar Derajat Keanggotaan --}}
                <div class="fz-sets-list">
                    @foreach ($fc['sets'] as $st)
                        <div class="fz-set-row">
                            <div class="fz-set-text">
                                <span>{{ $st['term'] }} {{ $st['abcd'] }}</span>
                                <strong>&mu; = {{ $st['mu_fmt'] }}</strong>
                            </div>
                            <div class="fz-set-track">
                                <div class="fz-set-fill" style="width: {{ $st['pct'] }}%; background: {{ $st['bar_col'] }};"></div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </article>
        @endforeach
    </div>
</section>

{{-- 3. SPLIT ROW: TAHAP 2 (INDEKS SUB-FIS) & TAHAP 4 (DEFUZZIFIKASI SKA CENTROID) --}}
<div class="fz-stage24-grid">
    {{-- Kiri: Tahap 2 --}}
    <section class="fz-section-card" style="margin-bottom:0;">
        <span class="fz-stage-badge">TAHAP 2</span>
        <h2 style="margin-top:8px; font-size:18px; font-weight:700;">Indeks Sub-FIS Hierarkis (FIS-1 s/d FIS-3)</h2>
        <p style="font-size:12.5px; color:#64748b; margin-top:4px;">Agregasi parsial dari setiap kelompok sensor.</p>

        <div class="fz-subfis-list">
            @foreach ($subSistem as $sub)
                <div class="fz-subfis-item">
                    <div class="fz-sfi-top">
                        <div>
                            <div class="fz-sfi-title-row">
                                <span class="fz-fis-pill">{{ $sub['kode'] }}</span>
                                <strong>{{ $sub['nama'] }}</strong>
                            </div>
                            <span class="fz-sfi-desc">{{ $sub['subtitle'] }}</span>
                        </div>
                        <div class="fz-sfi-score">
                            <strong>{{ $sub['format'] }}</strong>
                            <small>/100</small>
                        </div>
                    </div>
                    <div class="fz-sfi-bar">
                        <div class="fz-sfi-fill" style="width: {{ min(100, max(0, $sub['nilai'])) }}%;"></div>
                    </div>
                </div>
            @endforeach
        </div>
    </section>

    {{-- Kanan: Tahap 4 --}}
    <section class="fz-centroid-forest-card">
        <div class="fz-cfc-top">
            <span class="fz-cfc-stage">TAHAP 4 &middot; FIS-4 CENTROID</span>
            <span class="fz-cfc-status"><i class="dot"></i> {{ strtoupper($agregasi['status']) }}</span>
        </div>

        <h2>Defuzzifikasi SKA &amp; Klasifikasi Kualitas Air</h2>
        <p>Luaran Status Kualitas Air (SKA) berdasarkan skor centroid z* terkini.</p>

        <div class="fz-cfc-middle">
            <div>
                <span class="fz-cfc-lbl">Skor Centroid z*</span>
                <strong class="fz-cfc-big">{{ $agregasi['format'] }}</strong>
            </div>
            <div class="fz-cfc-gauge">
                <svg viewBox="0 0 110 110" width="104" height="104">
                    <circle cx="55" cy="55" r="44" fill="none" stroke="rgba(255,255,255,0.18)" stroke-width="10"/>
                    <circle cx="55" cy="55" r="44" fill="none" stroke="#d7ff59" stroke-width="10" stroke-linecap="round"
                            stroke-dasharray="{{ round(2 * 3.14159 * 44 * $agregasi['skor'] / 100, 2) }} {{ round(2 * 3.14159 * 44, 2) }}"
                            transform="rotate(-90 55 55)"/>
                </svg>
                <div class="fz-cfc-gauge-txt">
                    <strong>{{ $agregasi['format'] }}</strong>
                    <span>SKA Final</span>
                </div>
            </div>
        </div>
        @php
            $centroidCurve = implode(' ', array_map(fn (array $point): string => (12 + 3 * $point['z']) . ',' . (78 - 64 * $point['mu']), $agregasi['curve']));
            $centroidPosition = 12 + 3 * $agregasi['skor'];
        @endphp
        <figure class="release-centroid">
            <svg viewBox="0 0 326 94" role="img" aria-label="Kurva agregasi dengan centroid pada skor {{ $agregasi['format'] }}">
                <path d="M12,12 V78 H312" fill="none" stroke="#aac4d1"/>
                <polyline points="{{ $centroidCurve }}" fill="none" stroke="#7fe1cb" stroke-width="2"/>
                <line x1="{{ $centroidPosition }}" y1="10" x2="{{ $centroidPosition }}" y2="78" stroke="#fff" stroke-dasharray="3 3"/>
                <text x="12" y="91" fill="#fff" font-size="10">0</text>
                <text x="312" y="91" fill="#fff" font-size="10" text-anchor="end">100</text>
            </svg>
            <figcaption>Garis putus-putus menunjukkan titik pusat kurva agregasi yang digunakan sebagai skor.</figcaption>
        </figure>

        @php
            $skaNow = strtolower($agregasi['status']);
        @endphp
        <div class="fz-cfc-tiers">
            <div class="fz-tier-box {{ $skaNow === 'buruk' ? 'active' : '' }}">
                <strong>Buruk</strong>
                <span>&lt; 30</span>
            </div>
            <div class="fz-tier-box {{ $skaNow === 'kurang baik' ? 'active' : '' }}">
                <strong>Kurang Baik</strong>
                <span>30–54,9</span>
            </div>
            <div class="fz-tier-box {{ $skaNow === 'baik' ? 'active' : '' }}">
                <strong>Baik</strong>
                <span>55–81,9</span>
            </div>
            <div class="fz-tier-box {{ $skaNow === 'sangat baik' ? 'active' : '' }}">
                <strong>Sangat Baik</strong>
                <span>&ge; 82</span>
            </div>
        </div>
    </section>
</div>

{{-- 4. TAHAP 3 — ATURAN FUZZY AKTIF (BASIS R1–R54 KUALITAS & A1–A14 KONTROL) --}}
<section class="fz-section-card" style="margin-top:22px;">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">TAHAP 3</span>
            <h2 id="pager-rules">Aturan Fuzzy Aktif (Basis R1–R54 Kualitas &amp; A1–A14 Kontrol)</h2>
            <p>Aturan dengan kekuatan penyulutan (&alpha;-predikat &gt; 0) pada siklus inferensi terakhir.</p>
        </div>
        <span class="fz-count-pill">{{ $aturanAktif->total() }} aturan menyulut</span>
    </div>

    <div class="table-wrap" style="margin-top:14px;">
        <table class="fz-rules-table">
            <thead>
                <tr>
                    <th>Kode</th>
                    <th>Kelompok Basis</th>
                    <th>Anteseden (IF)</th>
                    <th>&alpha;-Predikat</th>
                    <th>Konsekuen (THEN)</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($aturanAktif as $r)
                    <tr>
                        <td><span class="fz-rule-badge">{{ $r['id'] }}</span></td>
                        <td class="fz-td-group">{{ $r['kelompok'] }}</td>
                        <td class="fz-td-ant">{{ $r['anteseden'] }}</td>
                        <td><strong>{{ number_format((float) $r['alpha'], 2, ',', '.') }}</strong></td>
                        <td>{{ $r['konsekuen'] }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align:center; color:#64748b; padding:18px;">Tidak ada aturan aktif pada siklus ini.</td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <x-pager :rows="$aturanAktif" label="Halaman aturan aktif" />
</section>

{{-- 5. PROTEKSI HARDWARE — SAFETY INTERLOCK AKTUATOR 12V DC (ATURAN A4, A5, A8, A10, A13) --}}
<section class="fz-section-card">
    <div class="fz-sec-head">
        <div>
            <span class="fz-stage-badge">PROTEKSI HARDWARE</span>
            <h2>Safety Interlock Aktuator 12V DC (Aturan A4, A5, A8, A10, A13)</h2>
            <p>Aturan proteksi hasil evaluasi Laravel. Penerapan pada relay menunggu commissioning.</p>
        </div>
        @if ($isTeknisi)
        <a href="{{ route('kontrol-aktuator', ['device' => $unitCode]) }}" class="fz-btn-outline-green">
            <i class="bi bi-sliders"></i>
            <span>Buka Kontrol Aktuator</span>
        </a>
        @endif
    </div>

    <div class="fz-interlock-grid">
        @foreach ($safetyInterlocks as $il)
            <article class="fz-interlock-card">
                <div class="fz-il-top">
                    <span class="fz-il-code">{{ $il['kode'] }}</span>
                    <h4>{{ $il['judul'] }}</h4>
                    @if ($eval['interlocks'][$il['kode']] ?? false)<strong>Aktif pada evaluasi</strong>@endif
                </div>
                <p class="fz-il-cond">{{ $il['kondisi'] }}</p>
                <div class="fz-il-action">
                    <i class="bi bi-shield-check"></i>
                    <span>{{ $il['aksi'] }}</span>
                </div>
            </article>
        @endforeach
    </div>
</section>

</details>
@endif
@endsection

@extends('layouts.app')

@section('title', 'Kontrol Aktuator')

@section('content')
@include('partials.wadah-page-header', [
    'pageTitle' => 'Kontrol Aktuator Wadah',
    'pageSubtitle' => 'Pantau konfirmasi relay dan kelola mode kendali perangkat.',
])

@php
    $relayInfo = [
        'aerator' => ['Aerator', 'Aerasi oksigen terlarut', 'relay-aerator'],
        'pompa_sirkulasi' => ['Pompa sirkulasi', 'Resirkulasi air', 'relay-pump'],
        'dosing_pump' => ['Pompa dosis', 'Dosis sesuai hasil komisioning', 'relay-dosing'],
        'solenoid_valve' => ['Katup solenoid', 'Distribusi air', 'relay-valve'],
    ];
    $confirmedStates = collect($selectedModel->actuator_states)->only(array_keys($relayInfo))
        ->filter(fn ($state) => isset($state['acknowledged_at'], $state['aktif']));
    $isManual = $selectedModel->mode_kontrol === 'manual';
@endphp

<section class="ka-forest-hero" aria-labelledby="control-summary-title">
    <p class="kfh-code">{{ $selectedDevice['id'] }} · {{ $selectedDevice['nama'] }}</p>
    <div class="control-hero-heading">
        <div>
            <h2 id="control-summary-title">Status Kendali Aktuator Wadah</h2>
            <p>{{ $controlsAvailable ? 'Mode dan perintah berubah setelah mendapat konfirmasi dari perangkat.' : 'Kontrol fisik terkunci sampai komisioning enam sensor dan uji keselamatan relay berhasil.' }}</p>
        </div>
        <span class="csf-badge-white">{{ $controlsAvailable ? ($isManual ? 'Manual' : 'Auto Autopilot') : 'Kontrol fisik terkunci' }}</span>
    </div>
    <dl class="control-hero-stats">
        <div><dt>Relay terkonfirmasi aktif</dt><dd>{{ $confirmedStates->isEmpty() ? '—' : $confirmedStates->where('aktif', true)->count() }}</dd></div>
        <div><dt>Relay sudah melapor</dt><dd>{{ $confirmedStates->count() }} / {{ count($relayInfo) }}</dd></div>
        <div><dt>Koneksi wadah</dt><dd>{{ $selectedDevice['status'] === 'online' ? 'Online' : 'Belum online' }}</dd></div>
    </dl>
    @if ($controlsAvailable)
        <form class="control-mode-action" method="POST" action="{{ route('kontrol-aktuator.mode') }}">
            @csrf
            <input type="hidden" name="kode_unit" value="{{ $selectedModel->kode_unit }}">
            <input type="hidden" name="action" value="{{ $isManual ? 'auto' : 'manual' }}">
            <label><input type="checkbox" name="confirmed" value="1" required> Konfirmasi perubahan mode</label>
            <button type="submit" class="fz-btn-outline-green">Ajukan mode {{ $isManual ? 'otomatis' : 'manual' }}</button>
        </form>
    @endif
</section>

<section class="control-relay-section" aria-labelledby="control-relay-title">
    <h2 id="control-relay-title">Daftar Perangkat Aktuator Fisik Tambak</h2>
    <p>Setiap kartu menampilkan status terakhir yang dikonfirmasi ESP32.</p>
    <div class="control-relay-grid">
        @foreach ($relayInfo as $key => [$label, $description, $icon])
            @php($state = $confirmedStates->get($key))
            <article class="ka-act-card control-relay-card">
                <header>
                    <span class="control-relay-icon"><img src="{{ asset('images/figma/'.$icon.'.svg') }}" alt=""></span>
                    <div><h3>{{ $label }}</h3><p>{{ $description }}</p></div>
                    <span class="wadah-status-pill {{ ($state['aktif'] ?? false) ? 'online' : 'offline' }}">
                        {{ $state === null ? 'Belum dilaporkan' : ($state['aktif'] ? 'Aktif' : 'Nonaktif') }}
                    </span>
                </header>
                <p class="control-relay-time">{{ $state === null ? 'Belum ada konfirmasi relay' : 'Dikonfirmasi '.\Illuminate\Support\Carbon::parse($state['acknowledged_at'])->timezone('Asia/Jakarta')->format('d/m/Y H:i').' WIB' }}</p>
                @if ($controlsAvailable)
                    <form class="control-relay-action" method="POST" action="{{ route('kontrol-aktuator.toggle') }}">
                        @csrf
                        <input type="hidden" name="kode_unit" value="{{ $selectedModel->kode_unit }}">
                        <input type="hidden" name="actuator" value="{{ $key }}">
                        @if ($isManual)
                            <label>Durasi (detik)
                                <input type="number" name="duration" min="1" max="{{ in_array($key, ['dosing_pump', 'solenoid_valve'], true) ? 15 : 900 }}">
                            </label>
                        @endif
                        <label><input type="checkbox" name="confirmed" value="1" required> Konfirmasi perintah {{ $label }}</label>
                        <div>
                            @if ($isManual)
                                <button name="action" value="pulse" class="fz-btn-outline-green">Aktifkan terbatas</button>
                            @endif
                            <button name="action" value="off" class="fz-btn-outline-green">Matikan</button>
                        </div>
                    </form>
                @endif
            </article>
        @endforeach
    </div>
</section>

<section class="fz-section-card">
    <h2 id="pager-commands">Perintah terakhir</h2>
    <ul class="release-events">
        @forelse ($commands as $command)
            <li>{{ $command->aktuator }} · {{ $command->aksi }} · {{ $command->operator }} · {{ match ($command->outcome) {
                'applied' => 'Dikonfirmasi',
                'rejected' => 'Ditolak perangkat',
                'failed' => 'Gagal',
                'timeout' => 'Tenggat ACK habis',
                'pending' => 'Menunggu ACK',
                default => 'Status belum dilaporkan',
            } }}</li>
        @empty
            <li>Belum ada perintah aktuator.</li>
        @endforelse
    </ul>
    <x-pager :rows="$commands" label="Halaman perintah" />
    <a class="fz-btn-outline-green" href="{{ route('diagnostik-kalibrasi', ['device' => $selectedDevice['id']]) }}">Periksa kesiapan perangkat</a>
</section>
@endsection

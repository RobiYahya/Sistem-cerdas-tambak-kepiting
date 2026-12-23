@extends('layouts.app')

@section('title', 'Pengaturan Sistem')
@include('partials.tech-styles')

@section('content')
@php
    $unitCode = $selectedDevice['id'] ?? null;
    $temperatureOnly = $selectedModel?->sensor_profile === 'ds18b20';
    $canConfigure = $unitCode && $selectedModel->status_aktif && ! $temperatureOnly;
    $channelConfig = [
        'Telegram' => filled(config('services.aquacrab.telegram_bot_token')),
        'WhatsApp' => filled(config('services.aquacrab.fonnte_token')),
    ];
@endphp

@include('partials.wadah-page-header', [
    'pageTitle' => 'Pengaturan Sistem',
    'pageSubtitle' => $canConfigure ? 'Atur interval pemantauan dan batas nilai untuk analisis kualitas air.' : 'Tinjau pengaturan perangkat, broker MQTT, dan kanal notifikasi.',
])

<div class="tech-page tech-grid">
    @if ($canConfigure)
        <form class="tech-stack tech-form" method="POST" action="{{ route('pengaturan.fuzzy') }}" id="system-settings">
            @csrf
            <input type="hidden" name="kode_unit" value="{{ $unitCode }}">

            <section class="tech-card">
                <x-tech-heading icon="stopwatch" title="Parameter Waktu Telemetri" />
                <p class="tech-intro">Sesuaikan interval server dengan interval yang dipakai firmware ESP32.</p>
                <div class="tech-fields">
                    <label>Pengambilan data sensor
                        <span class="tech-input-unit">
                            <input type="number" name="interval_akuisisi" min="30" max="3600" value="{{ old('interval_akuisisi', $intervalAkuisisi) }}" required>
                            <span>detik</span>
                        </span>
                        <small>30–3.600 detik</small>
                    </label>
                    <label>Heartbeat perangkat
                        <span class="tech-input-unit">
                            <input type="number" name="interval_heartbeat" min="15" max="900" value="{{ old('interval_heartbeat', $intervalHeartbeat) }}" required>
                            <span>detik</span>
                        </span>
                        <small>15–900 detik</small>
                    </label>
                </div>
                <p class="tech-hint"><i class="bi bi-info-circle"></i>Perangkat dianggap offline setelah 15 menit tanpa komunikasi.</p>
            </section>

            <section class="tech-card">
                <x-tech-heading icon="sliders" title="Parameter fuzzy" />
                <p class="tech-intro">Buka parameter untuk mengatur batas trapesium. Gunakan urutan <b>a ≤ b ≤ c ≤ d</b> dengan <b>a &lt; d</b>.</p>
                <div class="tech-sensors">
                    @foreach ($fuzzyParams as $pKey => $pMeta)
                        @php
                            $invalid = $errors->has("sets.$pKey.*") || session('invalid_parameter') === $pKey;
                        @endphp
                        <details class="tech-fold" @if ($invalid) open @endif>
                            <summary>
                                <x-sensor-icon :sensor="$pKey" />
                                <span class="tech-summary-title">{{ $pMeta['name'] }}{{ $pKey === 'ph' ? '' : ' ('.$pMeta['unit'].')' }}</span>
                                <span class="tech-count">{{ count($pMeta['sets']) }} himpunan</span>
                            </summary>
                            <div class="tech-fold-body">
                                <p class="tech-intro">{{ $pMeta['label'] }}</p>
                                @foreach ($pMeta['sets'] as $term => $abcd)
                                    <fieldset class="tech-limits">
                                        <legend>{{ $term }}</legend>
                                        @foreach (['a', 'b', 'c', 'd'] as $idx => $letter)
                                            <label>{{ $letter }}
                                                <input type="number" step="any" required
                                                    name="sets[{{ $pKey }}][{{ $term }}][{{ $letter }}]"
                                                    value="{{ old('sets.'.$pKey.'.'.$term.'.'.$letter, $abcd[$idx]) }}"
                                                    aria-label="{{ $pMeta['label'] }} {{ $term }} {{ $letter }}">
                                            </label>
                                        @endforeach
                                    </fieldset>
                                @endforeach
                            </div>
                        </details>
                    @endforeach
                </div>
                <div class="tech-actions end">
                    <button type="submit" class="tech-button primary"><i class="bi bi-check2"></i>Simpan pengaturan</button>
                </div>
            </section>
        </form>
        @push('scripts')
            <script>
                document.getElementById('system-settings').addEventListener('invalid', event => {
                    const group = event.target.closest('details');
                    if (group) group.open = true;
                }, true);
            </script>
        @endpush
    @elseif ($unitCode)
        <section class="tech-card">
            <x-tech-heading icon="cpu" title="Pemantauan perangkat" />
            <dl class="tech-facts">
                <div><dt>Perangkat</dt><dd>{{ $selectedDevice['nama'] }}</dd></div>
                <div><dt>Penerimaan data</dt><dd>{{ $selectedModel->status_aktif ? 'Diaktifkan' : 'Dinonaktifkan' }}</dd></div>
                @if ($temperatureOnly)
                    <div><dt>Sensor</dt><dd>Suhu DS18B20</dd></div>
                @endif
                <div><dt>Interval pengukuran</dt><dd>{{ $intervalAkuisisi }} detik</dd></div>
            </dl>
            <p class="tech-hint"><i class="bi bi-info-circle"></i>
                {{ ! $selectedModel->status_aktif ? 'Aktifkan perangkat di halaman Informasi Perangkat untuk melanjutkan pemantauan.' : 'DS18B20 hanya mengukur suhu air. Analisis fuzzy memerlukan enam parameter air.' }}
            </p>
            <div class="tech-actions">
                <a class="tech-button primary" href="{{ route('perangkat.show', ['device' => $unitCode]) }}#pengaturan">Pengaturan perangkat <i class="bi bi-arrow-right"></i></a>
                <a class="tech-button" href="{{ route('diagnostik-kalibrasi', ['device' => $unitCode]) }}">Lihat diagnostik</a>
            </div>
        </section>
    @else
        @include('partials.module-empty', ['title' => 'Belum ada wadah terdaftar', 'description' => 'Tambahkan wadah untuk mengatur interval dan parameter fuzzy.'])
    @endif

    <div class="tech-stack">
        <section class="tech-card">
            <x-tech-heading icon="hdd-network" title="Broker MQTT" />
            <p class="tech-intro">Konfigurasi layanan Laravel di server.</p>
            <dl class="tech-facts">
                <div><dt>Alamat server</dt><dd>{{ config('services.aquacrab.mqtt_host') }}:{{ config('services.aquacrab.mqtt_port') }}</dd></div>
                <div><dt>Transport</dt><dd>{{ config('services.aquacrab.mqtt_tls') ? 'TLS' : 'TCP lokal' }}</dd></div>
                <div><dt>Autentikasi</dt><dd>{{ filled(config('services.aquacrab.mqtt_client_cert')) ? 'Sertifikat klien' : (filled(config('services.aquacrab.mqtt_username')) ? 'Akun broker' : 'Belum dikonfigurasi') }}</dd></div>
                <div><dt>Pengiriman MQTT</dt><dd>{{ config('services.aquacrab.mqtt_publish_enabled') ? 'Diaktifkan' : 'Dinonaktifkan' }}</dd></div>
            </dl>
            @if ($selectedModel?->sensor_profile && $selectedModel->status_aktif)
                <a class="tech-link" href="{{ route('perangkat.show', $unitCode) }}#hubungkan">Koneksi MQTT perangkat <i class="bi bi-arrow-right"></i></a>
            @endif
        </section>
        <section class="tech-card">
            <x-tech-heading icon="bell" title="Kanal notifikasi" />
            <dl class="tech-facts tech-channels">
                <div><dt><i class="bi bi-window"></i>Aplikasi</dt><dd><a class="tech-link" href="{{ route('notifikasi-wadah', ['device' => $unitCode]) }}">Buka riwayat <i class="bi bi-arrow-right"></i></a></dd></div>
                @foreach ($channelConfig as $channel => $configured)
                    <div>
                        <dt><i class="bi bi-{{ strtolower($channel) }}"></i>{{ $channel }}</dt>
                        <dd>{{ $configured ? 'Konfigurasi tersedia' : 'Belum dikonfigurasi' }}</dd>
                    </div>
                @endforeach
            </dl>
            <p class="tech-hint"><i class="bi bi-{{ $dispatchLive ? 'send' : 'bell-slash' }}"></i>{{ $dispatchLive ? 'Pengiriman eksternal diaktifkan.' : 'Pengiriman eksternal dinonaktifkan.' }}</p>
        </section>
    </div>
</div>
@endsection

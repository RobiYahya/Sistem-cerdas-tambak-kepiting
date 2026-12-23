@extends('layouts.app')

@section('title', 'Informasi Perangkat')

@push('styles')
    <link rel="stylesheet" href="{{ asset('css/perangkat.css') }}?v={{ filemtime(public_path('css/perangkat.css')) }}">
@endpush
@include('partials.tech-styles')

@push('scripts')
    <script defer src="{{ asset('js/perangkat.js') }}?v={{ filemtime(public_path('js/perangkat.js')) }}"></script>
@endpush

@section('content')
    @php
        $managed = $device->sensor_profile !== null;
        $active = $device->status_aktif && $device->retired_at === null;
        $deviceQuery = ['device' => $device->kode_unit];
    @endphp
    @include('partials.wadah-page-header', [
        'pageTitle' => 'Informasi Perangkat',
        'pageSubtitle' => 'Pantau koneksi, perbarui identitas wadah, dan kelola sensor.',
    ])

    <div class="tech-page">
        <section class="tech-stack" id="uji-koneksi" aria-label="Status perangkat"
            @if ($active) data-device-status-url="{{ route('perangkat.status', $device->kode_unit) }}" @endif>
            <div class="tech-overview">
                <div>
                    <span><i class="bi bi-broadcast"></i> Status perangkat</span>
                    <strong data-status-value="label" data-state="{{ $deviceStatus['state'] }}">{{ $deviceStatus['label'] }}</strong>
                </div>
                <div>
                    <span><i class="bi bi-cpu"></i> Sensor aktif</span>
                    <strong data-status-value="active_sensors">{{ $deviceStatus['active_sensors'] }}</strong>
                </div>
                <div>
                    <span><i class="bi bi-wifi"></i> Sinyal Wi-Fi</span>
                    <strong data-status-value="rssi">{{ $deviceStatus['rssi'] !== null ? $deviceStatus['rssi'].' dBm' : 'Belum tersedia' }}</strong>
                </div>
                <div>
                    <span><i class="bi bi-clock"></i> Terakhir terlihat</span>
                    <strong data-status-value="last_seen">{{ $deviceStatus['last_seen'] ?? 'Belum terhubung' }}</strong>
                </div>
            </div>

            <div class="tech-grid">
                <section class="tech-card" id="pengaturan" aria-labelledby="device-settings-title">
                    <x-tech-heading id="device-settings-title" icon="pencil-square" title="Pengaturan perangkat" />
                    <form class="tech-form" action="{{ route('perangkat.update', $device->kode_unit) }}" method="POST">
                        @csrf
                        @method('PATCH')
                        <div class="tech-fields">
                            <label>Nama perangkat atau wadah<input name="nama" value="{{ old('nama', $device->nama) }}" required maxlength="120"></label>
                            <label>Lokasi<input name="lokasi" value="{{ old('lokasi', $device->lokasi) }}" required maxlength="150"></label>
                        </div>
                        <label><span>Deskripsi <small>(opsional)</small></span><textarea name="description" rows="3" maxlength="1000" placeholder="Contoh: Wadah di dekat pompa">{{ old('description', $device->description) }}</textarea></label>
                        @if ($managed)
                            @include('partials.perangkat-sensors', ['installedSensors' => old('installed_sensors', $device->installed_sensors ?? []), 'onlyTemperature' => $device->sensor_profile === 'ds18b20'])
                        @endif
                        <div class="tech-actions end">
                            <button class="tech-button primary" type="submit"><i class="bi bi-check2"></i>Simpan pengaturan</button>
                        </div>
                    </form>
                </section>
                <section class="tech-card">
                    <x-tech-heading icon="cpu" title="Identitas perangkat" />
                    <dl class="tech-facts">
                        <div><dt>Kode perangkat</dt><dd><code>{{ $device->kode_unit }}</code></dd></div>
                        <div><dt>Pemilik</dt><dd>{{ $selectedDevice['petambak'] }}</dd></div>
                        <div><dt>Waktu menyala</dt><dd data-status-value="uptime_seconds">{{ $deviceStatus['uptime_seconds'] === null ? 'Belum dilaporkan' : \Carbon\CarbonInterval::seconds($deviceStatus['uptime_seconds'])->cascade()->locale('id')->forHumans(['parts' => 2, 'options' => 0]) }}</dd></div>
                        <div><dt>Daya baterai</dt><dd data-status-value="battery_percent">{{ $deviceStatus['battery_percent'] === null ? 'Belum dilaporkan' : $deviceStatus['battery_percent'].'%' }}</dd></div>
                        <div><dt>{{ $device->sensor_profile === 'ds18b20' ? 'Fungsi perangkat' : 'Komisioning' }}</dt><dd>{{ $deviceStatus['commissioning'] }}</dd></div>
                    </dl>
                    @if ($active)
                        <details class="tech-more" @if ($wizardStep === 4) open @endif>
                            <summary>Uji koneksi</summary>
                            @if ($managed)
                                <ul class="device-evidence">
                                    <li><span>Koneksi perangkat</span><strong data-evidence="connection_verified">{{ $deviceStatus['connection_verified'] ? 'Terbukti lewat telemetri' : 'Belum terverifikasi' }}</strong></li>
                                    <li><span>Heartbeat terpisah</span><strong data-evidence="heartbeat_received">Belum tersedia pada integrasi ini</strong></li>
                                    <li><span>Telemetri</span><strong data-evidence="telemetry_received">{{ $deviceStatus['telemetry_received'] ? 'Diterima' : 'Belum diterima' }}</strong></li>
                                    <li><span>Data sensor terkini</span><strong data-evidence="data_valid">{{ $deviceStatus['data_valid'] ? 'Valid' : 'Belum terverifikasi' }}</strong></li>
                                </ul>
                                <p class="tech-hint" data-connection-success role="status" @if (! $deviceStatus['data_valid']) hidden @endif>Uji koneksi berhasil. Data sensor diterima.</p>
                                <p class="tech-caption">Jika data belum masuk, periksa daya, Wi-Fi, alamat broker, topik telemetri, sertifikat, dan izin ACL.</p>
                            @endif
                            <p class="tech-caption" role="status" data-status-message></p>
                            <button type="button" class="tech-button" data-retry-device-status hidden><i class="bi bi-arrow-clockwise"></i>Periksa ulang</button>
                        </details>
                        <div class="tech-actions">
                            <a class="tech-link" href="{{ route('diagnostik-kalibrasi', $deviceQuery) }}">Lihat diagnostik <i class="bi bi-arrow-right"></i></a>
                            <a class="tech-link" href="{{ route('dashboard', $deviceQuery) }}">Buka dashboard <i class="bi bi-arrow-right"></i></a>
                        </div>
                    @else
                        <p class="tech-hint">Penerimaan data dihentikan. Riwayat perangkat tetap tersimpan.</p>
                        <a class="tech-link" href="{{ route('riwayat-sensor', $deviceQuery) }}">Lihat Riwayat &amp; Laporan <i class="bi bi-arrow-right"></i></a>
                    @endif
                </section>
            </div>
        </section>

        @if ($managed && $active)
            <section class="tech-card" id="hubungkan" aria-labelledby="device-connection-title">
                <x-tech-heading icon="hdd-network" id="device-connection-title" title="Koneksi MQTT" />
                @if ($configuration['broker_host'] !== null)
                    <dl class="tech-facts tech-mqtt">
                        <div><dt>Alamat broker</dt><dd>{{ $configuration['broker_host'] }}:{{ $configuration['broker_port'] }}</dd></div>
                        <div><dt>Keamanan koneksi</dt><dd>TLS dengan sertifikat klien (mTLS)</dd></div>
                        <div><dt>Identitas MQTT / CN</dt><dd><code>{{ $configuration['identity'] }}</code></dd></div>
                        <div><dt>Interval pengukuran</dt><dd>{{ $configuration['acquisition_seconds'] }} detik</dd></div>
                        <div><dt>Topik telemetri</dt><dd><code>{{ $configuration['telemetry'] }}</code></dd></div>
                    </dl>
                    <div class="tech-actions">
                        @if ($configuration['firmware_project'])
                            <a class="tech-button primary" href="{{ route('perangkat.firmware', $device->kode_unit) }}"><i class="bi bi-download"></i>Unduh konfigurasi firmware</a>
                        @endif
                        <button type="button" class="tech-button" data-copy-configuration="#mqtt-device-configuration" hidden><i class="bi bi-copy"></i>Salin konfigurasi</button>
                        <span class="tech-caption" role="status" data-copy-message></span>
                    </div>
                    <details class="tech-more">
                        <summary>Konfigurasi untuk teknisi</summary>
                        <label class="device-field">
                            <span>Konfigurasi MQTT</span>
                            <textarea id="mqtt-device-configuration" rows="6" readonly>ID perangkat: {{ $configuration['device_id'] }}
Broker: {{ $configuration['broker_host'] }}:{{ $configuration['broker_port'] }}
Transport: mTLS
Identitas klien: {{ $configuration['identity'] }}
Topik telemetri: {{ $configuration['telemetry'] }}
Interval pengukuran: {{ $configuration['acquisition_seconds'] }} detik</textarea>
                        </label>
                    </details>
                    <details class="tech-more" @if ($wizardStep === 3) open @endif>
                        <summary>Panduan pemasangan untuk teknisi</summary>
                        <ol>
                            <li>Buat private key dan CSR unik pada komputer teknisi. Gunakan <code>{{ $configuration['identity'] }}</code> sebagai CN.</li>
                            <li>Minta operator broker menandatangani CSR dengan penggunaan <code>clientAuth</code>, mengaktifkan ACL khusus perangkat, dan memberikan sertifikat publik server CA yang sesuai.</li>
                            @if ($configuration['firmware_project'])
                                <li>Buka <code>firmware/{{ $configuration['firmware_project'] }}</code> di PlatformIO. Letakkan berkas unduhan di <code>include/aquacrab_local.h</code>. Masukkan nama dan kata sandi Wi-Fi di berkas lokal tersebut.</li>
                                <li>Salin contoh <code>aquacrab_tls_local.example.h</code> menjadi <code>include/aquacrab_tls_local.h</code>. Isi <code>BROKER_CA_PEM</code>, <code>DEVICE_CERT_PEM</code>, dan <code>DEVICE_KEY_PEM</code>. Simpan kedua berkas lokal di luar Git.</li>
                                <li>Unggah firmware dengan PlatformIO. Buka monitor serial 115200 untuk memeriksa Wi-Fi dan MQTT.</li>
                            @else
                                <li>Gunakan kontrak MQTT AquaCrab dari tim Elektro untuk menyiapkan firmware enam sensor. Profil ini baru menerima telemetri produksi setelah komisioning layanan dan perangkat.</li>
                            @endif
                            <li>Minta teknisi mencatat sertifikat publik pada AquaCrab, lalu buka bagian Uji koneksi. Gunakan monitor serial atau log broker bila data belum terlihat.</li>
                        </ol>
                    </details>
                @else
                    <p class="tech-hint"><i class="bi bi-info-circle"></i>Broker MQTT perangkat belum dikonfigurasi. Minta teknisi menyiapkan broker, sertifikat, dan layanan penerima telemetri.</p>
                @endif

                @if ($canProvision && $configuration['certificate_registration'])
                    <details class="tech-more" @if ($errors->hasAny(['certificate', 'acl_ready', 'old_certificate_revoked'])) open @endif>
                        <summary>{{ $device->device_certificate_fingerprint ? 'Rotasi sertifikat perangkat' : 'Catat sertifikat perangkat' }}</summary>
                        <form class="tech-form" action="{{ route('perangkat.provision', $device->kode_unit) }}" method="POST" enctype="multipart/form-data">
                            @csrf
                            <p class="device-muted">Pilih sertifikat publik yang telah ditandatangani operator broker. Simpan private key dan kata sandi Wi-Fi pada komputer teknisi.</p>
                            <label class="device-field">
                                <span>Berkas sertifikat publik PEM</span>
                                <input name="certificate" type="file" required accept=".pem,.crt,.cer">
                            </label>
                            <label class="device-check"><input name="acl_ready" type="checkbox" value="1" required> Operator broker sudah mengaktifkan ACL untuk perangkat ini.</label>
                            @if ($device->device_certificate_fingerprint)
                                <p class="device-muted">Buat key dan CSR baru dengan kode perangkat yang sama. Setelah sertifikat baru siap, operator broker perlu mencabut sertifikat lama dan mengakhiri sesi lama sebelum menguji ulang.</p>
                                <label class="device-check"><input name="old_certificate_revoked" type="checkbox" value="1" required> Operator sudah mencabut sertifikat lama dan memutus sesi perangkat di broker.</label>
                            @endif
                            <button class="tech-button primary" type="submit">{{ $device->device_certificate_fingerprint ? 'Catat sertifikat baru dan uji ulang' : 'Catat sertifikat dan uji koneksi' }}</button>
                        </form>
                    </details>
                @elseif ($configuration['broker_host'] !== null)
                    <p class="device-muted">{{ $canProvision ? 'Teknisi perlu memasang CA klien broker agar sertifikat dapat dicatat.' : 'Teknisi AquaCrab mencatat sertifikat dan menangani rotasi ketika sertifikat mendekati kedaluwarsa.' }}</p>
                @endif
            </section>
        @endif

        <details class="tech-card tech-more tech-activation">
            <summary><i class="bi bi-power"></i>{{ $active ? 'Nonaktifkan perangkat' : 'Aktifkan kembali perangkat' }}</summary>
            <form action="{{ route('perangkat.activation', $device->kode_unit) }}" method="POST">
                @csrf
                @method('PATCH')
                <input type="hidden" name="active" value="{{ $active ? 0 : 1 }}">
                <p class="tech-caption">{{ $active ? 'Penerimaan data akan dihentikan. Riwayat tetap tersimpan.' : 'AquaCrab akan kembali menerima data baru dari perangkat ini.' }}</p>
                <button type="submit" class="tech-button {{ $active ? 'danger' : 'primary' }}">{{ $active ? 'Nonaktifkan perangkat' : 'Aktifkan kembali' }}</button>
            </form>
        </details>
    </div>
@endsection

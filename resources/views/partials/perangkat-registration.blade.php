@php
    $code = $device->kode_unit;
    $issued = $device->configuration_issued_at !== null;
    $canUpload = ! $issued && $canProvision && $configuration['certificate_registration'];
@endphp
<div class="setup-flow" data-pending-device="{{ $code }}" data-resume-url="{{ route('perangkat.show', $code) }}"
    data-status-endpoint="{{ route('perangkat.status', $code) }}" data-start="{{ $issued ? 3 : 2 }}">
    <div class="setup-body">
        <div class="setup-identity">
            <strong>{{ $device->nama }}</strong>
            <span>{{ $code }}</span>
            <p>{{ collect($device->installed_sensors)->map(fn ($id) => $sensors[$id] ?? $id)->join(' · ') }}</p>
        </div>
        <section data-connection>
            <h3>Konfigurasi MQTT</h3>
            @if ($configuration['broker_host'])
                <dl class="device-data">
                    <div><dt>Broker MQTT · mTLS</dt><dd>{{ $configuration['broker_host'] }}:{{ $configuration['broker_port'] }}</dd></div>
                    <div><dt>Interval pengiriman</dt><dd>{{ $configuration['acquisition_seconds'] }} detik</dd></div>
                </dl>
                <div class="device-field">
                    <span>Topik telemetri</span>
                    <code class="setup-topic">{{ $configuration['telemetry'] }}</code>
                </div>
                <div class="device-actions">
                    @if ($configuration['firmware_project'])
                        <a class="device-button" href="{{ route('perangkat.firmware', $code) }}"><i class="bi bi-download"></i> Unduh konfigurasi firmware</a>
                    @endif
                    <button type="button" class="device-button" data-copy-configuration="#setup-config">Salin konfigurasi</button>
                </div>
                <p class="device-muted device-copy-message" role="status" data-copy-message></p>
                <details class="device-disclosure">
                    <summary>Panduan pemasangan untuk teknisi</summary>
                    @if ($configuration['firmware_project'])
                        <p>Di <code>firmware/{{ $configuration['firmware_project'] }}/include</code>, isi Wi-Fi di <code>aquacrab_local.h</code> dan sertifikat di <code>aquacrab_tls_local.h</code>. Unggah firmware ke ESP32.</p>
                    @endif
                    <p>Gunakan kode perangkat sebagai CN sertifikat klien. Izinkan pengiriman hanya ke topik perangkat ini. Simpan kunci privat di komputer teknisi.</p>
                    <textarea id="setup-config" readonly rows="5" aria-label="Konfigurasi MQTT">ID perangkat: {{ $code }}
Broker: {{ $configuration['broker_host'] }}:{{ $configuration['broker_port'] }}
Transport: mTLS
Topik telemetri: {{ $configuration['telemetry'] }}
Interval pengukuran: {{ $configuration['acquisition_seconds'] }} detik</textarea>
                </details>
            @else
                <p class="device-notice">Broker MQTT perangkat belum dikonfigurasi. Minta teknisi menyiapkan alamat broker, sertifikat dan layanan penerima. Buka kembali pendaftaran ini setelah server siap.</p>
            @endif
            @if ($canUpload)
                <form id="setup-cert" method="POST" action="{{ route('perangkat.provision', $code) }}" enctype="multipart/form-data">
                    @csrf
                    <label class="device-field">
                        <span>Sertifikat publik perangkat</span>
                        <input name="certificate" type="file" required accept=".pem,.crt,.cer">
                    </label>
                    <label class="device-check"><input type="checkbox" required name="acl_ready" value="1"> Izin akses topik (ACL) sudah aktif untuk perangkat ini.</label>
                </form>
            @elseif ($issued)
                <p class="device-notice">Sertifikat perangkat sudah tercatat.</p>
            @elseif ($configuration['broker_host'])
                <p class="device-muted">{{ $canProvision ? 'Pasang CA klien broker di server untuk mencatat sertifikat.' : 'Minta teknisi mencatat sertifikat publik untuk kode perangkat ini.' }}</p>
            @endif
            <details class="device-disclosure">
                <summary>Batalkan pendaftaran</summary>
                <form method="POST" action="{{ route('perangkat.cancel', $code) }}" data-cancel-registration>
                    @csrf
                    <p>Kode ini tidak dapat digunakan lagi setelah dibatalkan.</p>
                    <button type="submit" class="device-button device-button-danger">Ya, batalkan pendaftaran</button>
                </form>
            </details>
        </section>
        <section data-test hidden>
            <div class="device-card-header">
                <h3>Uji koneksi</h3>
                <span class="device-state" data-status-value="label" data-state="{{ $deviceStatus['state'] }}">{{ $deviceStatus['label'] }}</span>
            </div>
            <p class="device-muted">Nyalakan ESP32. AquaCrab memeriksa data dari server MQTT setiap 8 detik.</p>
            <ul class="device-evidence">
                <li><span>Telemetri MQTT</span><strong data-evidence="telemetry_received">Menunggu</strong></li>
                <li><span>Data sensor</span><strong data-evidence="data_valid">Menunggu</strong></li>
            </ul>
            <dl class="device-data">
                <div><dt>Sensor aktif</dt><dd><span data-status-value="active_sensors">{{ $deviceStatus['active_sensors'] }}</span> dari {{ count($device->installed_sensors ?? []) }}</dd></div>
                <div><dt>Sinyal Wi-Fi</dt><dd data-status-value="rssi">—</dd></div>
                <div><dt>Terakhir terlihat</dt><dd data-status-value="last_seen">{{ $deviceStatus['last_seen'] ?? 'Belum terhubung' }}</dd></div>
            </dl>
            <p role="status" class="device-muted" data-status-message></p>
            <p class="device-notice" data-connection-success hidden>Semua sensor yang dipilih sudah mengirim data valid.</p>
            <details class="device-disclosure">
                <summary>Bantuan jika data belum diterima</summary>
                <p>Periksa Wi-Fi, sertifikat, kode perangkat dan topik MQTT. Pastikan layanan penerima aktif. Untuk STM32, cek juga frame pH dan kekeruhan di monitor serial.</p>
            </details>
        </section>
    </div>
    <footer data-connect-actions>
        <button class="device-button" type="button" data-close-dialog>Lanjut nanti</button>
        @if ($canUpload)
            <button class="device-button device-button-primary" type="submit" form="setup-cert">Catat dan uji koneksi</button>
        @else
            <button class="device-button device-button-primary" type="button" data-go-test>Lanjut ke uji</button>
        @endif
    </footer>
    <footer data-test-actions hidden>
        <button class="device-button" type="button" data-go-connection>Kembali</button>
        <button class="device-button" type="button" data-retry-device-status>Uji ulang</button>
        <form method="POST" action="{{ route('perangkat.complete', $code) }}" data-finish-registration hidden>
            @csrf
            <button class="device-button device-button-primary" type="submit">Selesaikan Pendaftaran</button>
        </form>
    </footer>
</div>

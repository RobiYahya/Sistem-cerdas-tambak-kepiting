@extends('layouts.app')

@section('title', 'Diagnostik & Kalibrasi')
@include('partials.tech-styles')

@section('content')
@include('partials.wadah-page-header', [
    'pageTitle' => 'Diagnostik & Kalibrasi',
    'pageSubtitle' => 'Periksa koneksi dan bandingkan pembacaan sensor dengan alat acuan.',
])

@if (!$selectedDevice && !$legacy)
    @include('partials.module-empty', ['title' => 'Belum ada perangkat', 'description' => 'Tambahkan wadah di Perangkat Saya untuk memeriksa sensor.'])
@else
    @php
        $formatTime = fn ($date) => $date === null ? 'Belum tercatat' : $date->copy()->timezone('Asia/Jakarta')->format('d/m/Y H:i:s') . ' WIB';
        $visibleSensors = collect($parameters)->filter(fn ($param, $key) => ! $installed || in_array($key, $installed, true)
            || isset($inputs[$key]) || in_array($key, $faults, true) || isset($notes[$key]));
        $deviceQuery = $selectedDevice ? ['device' => $selectedDevice['id']] : ['legacy' => 1];
        $online = $status['label'] === 'Online';
    @endphp
    <div class="tech-page">
        <section class="tech-overview" aria-label="Ringkasan koneksi">
            <div>
                <span><i class="bi bi-broadcast"></i> Status perangkat</span>
                <strong><span class="tech-dot {{ $online ? 'on' : '' }}"></span>{{ $status['label'] }}</strong>
            </div>
            <div>
                <span><i class="bi bi-wifi"></i> Sinyal Wi-Fi</span>
                <strong>{{ $rssi === null ? 'Belum dilaporkan' : $rssi . ' dBm' }}</strong>
            </div>
            <div>
                <span><i class="bi bi-clock"></i> Pembacaan terakhir</span>
                <strong>{{ $formatTime($sampleAt) }}</strong>
            </div>
            <a class="tech-button" href="{{ route('diagnostik-kalibrasi', $deviceQuery) }}"><i class="bi bi-arrow-clockwise"></i> Periksa ulang</a>
        </section>

        <div class="tech-grid">
            <section class="tech-card" aria-labelledby="calibration-heading">
                <x-tech-heading icon="activity" id="calibration-heading" title="Pembacaan dan pemeriksaan sensor" />
                @if ($visibleSensors->count() > 1)
                    <p class="tech-intro">Pilih sensor untuk melihat panduan dan catatan pemeriksaan.</p>
                @endif
                <div class="tech-sensors">
                    @foreach ($visibleSensors as $key => $parameter)
                        @php
                            $hasSensor = in_array($key, $installed, true);
                            $value = $inputs[$key] ?? null;
                            $note = $notes[$key] ?? null;
                            $error = in_array($key, $faults, true);
                            $oldSensor = old('sensor') === $key;
                            $oldTwo = $oldSensor && old('raw_unit') !== null;
                            $canSave = $isTeknisi && $hasSensor && $selectedModel?->status_aktif && !$selectedModel->retired_at;
                            $sensorStatus = match (true) {
                                $error => 'Sensor melaporkan gangguan',
                                $value !== null => $online ? 'Pembacaan diterima' : 'Pembacaan terakhir',
                                $hasSensor => 'Menunggu pembacaan',
                                default => 'Pemasangan belum tercatat',
                            };
                        @endphp
                        <details class="tech-fold" @if ($oldSensor || ($visibleSensors->count() === 1 && ! old('sensor'))) open @endif>
                            <summary>
                                <x-sensor-icon :sensor="$key" />
                                <span class="tech-summary-title">{{ \App\Services\DeviceProvisioning::SENSORS[$key] ?? $parameter['short'] }}
                                    <small @class(['is-fault' => $error])>{{ $sensorStatus }}</small>
                                </span>
                                <strong class="tech-value">{{ $value === null ? '—' : number_format($value, 2, ',', '.') . ($key === 'ph' ? '' : ' ' . $parameter['unit']) }}</strong>
                            </summary>
                            <div class="tech-fold-body">
                                <p class="tech-hint"><i class="bi bi-info-circle"></i>{{ $guides[$key] }}</p>
                                @if ($note)
                                    <dl class="tech-facts">
                                        <div><dt>Pembacaan saat diperiksa</dt><dd>{{ $note['measured'] }} {{ $parameter['unit'] }}</dd></div>
                                        <div><dt>Nilai acuan</dt><dd>{{ $note['reference'] }} {{ $parameter['unit'] }}</dd></div>
                                        <div><dt>Alat acuan</dt><dd>{{ $note['instrument'] }}</dd></div>
                                        <div><dt>Terakhir diperiksa</dt><dd>{{ $formatTime(\Illuminate\Support\Carbon::parse($note['recorded_at'])) }}</dd></div>
                                    </dl>
                                @else
                                    <p class="tech-caption">Belum ada catatan pemeriksaan.</p>
                                @endif
                                @if ($canSave)
                                    <form method="POST" action="{{ route('diagnostik-kalibrasi.save') }}" class="tech-form">
                                        @csrf
                                        <input type="hidden" name="kode_unit" value="{{ $selectedDevice['id'] }}">
                                        <input type="hidden" name="sensor" value="{{ $key }}">
                                        <div class="tech-fields">
                                            <label>Pembacaan sensor ({{ $parameter['unit'] }})
                                                <input type="number" step="any" name="measured" value="{{ $oldSensor && ! $oldTwo ? old('measured') : '' }}" required>
                                            </label>
                                            <label>Nilai acuan ({{ $parameter['unit'] }})
                                                <input type="number" step="any" name="reference" value="{{ $oldSensor && ! $oldTwo ? old('reference') : '' }}" required>
                                            </label>
                                        </div>
                                        <label>Alat atau bahan acuan
                                            <input type="text" name="instrument" maxlength="140" value="{{ $oldSensor && ! $oldTwo ? old('instrument') : '' }}" required>
                                        </label>
                                        <button type="submit" class="tech-button primary"><i class="bi bi-check2"></i>Simpan catatan pemeriksaan</button>
                                    </form>
                                    @if (in_array($key, ['ph', 'salinitas'], true) && $selectedModel->sensor_profile === 'six_sensor')
                                        <details class="tech-more" @if ($oldTwo) open @endif>
                                            <summary>Kalibrasi dua titik</summary>
                                            @php
                                                $calibration = $selectedModel->kalibrasi_config['two_point'][$key === 'ph' ? 'ph' : 'ec'] ?? null;
                                                $referenceUnit = $key === 'ph' ? 'pH' : 'µS/cm';
                                            @endphp
                                            @if ($calibration)
                                                <p>Kalibrasi terakhir · kemiringan {{ $calibration['slope'] }} · offset {{ $calibration['offset'] }} {{ $referenceUnit }}</p>
                                            @endif
                                            <form method="POST" action="{{ route('diagnostik-kalibrasi.two-point') }}" class="tech-form">
                                                @csrf
                                                <input type="hidden" name="kode_unit" value="{{ $selectedDevice['id'] }}">
                                                <input type="hidden" name="sensor" value="{{ $key }}">
                                                <label>Satuan pembacaan mentah
                                                    <select name="raw_unit" required>
                                                        <option value="adc">Hitungan ADC</option>
                                                        <option value="mV" @selected($oldTwo && old('raw_unit') === 'mV')>mV</option>
                                                    </select>
                                                </label>
                                                @foreach ([1, 2] as $point)
                                                    <fieldset>
                                                        <legend>Titik {{ $point }}</legend>
                                                        <p>{{ $point === 1 ? 'Tempatkan probe pada standar pertama dan tunggu stabil.' : 'Bilas probe, lalu gunakan standar kedua dan tunggu stabil.' }}</p>
                                                        <div class="tech-fields">
                                                            <label>Pembacaan mentah <input name="raw_{{ $point }}" value="{{ $oldTwo ? old('raw_'.$point) : '' }}" type="number" step="any" required></label>
                                                            <label>Acuan ({{ $referenceUnit }}) <input name="reference_{{ $point }}" value="{{ $oldTwo ? old('reference_'.$point) : '' }}" type="number" step="any" required></label>
                                                        </div>
                                                    </fieldset>
                                                @endforeach
                                                <label>Alat atau larutan acuan <input name="instrument" value="{{ $oldTwo ? old('instrument') : '' }}" maxlength="140" required></label>
                                                <label class="tech-check"><input name="confirmed" type="checkbox" value="1" @checked($oldTwo && old('confirmed')) required> Kedua pembacaan sudah stabil dan diperiksa</label>
                                                <button type="submit" class="tech-button primary">Simpan kalibrasi dua titik</button>
                                            </form>
                                        </details>
                                    @endif
                                @endif
                            </div>
                        </details>
                    @endforeach
                </div>
            </section>

            <div class="tech-stack">
                <section class="tech-card" aria-labelledby="connection-heading">
                    <x-tech-heading icon="router" id="connection-heading" title="Koneksi perangkat" />
                    <dl class="tech-facts">
                        <div><dt>Kontak terakhir</dt><dd>{{ $formatTime($lastSeen) }}</dd></div>
                        <div><dt>Telemetri MQTT</dt><dd>{{ $formatTime($mqttAt) }}</dd></div>
                        <div><dt>Versi firmware</dt><dd>{{ $lastSeen && $selectedModel?->firmware_version && $selectedModel->firmware_version !== 'v2.4.1-esp32' ? $selectedModel->firmware_version : 'Belum dilaporkan' }}</dd></div>
                        <div><dt>Waktu menyala</dt><dd>{{ $lastSeen && $selectedModel?->uptime_detik > 0 && $selectedModel->uptime_detik !== 11580 ? $selectedModel->uptime_formatted : 'Belum dilaporkan' }}</dd></div>
                    </dl>
                    @if ($mqttAt === null)
                        <p class="tech-hint"><i class="bi bi-info-circle"></i>Server belum menerima data MQTT. Periksa daya, Wi-Fi, dan alamat broker.</p>
                    @endif
                    @if ($selectedDevice)
                        <a class="tech-link" href="{{ route('perangkat.show', $deviceQuery) }}">Informasi perangkat <i class="bi bi-arrow-right"></i></a>
                    @else
                        <p class="tech-caption">{{ $status['label'] === 'Arsip prototipe' ? 'Pembacaan historis DS18B20 test-01 berasal dari arsip prototipe.' : 'Perangkat DS18B20 test-01 memakai sambungan prototipe lokal.' }}</p>
                    @endif
                </section>

                <section class="tech-card" aria-labelledby="fault-history">
                    <x-tech-heading icon="clock-history" id="fault-history" title="Riwayat gangguan" />
                    <ul class="tech-log">
                        @forelse ($faultHistory as $fault)
                            <li><time datetime="{{ $fault['time']?->toIso8601String() }}">{{ $formatTime($fault['time']) }}</time>{{ $fault['message'] }}</li>
                        @empty
                            <li class="tech-empty"><i class="bi bi-check-circle"></i>Belum ada gangguan sensor tercatat.</li>
                        @endforelse
                    </ul>
                    <x-pager :rows="$faultHistory" label="Halaman gangguan sensor" />
                </section>
            </div>
        </div>
    </div>
@endif
@endsection

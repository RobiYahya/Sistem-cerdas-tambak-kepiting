<dialog id="add-device" class="device-dialog" aria-labelledby="add-device-title" closedby="any"
    @if (request()->routeIs('perangkat.create')) data-list-url="{{ route('perangkat.index') }}" @endif
    @if (old('_device_form') === 'create' && $errors->any()) data-invalid @endif>
    <header>
        <i class="bi bi-hdd-network device-dialog-icon" aria-hidden="true"></i>
        <div>
            <h2 id="add-device-title">Tambah Perangkat</h2>
            <p class="device-muted">ESP32 · Koneksi MQTT</p>
        </div>
        <button type="button" class="device-close" data-close-dialog aria-label="Tutup formulir">
            <i class="bi bi-x-lg" aria-hidden="true"></i>
        </button>
    </header>
    <ol class="setup-steps" aria-label="Tahap pendaftaran">
        @foreach (['Data', 'Koneksi', 'Uji', 'Selesai'] as $label)
            <li><span>{{ $loop->iteration }}</span> {{ $label }}</li>
        @endforeach
    </ol>
    <p class="setup-error" role="alert" hidden></p>
    <form data-create-device data-index="{{ route('perangkat.index') }}" action="{{ route('perangkat.store') }}" method="POST">
        @csrf
        <input type="hidden" name="_device_form" value="create">
        <div class="device-form" aria-label="Informasi perangkat" role="group">
            <label class="device-field">
                <span>Nama perangkat atau wadah</span>
                <input name="nama" autofocus value="{{ old('nama') }}" required maxlength="120" autocomplete="off" placeholder="Contoh: Wadah 01">
                @error('nama') <span class="device-field-error">{{ $message }}</span> @enderror
            </label>
            <label class="device-field">
                <span>Lokasi</span>
                <input name="lokasi" value="{{ old('lokasi') }}" required maxlength="150" placeholder="Contoh: Rak timur">
                @error('lokasi') <span class="device-field-error">{{ $message }}</span> @enderror
            </label>
            @if ($owners !== null)
                <div class="device-field owner-picker" data-owners-url="{{ route('perangkat.owners') }}">
                    <span id="owner-label">Pemilik perangkat</span>
                    <input type="hidden" name="owner_id" value="{{ $selectedOwner?->id }}">
                    <details>
                        <summary aria-labelledby="owner-label owner-value">
                            <span id="owner-value">{{ $selectedOwner?->nama ?? 'Dikelola teknisi' }}</span>
                            <i class="bi bi-chevron-down" aria-hidden="true"></i>
                        </summary>
                        <div class="owner-panel">
                            <input type="search" maxlength="120" autocomplete="off" aria-label="Cari pemilik perangkat" placeholder="Cari nama nelayan…">
                            <p class="device-muted" aria-live="polite" data-owner-status></p>
                            <div data-owner-results>
                                @foreach ($owners as $owner)
                                    <button type="button" data-owner-id="{{ $owner->id }}">{{ $owner->nama }}</button>
                                @endforeach
                            </div>
                            <div class="owner-controls">
                                <button type="button" data-owner-clear>Dikelola teknisi</button>
                                <div data-owner-pages @if (! $owners->hasPages()) hidden @endif>
                                    <button type="button" aria-label="Pemilik sebelumnya" data-owner-move="-1" disabled>‹</button>
                                    <span>{{ $owners->currentPage() }} / {{ $owners->lastPage() }}</span>
                                    <button type="button" aria-label="Pemilik berikutnya" data-owner-move="1">›</button>
                                </div>
                            </div>
                        </div>
                    </details>
                    @error('owner_id') <span class="device-field-error">{{ $message }}</span> @enderror
                </div>
            @endif
            <label class="device-field">
                <span>Deskripsi <small>(opsional)</small></span>
                <textarea name="description" rows="2" maxlength="1000">{{ old('description') }}</textarea>
                @error('description') <span class="device-field-error">{{ $message }}</span> @enderror
            </label>
            @include('partials.perangkat-sensors', [
                'installedSensors' => (array) old('installed_sensors', []),
                'addingDevice' => true,
            ])
        </div>
        <footer>
            <button class="device-button" type="button" data-close-dialog>Batal</button>
            <button class="device-button device-button-primary" type="submit">
                Lanjut ke koneksi <i class="bi bi-arrow-right" aria-hidden="true"></i>
            </button>
        </footer>
    </form>
    <div data-registration>
        @isset($registration)
            @include('partials.perangkat-registration', $registration)
        @elseif (session('registered_device'))
            <section class="setup-finished" data-complete>
                <i class="bi bi-check-circle-fill" aria-hidden="true"></i>
                <h3>Perangkat berhasil didaftarkan</h3>
                <p class="device-muted">{{ session('registered_device') }} sudah terhubung. Data sensor dapat dipantau di dashboard.</p>
                <div class="device-actions">
                    <button type="button" class="device-button" data-close-dialog>Lihat daftar</button>
                    <a class="device-button device-button-primary" href="{{ route('dashboard', ['device' => session('registered_device')]) }}">Buka dashboard</a>
                </div>
            </section>
        @endisset
    </div>
</dialog>

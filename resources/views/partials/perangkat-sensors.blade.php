<fieldset class="device-sensor-options">
    <legend>{{ ($addingDevice ?? false) ? 'Konfigurasi sensor' : 'Sensor yang terpasang' }}</legend>
    @if ($addingDevice ?? false)
        <p class="device-muted">Pilih sensor yang terpasang. Untuk STM32, pilih pH dan kekeruhan.</p>
    @elseif (! ($onlyTemperature ?? false))
        <p class="device-muted">Tandai sensor yang sudah terpasang. Analisis lengkap membutuhkan pembacaan valid dari keenam sensor.</p>
    @endif
    @foreach ($sensors as $key => $label)
        @if (($onlyTemperature ?? false) && $key !== 'suhu')
            @continue
        @endif
        <label class="device-check" data-sensor="{{ $key }}">
            <input type="checkbox" name="installed_sensors[]" value="{{ $key }}" @checked(in_array($key, $installedSensors ?? [], true))>
            {{ $label }}
        </label>
    @endforeach
    @error('installed_sensors') <span class="device-field-error">{{ $message }}</span> @enderror
    @error('installed_sensors.*') <span class="device-field-error">{{ $message }}</span> @enderror
</fieldset>

@props(['sensor'])
@php
    $icon = match ($sensor) {
        'suhu' => 'thermometer-half', 'do' => 'wind', 'salinitas' => 'water',
        'kekeruhan' => 'cloud-haze2', 'level_air' => 'rulers', default => 'droplet',
    };
@endphp
<span class="tech-icon" data-sensor-type="{{ $sensor }}"><i class="bi bi-{{ $icon }}" aria-hidden="true"></i></span>

@php
    $qualityClass = match ($quality) {
        'Sangat Baik' => 'status-pill-green',
        'Baik' => 'status-pill-cyan',
        'Kurang Baik' => 'status-pill-amber',
        'Buruk' => 'status-pill-red',
        default => '',
    };
@endphp

<a class="wadah-card" href="{{ $url }}" aria-labelledby="wadah-{{ $code }}-name">
    <div class="wadah-card-top">
        <span class="wadah-id-chip">{{ $code }}</span>
        <span class="wadah-status-pill {{ $state === 'online' ? 'online' : 'offline' }}" data-state="{{ $state }}">
            <i class="dot" aria-hidden="true"></i> {{ $stateLabel }}
        </span>
    </div>
    <h2 class="wadah-card-title" id="wadah-{{ $code }}-name">{{ $name }}</h2>
    <p class="wadah-card-loc"><img src="{{ asset('images/figma/list-location.svg') }}" alt="">{{ $location }}</p>
    <div class="wadah-quality-box">
        <span class="wq-label">{{ $readingLabel }}</span>
        <strong class="wq-score">{{ $reading }}</strong>
        @if ($quality)
            <span class="wq-status-badge {{ $qualityClass }}">{{ $quality }}</span>
        @endif
    </div>
    <div class="wit-row">
        <span class="wit-label">Pembaruan Terakhir</span>
        <span class="wit-mono">{{ $updated ?? 'Belum terhubung' }}</span>
    </div>
</a>

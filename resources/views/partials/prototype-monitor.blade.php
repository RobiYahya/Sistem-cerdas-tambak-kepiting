@if (($isTeknisi ?? false) && app(\App\Services\PrototypeTelemetry::class)->legacyVisible())
    @once
        @push('styles')
            <link rel="stylesheet" href="{{ asset('css/prototype-monitor.css') }}">
        @endpush
        @push('scripts')
            <script defer src="{{ asset('js/prototype-monitor.js') }}?v={{ filemtime(public_path('js/prototype-monitor.js')) }}"></script>
        @endpush
    @endonce
    <section id="monitor-prototipe" class="prototype-monitor" aria-labelledby="prototype-title" data-prototype-url="{{ route('prototype.telemetry', absolute: false) }}">
        <header class="prototype-heading">
            <div>
                <p class="prototype-source">Perangkat fisik · Test-01</p>
                <h2 id="prototype-title">{{ app()->isProduction() ? 'Arsip prototipe' : 'Pemantauan prototipe' }}</h2>
            </div>
            <p class="prototype-status" data-prototype-status role="status">Memuat telemetri</p>
        </header>
        <dl class="prototype-readings">
            <div class="prototype-primary">
                <dt>Suhu · DS18B20</dt>
                <dd data-prototype-temperature>—</dd>
                <dd class="prototype-meta" data-prototype-time>Menunggu pembacaan</dd>
            </div>
            @foreach (['pH', 'Salinitas', 'Oksigen terlarut', 'Kekeruhan', 'Level air'] as $sensor)
                <div>
                    <dt>{{ $sensor }}</dt>
                    <dd>Belum terpasang</dd>
                </div>
            @endforeach
        </dl>
        <figure class="prototype-trend">
            <figcaption data-prototype-trend-label>Tren suhu terbaru</figcaption>
            <div class="prototype-plot" data-prototype-plot hidden>
                <canvas data-prototype-trend role="img" aria-label="Tren suhu perangkat"></canvas>
            </div>
        </figure>
    </section>
@endif

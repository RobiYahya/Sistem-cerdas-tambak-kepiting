const prototypePanel = document.querySelector('[data-prototype-url]');

if (prototypePanel) {
    const status = prototypePanel.querySelector('[data-prototype-status]');
    const temperature = prototypePanel.querySelector('[data-prototype-temperature]');
    const time = prototypePanel.querySelector('[data-prototype-time]');
    const plot = prototypePanel.querySelector('[data-prototype-plot]');
    const trend = prototypePanel.querySelector('[data-prototype-trend]');
    const trendLabel = prototypePanel.querySelector('[data-prototype-trend-label]');
    const formatter = new Intl.NumberFormat('id-ID', { maximumFractionDigits: 2 });
    const scoreFormatter = new Intl.NumberFormat('id-ID', { minimumFractionDigits: 1, maximumFractionDigits: 1 });
    const dateFormatter = new Intl.DateTimeFormat('id-ID', { dateStyle: 'short', timeStyle: 'medium', timeZone: 'Asia/Jakarta' });
    const labels = {
        online: 'Online',
        waiting: 'Menunggu koneksi',
        unconfigured: 'Belum dikonfigurasi',
        disabled: 'Dinonaktifkan',
        retired: 'Diarsipkan',
        archive: 'Arsip pembacaan fisik',
        offline: 'Offline · menunggu pembacaan',
        sensor_fault: 'Gangguan sensor',
        stale: 'Offline · data terakhir',
    };
    const clock = new Intl.DateTimeFormat('id-ID', { timeStyle: 'medium', timeZone: 'Asia/Jakarta' });
    const isDashboard = prototypePanel.hasAttribute('data-dashboard-telemetry');
    const legend = prototypePanel.querySelector('[data-dashboard-chart-legend]');
    const series = [...prototypePanel.querySelectorAll('[data-trend-series]')].map(field => ({
        sensor: field.dataset.trendSeries,
        label: field.dataset.trendLabel.trim(),
        color: field.dataset.trendColor,
        legend: field,
    }));
    if (series.length === 0) {
        series.push({ sensor: 'suhu', label: 'Suhu °C', color: '#f97316' });
    }
    const chartFilters = [...prototypePanel.querySelectorAll('[data-chart-filter]')];
    let activeSeries = 'all';
    let recentHistory = [];
    let chart;

    function updateQuality(snapshot) {
        const score = prototypePanel.querySelector('[data-dashboard-score]');
        if (!score) return;

        const hasScore = typeof snapshot.score === 'number';
        const displayedScore = hasScore ? scoreFormatter.format(snapshot.score) : '—';
        score.textContent = displayedScore;
        prototypePanel.querySelector('[data-dashboard-gauge-value]').textContent = displayedScore;
        const gauge = prototypePanel.querySelector('[data-dashboard-gauge]');
        gauge.hidden = !hasScore;
        gauge.style.setProperty('--score', hasScore ? Math.max(0, Math.min(100, snapshot.score)) + '%' : '0%');

        const quality = hasScore ? snapshot.quality : null;
        const badge = prototypePanel.querySelector('[data-dashboard-quality]');
        badge.textContent = quality || 'Belum tersedia';
        badge.dataset.quality = quality || '';

        for (const field of prototypePanel.querySelectorAll('[data-dashboard-index]')) {
            const value = snapshot.indices?.[field.dataset.dashboardIndex];
            field.textContent = typeof value === 'number' ? formatter.format(value) + '%' : '—';
        }
    }

    function updateTrend(history) {
        recentHistory = history;
        const datasets = series.map(({sensor, label, color}) => ({
            data: history.map(reading => reading.readings?.[sensor] ?? reading[sensor] ?? null),
            label,
            borderColor: color,
            borderWidth: 2,
            pointRadius: 2,
            spanGaps: false,
            hidden: activeSeries !== 'all' && activeSeries !== sensor,
        }));
        plot.hidden = !window.Chart || !datasets.some(dataset => !dataset.hidden && dataset.data.some(value => value !== null));
        if (legend) legend.hidden = plot.hidden;
        series.forEach(({legend: field}, index) => {
            if (field) field.hidden = datasets[index].hidden || !datasets[index].data.some(value => value !== null);
        });
        if (plot.hidden) {
            trendLabel.textContent = 'Belum ada pembacaan untuk grafik ini';
            return;
        }

        trendLabel.textContent = series.length === 1 ? 'Tren suhu terbaru · °C' : 'Pembacaan terakhir perangkat';
        chart ??= new window.Chart(trend, {
            type: 'line',
            data: { labels: [], datasets: [] },
            options: {
                animation: false,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: { legend: { display: false } },
                scales: { x: { ticks: { maxTicksLimit: 4 } }, y: { ticks: { maxTicksLimit: 5 } } },
            },
        });
        chart.data.labels = history.map(reading => clock.format(new Date(reading.received_at)));
        chart.data.datasets = datasets;
        chart.update('none');
    }

    chartFilters.forEach(button => {
        button.addEventListener('click', () => {
            activeSeries = button.dataset.chartFilter;
            chartFilters.forEach(filter => {
                const active = filter === button;
                filter.classList.toggle('active', active);
                filter.setAttribute('aria-pressed', String(active));
            });
            updateTrend(recentHistory);
        });
    });

    function updateActuators(snapshot) {
        for (const badge of prototypePanel.querySelectorAll('[data-dashboard-relay]')) {
            const relay = snapshot.actuators?.[badge.dataset.dashboardRelay];
            badge.textContent = relay ? (relay.active ? 'ON' : 'OFF') : 'Belum dilaporkan';
            badge.classList.toggle('online', Boolean(relay?.active));
            badge.classList.toggle('offline', !relay?.active);
            badge.title = relay ? 'Dikonfirmasi ' + dateFormatter.format(new Date(relay.confirmed_at)) + ' WIB' : '';
        }
    }

    async function refreshPrototype() {
        try {
            const response = await fetch(prototypePanel.dataset.prototypeUrl, {
                cache: 'no-store',
                headers: { Accept: 'application/json' },
                signal: AbortSignal.timeout(5000),
            });
            if (!response.ok) throw new Error('Telemetry request failed');

            const snapshot = await response.json();
            prototypePanel.dataset.state = snapshot.status;
            const statusLabel = labels[snapshot.status] ?? 'Status belum tersedia';
            if (status.textContent !== statusLabel) status.textContent = statusLabel;
            if (isDashboard) {
                for (const field of prototypePanel.querySelectorAll('[data-sensor]')) {
                    const value = snapshot.readings?.[field.dataset.sensor];
                    const state = prototypePanel.querySelector(`[data-sensor-state="${field.dataset.sensor}"]`);
                    field.textContent = typeof value === 'number' ? formatter.format(value) : '—';
                    if (typeof value === 'number' && snapshot.status === 'online') {
                        const {optimalMin, optimalMax, optimalInclusive} = field.dataset;
                        const upperMatch = optimalInclusive === '1' ? value <= Number(optimalMax) : value < Number(optimalMax);
                        const optimal = value >= Number(optimalMin) && upperMatch;
                        field.dataset.optimal = String(optimal);
                        state.textContent = optimal ? 'Optimal' : 'Di luar rentang optimal';
                    } else {
                        delete field.dataset.optimal;
                        state.textContent = typeof value === 'number' ? 'Pembacaan terakhir' : 'Belum ada pembacaan';
                    }
                }

                for (const field of prototypePanel.querySelectorAll('[data-sensor-membership]')) {
                    const terms = snapshot.memberships?.[field.dataset.sensor];
                    const active = Object.entries(terms || {}).filter(([, degree]) => degree > 0);
                    field.hidden = !active.length;
                    field.textContent = active.length
                        ? active.map(([name, degree]) => name + ' ' + formatter.format(degree)).join(' · ')
                        : 'Derajat keanggotaan belum tersedia';
                }

                const metrics = prototypePanel.querySelector('[data-dashboard-connection]');
                if (metrics && snapshot.connection) {
                    const {rssi, uptime_seconds, battery_percent, firmware} = snapshot.connection;
                    metrics.textContent = [
                        rssi != null ? rssi + ' dBm' : null,
                        uptime_seconds ? 'Aktif ' + Math.floor(uptime_seconds / 3600) + ' j ' + Math.floor(uptime_seconds % 3600 / 60) + ' m' : null,
                        battery_percent != null ? 'Baterai ' + battery_percent + '%' : null,
                        firmware,
                    ].filter(Boolean).join(' · ') || 'Info koneksi belum tersedia';
                }
                updateQuality(snapshot);
                updateActuators(snapshot);
            } else {
                temperature.textContent = typeof snapshot.data?.suhu === 'number'
                    ? `${formatter.format(snapshot.data.suhu)} °C`
                    : '—';
            }
            const recordedAt = snapshot.recorded_at ?? snapshot.data?.received_at;
            time.textContent = recordedAt ? `${dateFormatter.format(new Date(recordedAt))} WIB` : 'Menunggu pembacaan';
            updateTrend(snapshot.history ?? []);
        } catch {
            prototypePanel.dataset.state = 'reconnecting';
            status.textContent = 'Koneksi terputus · mencoba kembali';
            if (isDashboard) updateQuality({});
        } finally {
            window.setTimeout(refreshPrototype, 3000);
        }
    }

    refreshPrototype();
}

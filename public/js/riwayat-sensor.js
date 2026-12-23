document.addEventListener('DOMContentLoaded', function () {
    'use strict';

    const canvas = document.getElementById('chartRiwayatDinamika');
    const data = window.aquacrabChartPayload || {};

    if (canvas && typeof Chart !== 'undefined') {
        const ctx = canvas.getContext('2d');
        const d = data;
        const time = new Intl.DateTimeFormat('id-ID', { timeZone: 'Asia/Jakarta', dateStyle: 'short', timeStyle: 'short' });
        const series = values => d.timestamps.map((x, index) => ({ x, y: values[index] }));
        const markers = {
            id: 'actuatorEvents',
            afterDatasetsDraw({ctx, chartArea, scales}) {
                ctx.save();
                ctx.strokeStyle = '#7e22ce';
                ctx.setLineDash([4, 3]);
                for (const event of d.events) {
                    const x = scales.x.getPixelForValue(event.at);
                    ctx.beginPath();
                    ctx.moveTo(x, chartArea.top);
                    ctx.lineTo(x, chartArea.bottom);
                    ctx.stroke();
                }
                ctx.restore();
            },
        };

        new Chart(ctx, {
            type: 'line',
            plugins: [markers],
            data: {
                datasets: [
                    { label: 'Level Air (%)',   data: series(d.level),     borderColor: '#06b6d4', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'Suhu (°C)',       data: series(d.suhu),      borderColor: '#ea580c', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'Salinitas (ppt)', data: series(d.salinitas), borderColor: '#8b5cf6', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'Kekeruhan (NTU)', data: series(d.kekeruhan), borderColor: '#eab308', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'pH',              data: series(d.ph),        borderColor: '#22c55e', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'DO (mg/L)',       data: series(d.do),        borderColor: '#0284c7', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                ].filter(dataset => dataset.data.some(point => point.y != null))
                    .map(dataset => dataset.data.filter(point => point.y != null).length === 1
                        ? { ...dataset, pointRadius: 4 }
                        : dataset),
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: 'rgba(15, 23, 42, 0.92)',
                        padding: 10,
                        cornerRadius: 10,
                        callbacks: { title: items => items.length ? time.format(items[0].parsed.x) : '', footer: items => data.sources?.[items[0]?.dataIndex] || '' },
                    }
                },
                scales: {
                    x: {
                        type: 'linear', min: d.start, max: d.end,
                        ticks: { maxTicksLimit: 5, callback: value => time.format(value) },
                    },
                    y: {
                        grid: { color: '#f1f5f9' },
                        ticks: { color: '#64748b', font: { size: 11 } },
                        border: { color: '#0f172a', width: 1.5 }
                    }
                }
            }
        });
    }
});

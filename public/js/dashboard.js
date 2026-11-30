(function () {
    'use strict';

    const canvas = document.getElementById('chartTrenTelemetri');
    if (!canvas || typeof Chart === 'undefined') return;

    const trendData = window.TELEMETRI_TREND || {
        labels: ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00', 'Sekarang'],
        datasets: [
            { id: 'ph', label: 'pH (7,85)', data: [7.7, 7.8, 7.9, 7.8, 7.9, 7.8, 7.85], borderColor: '#00b884' },
            { id: 'do', label: 'DO (6,10 mg/L)', data: [5.9, 6.0, 6.1, 6.2, 6.0, 6.1, 6.1], borderColor: '#007fbe' },
            { id: 'salinitas', label: 'Salinitas (26,5 ppt)', data: [26.0, 26.2, 26.4, 26.5, 26.3, 26.4, 26.5], borderColor: '#8b5cf6' },
            { id: 'suhu', label: 'Suhu (29,4 °C)', data: [28.8, 29.0, 29.2, 29.5, 29.4, 29.3, 29.4], borderColor: '#f97316' },
            { id: 'kekeruhan', label: 'Kekeruhan (18 NTU)', data: [16, 17, 18, 19, 18, 17, 18], borderColor: '#d49400' },
            { id: 'level', label: 'Level Air (82%)', data: [80, 81, 82, 82, 81, 82, 82], borderColor: '#00a7c5' },
        ]
    };

    const rightAxisIds = new Set(['salinitas', 'suhu', 'kekeruhan', 'level']);

    function buildDatasets(filter) {
        return trendData.datasets
            .filter(function (ds) { return filter === 'all' || ds.id === filter; })
            .map(function (ds) {
                const useRight = filter === 'all' && rightAxisIds.has(ds.id);
                return {
                    label: ds.label,
                    data: ds.data,
                    borderColor: ds.borderColor,
                    backgroundColor: 'transparent',
                    borderWidth: 2.6,
                    tension: 0.42,
                    pointRadius: filter === 'all' ? 0 : 3,
                    pointHoverRadius: 5,
                    pointHoverBackgroundColor: ds.borderColor,
                    pointHoverBorderColor: '#ffffff',
                    pointHoverBorderWidth: 2,
                    id: ds.id,
                    yAxisID: useRight ? 'yRight' : 'y',
                };
            });
    }

    const chart = new Chart(canvas, {
        type: 'line',
        data: {
            labels: trendData.labels,
            datasets: buildDatasets('all'),
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            interaction: { mode: 'index', intersect: false },
            plugins: {
                legend: { display: false },
                tooltip: {
                    backgroundColor: '#0f172a',
                    titleFont: { family: 'Poppins', size: 12, weight: '600' },
                    bodyFont: { family: 'Poppins', size: 12 },
                    padding: 10,
                    cornerRadius: 8,
                },
            },
            scales: {
                x: {
                    grid: { display: false },
                    border: { color: '#e2e8f0' },
                    ticks: {
                        color: '#64748b',
                        font: { family: 'Poppins', size: 11.5 },
                    },
                },
                y: {
                    position: 'left',
                    grid: { color: '#f1f5f9' },
                    border: { display: false },
                    ticks: {
                        color: '#64748b',
                        font: { family: 'Poppins', size: 11.5 },
                        padding: 8,
                    },
                },
                yRight: {
                    position: 'right',
                    display: true,
                    grid: { drawOnChartArea: false },
                    border: { display: false },
                    ticks: {
                        color: '#94a3b8',
                        font: { family: 'Poppins', size: 11 },
                        padding: 8,
                    },
                },
            },
        },
    });

    // Filter Buttons [Semua] [pH] [DO] [Salinitas] [Suhu] [Kekeruhan] [Level Air]
    const filterBtns = document.querySelectorAll('#chartFilterTabs .cct-filter-btn');
    filterBtns.forEach(function (btn) {
        btn.addEventListener('click', function () {
            filterBtns.forEach(function (b) { b.classList.remove('active'); });
            this.classList.add('active');

            const filter = this.getAttribute('data-filter') || 'all';
            chart.data.datasets = buildDatasets(filter);
            chart.options.scales.yRight.display = (filter === 'all');
            chart.update();
        });
    });
})();

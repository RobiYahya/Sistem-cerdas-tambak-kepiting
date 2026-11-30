(function () {
    'use strict';

    function getFilterParams() {
        const startInput = document.getElementById('filterStartDate');
        const endInput   = document.getElementById('filterEndDate');
        const start = startInput ? startInput.value : '';
        const end   = endInput   ? endInput.value   : start;

        const urlParams = new URLSearchParams(window.location.search);
        const device = urlParams.get('device') ||
                       document.getElementById('btnUnduhCsv')?.getAttribute('data-device') ||
                       'AQ-BOX-A1';

        return { start, end, device };
    }

    const canvas = document.getElementById('chartRiwayatDinamika');
    const rccTitle = document.getElementById('rccTitle');
    let chartInstance = null;

    const dbPayload = window.aquacrabChartPayload || {};
    const baseLabels = (dbPayload.labels && dbPayload.labels.length) ? dbPayload.labels : ['00:00', '04:00', '08:00', '12:00', '16:00', '20:00', 'Sekarang'];
    const basePh   = (dbPayload.ph && dbPayload.ph.length) ? dbPayload.ph : [7.8, 7.9, 8.0, 7.85, 7.95, 7.82, 7.80];
    const baseDo   = (dbPayload.do && dbPayload.do.length) ? dbPayload.do : [6.0, 6.1, 5.9, 6.2, 6.05, 6.15, 6.10];
    const baseSuhu = (dbPayload.suhu && dbPayload.suhu.length) ? dbPayload.suhu : [29.2, 29.8, 30.5, 31.4, 32.0, 32.2, 32.4];
    const baseSal  = (dbPayload.salinitas && dbPayload.salinitas.length) ? dbPayload.salinitas : [26.0, 26.2, 26.5, 26.3, 26.4, 26.5, 26.4];
    const baseNtu  = (dbPayload.kekeruhan && dbPayload.kekeruhan.length) ? dbPayload.kekeruhan : [16, 18, 20, 19, 17, 18, 18];
    const baseLvl  = (dbPayload.level && dbPayload.level.length) ? dbPayload.level : [82, 81, 82, 83, 82, 82, 82];

    function sliceSet(arr, count) {
        return arr.slice(-Math.min(arr.length, count));
    }

    const rangeDataSets = {
        '1h': {
            title: 'Dinamika Parameter Air (1 Jam Terakhir)',
            labels: sliceSet(baseLabels, 6),
            ph: sliceSet(basePh, 6),
            do: sliceSet(baseDo, 6),
            suhu: sliceSet(baseSuhu, 6),
            salinitas: sliceSet(baseSal, 6),
            kekeruhan: sliceSet(baseNtu, 6),
            level: sliceSet(baseLvl, 6),
        },
        '24h': {
            title: 'Dinamika Parameter Air (24 Jam Terakhir)',
            labels: baseLabels,
            ph: basePh,
            do: baseDo,
            suhu: baseSuhu,
            salinitas: baseSal,
            kekeruhan: baseNtu,
            level: baseLvl,
        },
        '7d': {
            title: 'Dinamika Parameter Air (7 Hari Terakhir)',
            labels: baseLabels,
            ph: basePh,
            do: baseDo,
            suhu: baseSuhu,
            salinitas: baseSal,
            kekeruhan: baseNtu,
            level: baseLvl,
        },
        '30d': {
            title: 'Dinamika Parameter Air (30 Hari Terakhir)',
            labels: baseLabels,
            ph: basePh,
            do: baseDo,
            suhu: baseSuhu,
            salinitas: baseSal,
            kekeruhan: baseNtu,
            level: baseLvl,
        }
    };

    if (canvas && typeof Chart !== 'undefined') {
        const ctx = canvas.getContext('2d');
        const d = rangeDataSets['24h'];

        chartInstance = new Chart(ctx, {
            type: 'line',
            data: {
                labels: d.labels,
                datasets: [
                    { label: 'Level Air (%)',   data: d.level,     borderColor: '#06b6d4', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'Suhu (°C)',       data: d.suhu,      borderColor: '#ea580c', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'Salinitas (ppt)', data: d.salinitas, borderColor: '#8b5cf6', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'Kekeruhan (NTU)', data: d.kekeruhan, borderColor: '#eab308', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'pH',              data: d.ph,        borderColor: '#22c55e', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                    { label: 'DO (mg/L)',       data: d.do,        borderColor: '#0284c7', backgroundColor: 'transparent', borderWidth: 2.2, tension: 0.4, pointRadius: 0 },
                ]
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
                    }
                },
                scales: {
                    x: { display: false },
                    y: {
                        grid: { color: '#f1f5f9' },
                        ticks: { color: '#64748b', font: { size: 11 } },
                        border: { color: '#0f172a', width: 1.5 }
                    }
                }
            }
        });
    }

    document.querySelectorAll('#timeRangeFilter .rsh-pill').forEach(function (btn) {
        btn.addEventListener('click', function () {
            document.querySelectorAll('#timeRangeFilter .rsh-pill').forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            const targetSet = rangeDataSets[this.getAttribute('data-range')];
            if (targetSet && chartInstance) {
                if (rccTitle) rccTitle.textContent = targetSet.title;
                chartInstance.data.labels = targetSet.labels;
                chartInstance.data.datasets[0].data = targetSet.level;
                chartInstance.data.datasets[1].data = targetSet.suhu;
                chartInstance.data.datasets[2].data = targetSet.salinitas;
                chartInstance.data.datasets[3].data = targetSet.kekeruhan;
                chartInstance.data.datasets[4].data = targetSet.ph;
                chartInstance.data.datasets[5].data = targetSet.do;
                chartInstance.update();
            }
        });
    });

    const btnUnduhPdf = document.getElementById('btnUnduhPdf');
    btnUnduhPdf?.addEventListener('click', function () {
        const { start, end, device } = getFilterParams();
        const baseUrl = btnUnduhPdf.getAttribute('data-url') || '/riwayat-sensor/export-pdf';
        window.open(`${baseUrl}?device=${encodeURIComponent(device)}&start_date=${encodeURIComponent(start)}&end_date=${encodeURIComponent(end)}`, '_blank');
    });

    const btnUnduhCsv = document.getElementById('btnUnduhCsv');
    btnUnduhCsv?.addEventListener('click', function () {
        const { start, end, device } = getFilterParams();
        const baseUrl = btnUnduhCsv.getAttribute('data-url') || '/riwayat-sensor/export-csv';
        window.location.href = `${baseUrl}?device=${encodeURIComponent(device)}&start_date=${encodeURIComponent(start)}&end_date=${encodeURIComponent(end)}`;
    });

    const rows = document.querySelectorAll('.sensor-row');
    const cards = document.querySelectorAll('.sensor-card-item');
    const pgButtons = document.querySelectorAll('.riwayat-pager .pg-btn[data-page]');
    const btnPrev = document.getElementById('pgPrev');
    const btnNext = document.getElementById('pgNext');
    const footInfo = document.getElementById('footInfo');

    const itemsPerPage = 8;
    const totalRows = rows.length;
    const totalPages = Math.ceil(totalRows / itemsPerPage) || 1;
    let currentPage = 0;

    function renderPage(page) {
        currentPage = Math.max(0, Math.min(totalPages - 1, page));
        rows.forEach(r => r.style.display = (parseInt(r.getAttribute('data-page'), 10) === currentPage) ? '' : 'none');
        cards.forEach(c => c.style.display = (parseInt(c.getAttribute('data-page'), 10) === currentPage) ? '' : 'none');
        pgButtons.forEach(b => b.classList.toggle('active', parseInt(b.getAttribute('data-page'), 10) === currentPage));
        if (btnPrev) btnPrev.disabled = (currentPage === 0);
        if (btnNext) btnNext.disabled = (currentPage === totalPages - 1);
        if (footInfo && totalRows > 0) {
            const start = (currentPage * itemsPerPage) + 1;
            const end = Math.min((currentPage + 1) * itemsPerPage, totalRows);
            footInfo.innerHTML = `Menampilkan ${start}&ndash;${end} dari ${totalRows} data &bull; Halaman ${currentPage + 1} dari ${totalPages}`;
        }
    }

    pgButtons.forEach(btn => btn.addEventListener('click', function () { renderPage(parseInt(this.getAttribute('data-page'), 10)); }));
    btnPrev?.addEventListener('click', () => renderPage(currentPage - 1));
    btnNext?.addEventListener('click', () => renderPage(currentPage + 1));
    renderPage(0);
})();

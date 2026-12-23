document.addEventListener('click', async event => {
    const button = event.target.closest('[data-copy-configuration]');
    if (!button) return;
    const configuration = document.querySelector(button.dataset.copyConfiguration);
    const message = document.querySelector('[data-copy-message]');
    try {
        await navigator.clipboard.writeText(configuration.value);
        message.textContent = 'Konfigurasi sudah disalin.';
    } catch {
        const details = configuration.closest('details');
        if (details) details.open = true;
        configuration.focus();
        configuration.select();
        message.textContent = 'Salin teks yang terpilih dengan menu perangkat Anda.';
    }
});
document.querySelectorAll('[data-copy-configuration]').forEach(button => { button.hidden = false; });

function deviceUptime(seconds) {
    if (seconds == null) return 'Belum dilaporkan';
    const units = [[604800, 'minggu'], [86400, 'hari'], [3600, 'jam'], [60, 'menit'], [1, 'detik']];
    const parts = [];
    for (const [size, label] of units) {
        const value = Math.floor(seconds / size);
        if (value) parts.push(value + ' ' + label);
        if (parts.length === 2) break;
        seconds %= size;
    }
    return parts.join(' ') || '0 detik';
}

function monitorDevice(deviceStatus, url) {
    const retry = deviceStatus.querySelector('[data-retry-device-status]');
    const message = deviceStatus.querySelector('[data-status-message]');
    const badge = deviceStatus.querySelector('[data-status-value="label"]');
    const finish = deviceStatus.querySelector('[data-finish-registration]');
    const connectionSuccess = deviceStatus.querySelectorAll('[data-connection-success]');
    const evidenceText = {
        connection_verified: ['Belum terverifikasi', 'Terbukti lewat telemetri'],
        telemetry_received: ['Belum diterima', 'Diterima'],
        data_valid: ['Belum terverifikasi', 'Valid'],
        heartbeat_received: ['Belum diterima', 'Diterima'],
    };
    const controller = new AbortController();
    const { signal } = controller;
    let pending = false;
    let signedOut = false;

    async function checkStatus(manual = false) {
        if (pending || signedOut || (!manual && document.hidden)) return;
        pending = true;
        retry.disabled = true;
        if (manual) message.textContent = 'Memeriksa koneksi perangkat…';

        try {
            const response = await fetch(url, { headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.any([signal, AbortSignal.timeout(6000)]) });
            if (response.status === 401) {
                if (finish) finish.hidden = true;
                signedOut = true;
                message.textContent = 'Sesi berakhir. Masuk kembali untuk memeriksa koneksi.';
                return;
            }
            if (!response.ok) throw new Error('Device status is unavailable.');

            const status = await response.json();
            if (signal.aborted) return;
            badge.dataset.state = status.state;
            badge.textContent = status.label;
            deviceStatus.querySelector('[data-status-value="last_seen"]').textContent = status.last_seen ?? 'Belum terhubung';
            deviceStatus.querySelector('[data-status-value="active_sensors"]').textContent = status.active_sensors;
            deviceStatus.querySelector('[data-status-value="rssi"]').textContent = status.rssi === null ? 'Belum tersedia' : status.rssi + ' dBm';
            const battery = deviceStatus.querySelector('[data-status-value="battery_percent"]');
            if (battery) battery.textContent = status.battery_percent == null ? 'Belum dilaporkan' : status.battery_percent + '%';
            const uptime = deviceStatus.querySelector('[data-status-value="uptime_seconds"]');
            if (uptime) uptime.textContent = deviceUptime(status.uptime_seconds);
            deviceStatus.querySelectorAll('[data-evidence]').forEach((item) => {
                const value = status[item.dataset.evidence];
                item.dataset.verified = String(value === true);
                item.textContent = value === null ? 'Belum tersedia pada integrasi ini' : evidenceText[item.dataset.evidence][Number(value)];
            });
            connectionSuccess.forEach((item) => { item.hidden = !status.data_valid; });
            if (finish) {
                finish.hidden = !status.registration_ready;
                retry.hidden = status.registration_ready;
            }
            message.textContent = manual ? 'Pemeriksaan selesai.' : '';
        } catch {
            if (signal.aborted) return;
            retry.hidden = false;
            if (finish) finish.hidden = true;
            message.textContent = 'Status belum dapat diperbarui. Periksa koneksi internet, lalu coba lagi.';
        } finally {
            pending = false;
            if (!signal.aborted) retry.disabled = signedOut;
        }
    }

    retry.hidden = false;
    retry.addEventListener('click', () => checkStatus(true), { signal });
    window.addEventListener('online', () => checkStatus(), { signal });
    const timer = window.setInterval(checkStatus, 8000);
    if (finish) checkStatus();
    return () => {
        controller.abort();
        window.clearInterval(timer);
    };
}

const deviceStatus = document.querySelector('[data-device-status-url]');
if (deviceStatus) monitorDevice(deviceStatus, deviceStatus.dataset.deviceStatusUrl);

const dialog = document.getElementById('add-device');
if (dialog) {
    const trigger = document.querySelector('[aria-controls="add-device"]');
    const createForm = dialog.querySelector('[data-create-device]');
    const stage = dialog.querySelector('[data-registration]');
    const error = dialog.querySelector('.setup-error');
    const pendingLinks = document.querySelector('[data-pending-links]');
    const sensors = [...createForm.querySelectorAll('[name="installed_sensors[]"]')];
    const validateSensors = () => {
        sensors[0].setCustomValidity(sensors.some(input => input.checked) ? '' : 'Pilih minimal satu sensor.');
    };
    sensors.forEach(input => input.addEventListener('change', validateSensors));
    validateSensors();

    let stopMonitor;
    let busy = false;
    let opener = trigger;
    function step(number) {
        stopMonitor?.();
        stopMonitor = null;
        error.hidden = true;
        createForm.hidden = number !== 1;
        stage.hidden = number === 1;
        dialog.querySelectorAll('.setup-steps li').forEach((item, index) => {
            item.classList.toggle('done', index + 1 < number);
            if (index + 1 === number) item.setAttribute('aria-current', 'step');
            else item.removeAttribute('aria-current');
        });
        const flow = stage.querySelector('.setup-flow');
        if (flow && number > 1) {
            flow.querySelector('[data-connection]').hidden = flow.querySelector('[data-connect-actions]').hidden = number !== 2;
            flow.querySelector('[data-test]').hidden = flow.querySelector('[data-test-actions]').hidden = number !== 3;
            flow.querySelector('.setup-body').scrollTop = 0;
            if (number === 3) stopMonitor = monitorDevice(flow, flow.dataset.statusEndpoint);
        }
        if (!dialog.open) dialog.showModal();
        if (number === 1) createForm.elements.nama.focus();
        else {
            const heading = stage.querySelector('section:not([hidden]) h3');
            heading.tabIndex = -1;
            heading.focus({ preventScroll: true });
        }
    }

    function showRegistration() {
        const flow = stage.querySelector('.setup-flow');
        if (flow) {
            step(Number(flow.dataset.start));
        } else if (stage.querySelector('[data-complete]')) {
            step(4);
        }
    }

    async function loadStage(url, form) {
        if (busy) return;
        busy = true;
        error.hidden = true;
        dialog.setAttribute('aria-busy', 'true');
        const submit = form && Array.from(form.elements).find(control => control.type === 'submit');
        if (submit) submit.disabled = true;
        try {
            const response = await fetch(url, {
                method: form ? 'POST' : 'GET', body: form ? new FormData(form) : null,
                headers: { Accept: 'application/json' }, cache: 'no-store', signal: AbortSignal.timeout(20000),
            });
            if (response.status === 422) {
                const result = await response.json();
                const key = Object.keys(result.errors)[0];
                form?.elements.namedItem(key)?.focus?.();
                error.textContent = result.errors[key][0];
                error.hidden = false;
                return;
            }
            if (!response.ok) throw new Error();
            const doc = new DOMParser().parseFromString(await response.text(), 'text/html');
            const next = doc.querySelector('[data-registration]');
            if (!next?.firstElementChild) throw new Error();
            stage.replaceChildren(...next.children);
            if (form) {
                const container = pendingLinks.closest('details');
                const updated = doc.querySelector('.device-pending');
                pendingLinks.replaceChildren(...updated.querySelector('[data-pending-links]').children);
                container.querySelector('[data-pending-count]').textContent = updated.querySelector('[data-pending-count]').textContent;
                container.querySelector('.aq-pager')?.remove();
                const pager = updated.querySelector('.aq-pager');
                if (pager) container.append(pager);
                container.hidden = updated.hidden;
            }
            if (form === createForm) {
                createForm.reset();
                validateSensors();
            }
            showRegistration();
        } catch {
            if (!dialog.open) window.location.assign(url);
            else {
                error.textContent = 'Tahap belum dapat dimuat. Periksa koneksi dan daftar pendaftaran sebelum mencoba kembali.';
                error.hidden = false;
            }
        } finally {
            busy = false;
            dialog.removeAttribute('aria-busy');
            if (submit) submit.disabled = false;
        }
    }

    trigger.addEventListener('click', () => {
        if (busy) return;
        opener = trigger;
        step(1);
    });
    pendingLinks.addEventListener('click', event => {
        const link = event.target.closest('a');
        if (!link || event.ctrlKey || event.metaKey) return;
        event.preventDefault();
        opener = link;
        loadStage(link.href);
    });
    dialog.addEventListener('submit', event => {
        if (event.target.hasAttribute('data-cancel-registration')) return;
        event.preventDefault();
        loadStage(event.target.action, event.target);
    });
    dialog.addEventListener('click', event => {
        if (busy) return;
        if (event.target.closest('[data-close-dialog]')) dialog.close();
        if (event.target.closest('[data-go-test]')) step(3);
        if (event.target.closest('[data-go-connection]')) step(2);
    });
    dialog.addEventListener('cancel', event => { if (busy) event.preventDefault(); });
    dialog.addEventListener('close', () => {
        stopMonitor?.();
        if (stage.querySelector('[data-complete]')) {
            window.location.replace(createForm.dataset.index);
            return;
        }
        if (stage.querySelector('.setup-flow') && !stage.hidden) pendingLinks.closest('details').open = true;
        (opener.isConnected ? opener : trigger).focus({ preventScroll: true });
    });

    if (stage.firstElementChild) {
        history.replaceState(history.state, '', createForm.dataset.index);
        showRegistration();
    } else if (dialog.dataset.listUrl || dialog.hasAttribute('data-invalid')) {
        if (dialog.dataset.listUrl) history.replaceState(history.state, '', dialog.dataset.listUrl);
        step(1);
        dialog.querySelector('.device-field-error')?.closest('label, fieldset')?.querySelector('input, select, textarea')?.focus();
    }
}

const picker = document.querySelector('[data-owners-url]');
if (picker) {
    const details = picker.querySelector('details');
    const input = picker.querySelector('input[type=search]');
    const value = picker.querySelector('[name=owner_id]');
    const label = picker.querySelector('#owner-value');
    const status = picker.querySelector('[data-owner-status]');
    const results = picker.querySelector('[data-owner-results]');
    const pages = picker.querySelector('[data-owner-pages]');
    let page = 1;
    let timer;
    let request;

    function search(number, delay = 0) {
        clearTimeout(timer);
        request?.abort();
        const controller = new AbortController();
        request = controller;
        pages.hidden = true;
        results.replaceChildren();
        status.textContent = 'Mencari pemilik…';
        timer = setTimeout(async () => {
            try {
                const url = new URL(picker.dataset.ownersUrl, location.href);
                url.searchParams.set('q', input.value.trim());
                url.searchParams.set('owner_page', number);
                const response = await fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal });
                if (!response.ok) throw new Error();
                const data = await response.json();
                if (controller.signal.aborted) return;
                page = data.page;
                status.textContent = data.items.length ? '' : 'Tidak ada pemilik yang cocok.';
                for (const item of data.items) {
                    const button = document.createElement('button');
                    button.type = 'button';
                    button.dataset.ownerId = item.id;
                    button.textContent = item.nama;
                    button.setAttribute('aria-pressed', String(String(item.id) === value.value));
                    results.append(button);
                }
                pages.hidden = data.last <= 1;
                pages.querySelector('span').textContent = page + ' / ' + data.last;
                pages.firstElementChild.disabled = page === 1;
                pages.lastElementChild.disabled = page === data.last;
            } catch {
                if (!controller.signal.aborted) status.textContent = 'Gagal mengambil daftar. Ketik ulang untuk mencoba lagi.';
            }
        }, delay);
    }

    function closePicker() {
        details.open = false;
        details.querySelector('summary').focus();
    }

    details.addEventListener('toggle', () => {
        if (!details.open) return;
        input.value = '';
        input.focus();
        search(1);
    });
    input.addEventListener('input', () => search(1, 220));
    picker.addEventListener('keydown', event => {
        if (event.key === 'Escape' && details.open) {
            event.preventDefault();
            closePicker();
        } else if (event.key === 'Enter' && event.target === input) {
            event.preventDefault();
            results.firstElementChild?.click();
        }
    });
    picker.addEventListener('click', event => {
        const button = event.target.closest('button');
        if (!button) return;
        if (button.dataset.ownerMove) return search(page + Number(button.dataset.ownerMove));
        value.value = button.dataset.ownerId || '';
        label.textContent = button.textContent.trim();
        closePicker();
    });
    picker.closest('form').addEventListener('reset', () => {
        value.value = '';
        label.textContent = 'Dikelola teknisi';
        details.open = false;
    });
    dialog.addEventListener('click', event => {
        if (!picker.contains(event.target)) details.open = false;
    });
}

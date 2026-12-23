const panel = document.querySelector('[data-web-push]');

if (panel) {
    const enable = panel.querySelector('[data-action="subscribe"]');
    const disable = panel.querySelector('[data-action="unsubscribe"]');
    const status = panel.querySelector('[data-push-status]');
    const supported = window.isSecureContext && 'serviceWorker' in navigator && 'PushManager' in window;

    const request = async (method, payload) => {
        const response = await fetch(panel.dataset.url, {
            method, credentials: 'same-origin',
            headers: {
                Accept: 'application/json', 'Content-Type': 'application/json',
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]').content,
            },
            body: JSON.stringify(payload),
        });
        if (!response.ok) throw new Error('Permintaan Web Push gagal');
    };

    if (!supported) {
        status.textContent = 'Web Push memerlukan browser yang mendukung notifikasi melalui HTTPS.';
    } else {
        enable.hidden = false;
        navigator.serviceWorker.getRegistration().then(async worker => {
            disable.hidden = !(await worker?.pushManager.getSubscription());
        }).catch(() => {});
        enable.addEventListener('click', async () => {
            enable.disabled = true;
            try {
                const registration = await navigator.serviceWorker.getRegistration();
                if (!registration?.active) throw new Error('Service worker belum aktif');
                const existing = await registration.pushManager.getSubscription();
                const subscription = existing ?? await registration.pushManager.subscribe({
                    userVisibleOnly: true, applicationServerKey: panel.dataset.key,
                });
                await request('POST', subscription.toJSON());
                status.textContent = 'Web Push aktif pada browser ini.';
                disable.hidden = false;
            } catch {
                status.textContent = 'Web Push belum aktif. Periksa izin notifikasi dan konfigurasi browser.';
            } finally {
                enable.disabled = false;
            }
        });
        disable.addEventListener('click', async () => {
            disable.disabled = true;
            try {
                const worker = await navigator.serviceWorker.getRegistration();
                const subscription = await worker?.pushManager.getSubscription();
                if (subscription) {
                    await request('DELETE', {endpoint: subscription.endpoint});
                    await subscription.unsubscribe();
                }
                status.textContent = 'Web Push dinonaktifkan pada browser ini.';
                disable.hidden = true;
            } catch {
                status.textContent = 'Web Push belum berhasil dinonaktifkan.';
            } finally {
                disable.disabled = false;
            }
        });
    }
}

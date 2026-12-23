if (window.isSecureContext && 'serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js', { updateViaCache: 'none' }).catch(() => {
        const status = document.querySelector('[data-pwa-status]');
        if (status) {
            status.textContent = 'Mode offline belum tersedia. Coba muat ulang halaman.';
            status.hidden = false;
        }
    });
}

// A browser or installed PWA may restore a page without contacting Laravel.
const sessionStatus = document.querySelector('meta[name="session-status"]');
if (sessionStatus) {
    const token = document.querySelector('meta[name="csrf-token"]').content;
    let checking = false;
    let lastCheck = Date.now();

    async function resumeSession() {
        if (checking || document.hidden || !navigator.onLine) return;
        checking = true;
        try {
            const response = await fetch(sessionStatus.content, {
                cache: 'no-store',
                headers: { Accept: 'application/json', 'X-CSRF-TOKEN': token },
                signal: AbortSignal.timeout(10000),
            });
            if (response.status === 401 || response.status === 409) {
                window.location.reload();
            } else if (response.ok) {
                lastCheck = Date.now();
            }
        } catch {
            // Retry on reconnection without discarding an open form.
        } finally {
            checking = false;
        }
    }

    document.addEventListener('visibilitychange', resumeSession);
    window.addEventListener('pageshow', event => { if (event.persisted) resumeSession(); });
    window.addEventListener('online', resumeSession);
    const activity = () => {
        if (Date.now() - lastCheck >= 30 * 60 * 1000) resumeSession();
    };
    for (const event of ['pointerdown', 'keydown', 'scroll']) {
        document.addEventListener(event, activity, { passive: true });
    }
}

const installPage = document.getElementById('pwa-install');

if (installPage) {
    const android = /Android/i.test(navigator.userAgent);
    const ios = /iPad|iPhone|iPod/i.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
    const platform = android ? 'android' : ios ? 'ios' : 'desktop';
    const standalone = window.matchMedia('(display-mode: standalone)');
    const status = installPage.querySelector('[data-pwa-status]');
    const installButton = installPage.querySelector('[data-pwa-install]');
    let installPrompt;
    let installed = standalone.matches || navigator.standalone === true;

    function updateControls() {
        installPage.querySelectorAll('[data-pwa-platform]').forEach(section => {
            section.hidden = installed || section.dataset.pwaPlatform !== platform;
        });
        installButton.hidden = installed || !installPrompt;
        if (installed) {
            status.textContent = 'AquaCrab sudah terpasang. Pilih Buka aplikasi untuk melihat perangkat.';
            status.hidden = false;
        } else if (!window.isSecureContext) {
            status.textContent = 'Gunakan alamat HTTPS untuk memasang AquaCrab.';
            status.hidden = false;
        }
    }

    window.addEventListener('beforeinstallprompt', event => {
        event.preventDefault();
        installPrompt = event;
        updateControls();
    });
    installButton.addEventListener('click', async () => {
        const prompt = installPrompt;
        installPrompt = null;
        updateControls();
        try {
            await prompt.prompt();
        } catch {
            status.textContent = 'Ikuti langkah pemasangan dari menu browser di bawah.';
            status.hidden = false;
        }
    });
    window.addEventListener('appinstalled', () => {
        installed = true;
        updateControls();
    });
    standalone.addEventListener('change', () => {
        installed = standalone.matches || navigator.standalone === true;
        updateControls();
    });
    updateControls();
}

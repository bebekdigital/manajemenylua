import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

const SW_SCRIPT_URL = '/sw.js?v=201';

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const rawData = window.atob(base64);
    const outputArray = new Uint8Array(rawData.length);
    for (let i = 0; i < rawData.length; ++i) {
        outputArray[i] = rawData.charCodeAt(i);
    }
    return outputArray;
}

function getJsonHeaders() {
    const headers = {
        Accept: 'application/json',
        'Content-Type': 'application/json',
        'X-Requested-With': 'XMLHttpRequest',
    };
    const match = document.cookie.match(/(?:^|;\s*)XSRF-TOKEN=([^;]+)/);
    if (match?.[1]) {
        headers['X-XSRF-TOKEN'] = decodeURIComponent(match[1]);
    }
    return headers;
}

function withTimeout(promise, ms, timeoutMessage) {
    let timer = null;
    const timeoutPromise = new Promise((_, reject) => {
        timer = setTimeout(() => reject(new Error(timeoutMessage)), ms);
    });
    return Promise.race([promise, timeoutPromise]).finally(() => {
        if (timer) clearTimeout(timer);
    });
}

async function ensureActiveServiceWorker() {
    const reg = await navigator.serviceWorker.register(SW_SCRIPT_URL, {
        scope: '/',
        updateViaCache: 'none',
    });

    await reg.update().catch(() => {});

    if (reg.waiting) {
        reg.waiting.postMessage({ type: 'SKIP_WAITING' });
    }

    const activeMatchesVersion = reg.active && String(reg.active.scriptURL || '').includes('v=201');
    if (activeMatchesVersion && !reg.installing && !reg.waiting) {
        return reg;
    }

    const worker = reg.installing || reg.waiting;
    if (worker) {
        await withTimeout(
            new Promise((resolve, reject) => {
                const check = () => {
                    const currentActive = reg.active && String(reg.active.scriptURL || '').includes('v=201');
                    if (worker.state === 'activated' || currentActive) {
                        worker.removeEventListener('statechange', check);
                        resolve(reg);
                    } else if (worker.state === 'redundant') {
                        worker.removeEventListener('statechange', check);
                        reject(new Error('Service Worker gagal diaktifkan. Silakan refresh halaman lalu coba lagi.'));
                    }
                };
                worker.addEventListener('statechange', check);
                check();
            }),
            10000,
            'Waktu tunggu aktivasi Service Worker habis. Silakan refresh halaman lalu klik Aktifkan Notif lagi.'
        );
        return reg;
    }

    if (reg.active) {
        return reg;
    }

    return withTimeout(
        navigator.serviceWorker.ready,
        10000,
        'Service Worker belum siap. Silakan refresh halaman lalu coba lagi.'
    );
}

export function useWebPush() {
    const page = usePage();
    const isSupported = ref(false);
    const isSubscribed = ref(false);
    const isBusy = ref(false);
    const isTesting = ref(false);
    const permission = ref('default');
    const statusMessage = ref('');
    const statusType = ref(''); // 'success' | 'error'

    const vapidPublicKey = computed(() => String(page.props?.webPush?.vapidPublicKey || ''));
    const serverEnabled = computed(() => Boolean(page.props?.webPush?.enabled && vapidPublicKey.value));

    async function refreshStatus() {
        if (typeof window === 'undefined') return;
        const supported =
            'serviceWorker' in navigator &&
            'PushManager' in window &&
            'Notification' in window;
        isSupported.value = supported;
        if (!supported) return;

        permission.value = Notification.permission;
        try {
            const reg = await navigator.serviceWorker.getRegistration('/');
            if (!reg || !reg.pushManager) {
                isSubscribed.value = false;
                return;
            }
            const sub = await reg.pushManager.getSubscription();
            isSubscribed.value = Boolean(sub);
        } catch {
            isSubscribed.value = false;
        }
    }

    async function enablePush() {
        statusMessage.value = '';
        statusType.value = '';

        if (!isSupported.value || !serverEnabled.value) {
            statusType.value = 'error';
            statusMessage.value = 'Push notification belum tersedia di browser ini atau VAPID belum aktif.';
            return false;
        }

        if (Notification.permission === 'denied') {
            permission.value = 'denied';
            statusType.value = 'error';
            statusMessage.value = 'Izin notifikasi diblokir di browser. Klik ikon pengaturan di sebelah kiri alamat URL lalu ubah Notifications menjadi Allow/Izinkan.';
            return false;
        }

        isBusy.value = true;
        try {
            let perm = Notification.permission;
            if (perm !== 'granted') {
                perm = await withTimeout(
                    Notification.requestPermission(),
                    20000,
                    'Menunggu persetujuan izin notifikasi di pojok kiri atas address bar browser (klik Allow / Izinkan).'
                );
            }
            permission.value = perm;
            if (perm !== 'granted') {
                statusType.value = 'error';
                statusMessage.value = 'Izin notifikasi belum disetujui di browser. Klik ikon lonceng/kunci di address bar untuk mengizinkan.';
                return false;
            }

            const registration = await ensureActiveServiceWorker();
            let subscription = await registration.pushManager.getSubscription();
            if (!subscription) {
                subscription = await withTimeout(
                    registration.pushManager.subscribe({
                        userVisibleOnly: true,
                        applicationServerKey: urlBase64ToUint8Array(vapidPublicKey.value),
                    }),
                    15000,
                    'Gagal mendaftarkan Push Service browser (pastikan tidak memakai mode Incognito atau matikan pemblokir Google Push Service jika memakai Brave).'
                );
            }

            const subJson = subscription.toJSON();
            const res = await fetch('/push-subscriptions', {
                method: 'POST',
                credentials: 'same-origin',
                headers: getJsonHeaders(),
                body: JSON.stringify({
                    endpoint: subJson.endpoint,
                    keys: subJson.keys,
                    notify_agenda: true,
                }),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                statusType.value = 'error';
                statusMessage.value = data?.message || 'Gagal menyimpan langganan notifikasi ke server.';
                return false;
            }

            isSubscribed.value = true;
            statusType.value = 'success';
            statusMessage.value = data?.message || 'Notifikasi Agenda aktif! Anda akan diingatkan 30 menit sebelum mulai.';
            return true;
        } catch (err) {
            statusType.value = 'error';
            statusMessage.value = err?.message || 'Gagal mengaktifkan push notification di browser ini.';
            return false;
        } finally {
            isBusy.value = false;
        }
    }

    async function disablePush() {
        if (!isSupported.value) return;
        statusMessage.value = '';
        statusType.value = '';
        isBusy.value = true;

        try {
            const registration = await navigator.serviceWorker.getRegistration('/');
            const subscription = registration ? await registration.pushManager.getSubscription() : null;
            if (subscription) {
                const endpoint = subscription.endpoint;
                await subscription.unsubscribe();
                await fetch('/push-subscriptions', {
                    method: 'DELETE',
                    credentials: 'same-origin',
                    headers: getJsonHeaders(),
                    body: JSON.stringify({ endpoint }),
                });
            }
            isSubscribed.value = false;
            statusType.value = 'success';
            statusMessage.value = 'Notifikasi Agenda dinonaktifkan untuk perangkat ini.';
        } catch {
            statusType.value = 'error';
            statusMessage.value = 'Gagal menonaktifkan notifikasi.';
        } finally {
            isBusy.value = false;
        }
    }

    async function sendTestNotification() {
        statusMessage.value = '';
        statusType.value = '';
        isTesting.value = true;
        try {
            const registration = await ensureActiveServiceWorker();
            let subscription = await registration.pushManager.getSubscription();
            if (!subscription && serverEnabled.value) {
                subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidPublicKey.value),
                });
            }
            if (subscription) {
                const subJson = subscription.toJSON();
                await fetch('/push-subscriptions', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: getJsonHeaders(),
                    body: JSON.stringify({
                        endpoint: subJson.endpoint,
                        keys: subJson.keys,
                        notify_agenda: true,
                    }),
                });
            }

            const res = await fetch('/push-subscriptions/test', {
                method: 'POST',
                credentials: 'same-origin',
                headers: getJsonHeaders(),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                statusType.value = 'error';
                statusMessage.value = data?.message || 'Gagal mengirim notifikasi uji.';
                return false;
            }
            statusType.value = 'success';
            statusMessage.value = `${data?.message || 'Notifikasi uji terkirim!'} (Jika popup belum muncul di HP, pastikan Notifikasi browser aktif di Setelan Android & mode Jangan Ganggu mati).`;
            return true;
        } catch (err) {
            statusType.value = 'error';
            statusMessage.value = err?.message || 'Koneksi terputus saat mengirim notifikasi uji.';
            return false;
        } finally {
            isTesting.value = false;
        }
    }

    onMounted(() => {
        refreshStatus();
    });

    return {
        isSupported,
        serverEnabled,
        isSubscribed,
        isBusy,
        isTesting,
        permission,
        statusMessage,
        statusType,
        enablePush,
        disablePush,
        sendTestNotification,
    };
}

import { computed, onMounted, ref } from 'vue';
import { usePage } from '@inertiajs/vue3';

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
            const registration = await navigator.serviceWorker.ready;
            const sub = await registration.pushManager.getSubscription();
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
            statusMessage.value = 'Push notification belum tersedia atau VAPID belum dikonfigurasi.';
            return false;
        }

        isBusy.value = true;
        try {
            const perm = await Notification.requestPermission();
            permission.value = perm;
            if (perm !== 'granted') {
                statusType.value = 'error';
                statusMessage.value = 'Izin notifikasi ditolak oleh browser. Aktifkan izin notifikasi pada pengaturan situs.';
                return false;
            }

            const registration = await navigator.serviceWorker.ready;
            let subscription = await registration.pushManager.getSubscription();
            if (!subscription) {
                subscription = await registration.pushManager.subscribe({
                    userVisibleOnly: true,
                    applicationServerKey: urlBase64ToUint8Array(vapidPublicKey.value),
                });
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
                statusMessage.value = data?.message || 'Gagal menyimpan langganan notifikasi.';
                return false;
            }

            isSubscribed.value = true;
            statusType.value = 'success';
            statusMessage.value = data?.message || 'Notifikasi Agenda aktif (pengingat 30 menit sebelum mulai).';
            return true;
        } catch {
            statusType.value = 'error';
            statusMessage.value = 'Gagal mengaktifkan push notification di browser ini.';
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
            const registration = await navigator.serviceWorker.ready;
            const subscription = await registration.pushManager.getSubscription();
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
            statusMessage.value = data?.message || 'Notifikasi uji terkirim!';
            return true;
        } catch {
            statusType.value = 'error';
            statusMessage.value = 'Koneksi terputus saat mengirim notifikasi uji.';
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

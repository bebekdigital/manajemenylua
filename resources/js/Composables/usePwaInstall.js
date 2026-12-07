import { ref, computed } from 'vue';

// Global singleton state across all pages and components
const deferredPrompt = ref(null);
const isInstalled = ref(false);
const isPromptReady = ref(false);
const showGuideModal = ref(false);
const guideType = ref('manual'); // 'ios' | 'manual' | 'installed'
let isInitialized = false;

export function usePwaInstall() {
    const isStandalone = () => {
        if (typeof window === 'undefined') return false;
        return (
            window.matchMedia('(display-mode: standalone)').matches ||
            window.navigator.standalone === true ||
            document.referrer.includes('android-app://')
        );
    };

    const isIos = computed(() => {
        if (typeof window === 'undefined') return false;
        const ua = window.navigator.userAgent.toLowerCase();
        return /iphone|ipad|ipod/.test(ua);
    });

    const isAndroid = computed(() => {
        if (typeof window === 'undefined') return false;
        const ua = window.navigator.userAgent.toLowerCase();
        return /android/.test(ua);
    });

    const canPromptDirectly = computed(() => Boolean(deferredPrompt.value));

    const checkInstalledStatus = () => {
        if (typeof window === 'undefined') return;
        if (isStandalone()) {
            isInstalled.value = true;
            isPromptReady.value = false;
        }
    };

    const ensureWhiteThemeColor = () => {
        if (typeof document === 'undefined') return;
        const metas = document.querySelectorAll('meta[name="theme-color"]');
        metas.forEach(meta => meta.setAttribute('content', '#ffffff'));
        const tileMeta = document.querySelector('meta[name="msapplication-TileColor"]');
        if (tileMeta) {
            tileMeta.setAttribute('content', '#ffffff');
        }
        const navMeta = document.querySelector('meta[name="msapplication-navbutton-color"]');
        if (navMeta) {
            navMeta.setAttribute('content', '#ffffff');
        }
    };

    const initPwa = () => {
        if (isInitialized || typeof window === 'undefined') return;
        isInitialized = true;

        checkInstalledStatus();
        ensureWhiteThemeColor();

        // 1. Tangkap event beforeinstallprompt (Chrome, Edge, Android)
        window.addEventListener('beforeinstallprompt', (e) => {
            // Cegah banner default mini-infobar browser agar kita bisa memicu dari tombol custom
            e.preventDefault();
            deferredPrompt.value = e;
            isPromptReady.value = true;
        });

        // 2. Event saat aplikasi berhasil dipasang
        window.addEventListener('appinstalled', () => {
            isInstalled.value = true;
            isPromptReady.value = false;
            deferredPrompt.value = null;
            showGuideModal.value = false;
        });

        // 3. Register Service Worker & Auto-Update
        if ('serviceWorker' in navigator) {
            const CURRENT_SW_CACHE = 'ylua-pwa-v191';
            const SW_SCRIPT_URL = '/sw.js?v=191';
            const hadController = Boolean(navigator.serviceWorker.controller);

            if ('caches' in window) {
                caches.keys().then((names) => {
                    for (const name of names) {
                        if (name !== CURRENT_SW_CACHE) {
                            caches.delete(name);
                        }
                    }
                }).catch(() => {});
            }

            const registerSwNow = () => {
                navigator.serviceWorker
                    .register(SW_SCRIPT_URL, { scope: '/', updateViaCache: 'none' })
                    .then((reg) => {
                        reg.update().catch(() => {});

                        reg.onupdatefound = () => {
                            const installingWorker = reg.installing;
                            if (installingWorker) {
                                installingWorker.onstatechange = () => {
                                    if (installingWorker.state === 'installed' && navigator.serviceWorker.controller) {
                                        installingWorker.postMessage({ type: 'SKIP_WAITING' });
                                    }
                                };
                            }
                        };
                    })
                    .catch((err) => {
                        console.warn('[PWA] Service worker registration failed:', err);
                    });
            };

            if (document.readyState === 'complete' || document.readyState === 'interactive') {
                registerSwNow();
            } else {
                window.addEventListener('load', registerSwNow, { once: true });
            }

            // Reload otomatis hanya bila menggantikan controller lama (bukan klaim pertama kali)
            let refreshing = false;
            navigator.serviceWorker.addEventListener('controllerchange', () => {
                if (hadController && !refreshing) {
                    refreshing = true;
                    window.location.reload();
                }
            });
        }
    };

    const installPwa = async () => {
        checkInstalledStatus();

        if (isInstalled.value) {
            guideType.value = 'installed';
            showGuideModal.value = true;
            return { status: 'already_installed' };
        }

        // Jika browser mendukung native prompt dan prompt siap
        if (deferredPrompt.value) {
            try {
                const promptEvent = deferredPrompt.value;
                await promptEvent.prompt();
                const choiceResult = await promptEvent.userChoice;
                
                if (choiceResult.outcome === 'accepted') {
                    isInstalled.value = true;
                    isPromptReady.value = false;
                    deferredPrompt.value = null;
                    return { status: 'accepted' };
                } else {
                    return { status: 'dismissed' };
                }
            } catch (err) {
                console.error('[PWA] Error showing prompt:', err);
            }
        }

        // Jika di perangkat iOS (Safari tidak mendukung beforeinstallprompt)
        if (isIos.value) {
            guideType.value = 'ios';
            showGuideModal.value = true;
            return { status: 'ios_guide' };
        }

        // Jika di desktop/android tapi prompt belum tertangkap atau sudah pernah diabaikan
        guideType.value = 'manual';
        showGuideModal.value = true;
        return { status: 'manual_guide' };
    };

    const closeGuideModal = () => {
        showGuideModal.value = false;
    };

    return {
        deferredPrompt,
        isPromptReady,
        isInstalled,
        isIos,
        isAndroid,
        canPromptDirectly,
        showGuideModal,
        guideType,
        initPwa,
        installPwa,
        closeGuideModal,
    };
}


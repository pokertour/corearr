import { registerCommandPalette } from './command-palette';
import { registerPushToggle } from './push';

document.addEventListener('alpine:init', () => {
    registerPushToggle(window.Alpine);
    registerCommandPalette(window.Alpine);
});

if ('serviceWorker' in navigator) {
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => {});
    });

    // Clicking a push notification while the app is open: navigate in-app instead of opening a new window.
    navigator.serviceWorker.addEventListener('message', (event) => {
        if (event.data?.type === 'navigate' && typeof event.data.url === 'string' && event.data.url.startsWith('/')) {
            window.Livewire ? window.Livewire.navigate(event.data.url) : (window.location.href = event.data.url);
        }
    });
}

// "Install CoreArr" button: keep the deferred prompt and expose it to Alpine.
let deferredInstallPrompt = null;

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    deferredInstallPrompt = event;
    window.dispatchEvent(new CustomEvent('corearr-installable'));
});

document.addEventListener('alpine:init', () => {
    window.Alpine.data('installPrompt', () => ({
        available: !!deferredInstallPrompt,

        init() {
            window.addEventListener('corearr-installable', () => (this.available = true));
            window.addEventListener('appinstalled', () => (this.available = false));
        },

        async install() {
            if (!deferredInstallPrompt) {
                return;
            }

            deferredInstallPrompt.prompt();
            await deferredInstallPrompt.userChoice;
            deferredInstallPrompt = null;
            this.available = false;
        },
    }));
});

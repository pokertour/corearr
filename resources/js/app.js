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

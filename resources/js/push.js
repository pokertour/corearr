/**
 * Web Push subscription management, exposed as the Alpine `pushToggle` component.
 */

function urlBase64ToUint8Array(base64String) {
    const padding = '='.repeat((4 - (base64String.length % 4)) % 4);
    const base64 = (base64String + padding).replace(/-/g, '+').replace(/_/g, '/');
    const raw = window.atob(base64);

    return Uint8Array.from([...raw].map((char) => char.charCodeAt(0)));
}

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

async function api(method, url, body) {
    const response = await fetch(url, {
        method,
        credentials: 'same-origin',
        headers: {
            'Content-Type': 'application/json',
            Accept: 'application/json',
            'X-CSRF-TOKEN': csrfToken(),
            'X-Requested-With': 'XMLHttpRequest',
        },
        body: body ? JSON.stringify(body) : undefined,
    });

    if (!response.ok) {
        throw new Error(`HTTP ${response.status}`);
    }

    return response.json();
}

export const pushSupported = () =>
    'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window && window.isSecureContext;

export async function currentSubscription() {
    if (!pushSupported()) {
        return null;
    }

    const registration = await navigator.serviceWorker.ready;

    return registration.pushManager.getSubscription();
}

export async function subscribe() {
    const permission = await Notification.requestPermission();
    if (permission !== 'granted') {
        throw new Error('permission-denied');
    }

    const { publicKey } = await api('GET', '/push/subscription');
    const registration = await navigator.serviceWorker.ready;

    let subscription = await registration.pushManager.getSubscription();
    if (!subscription) {
        subscription = await registration.pushManager.subscribe({
            userVisibleOnly: true,
            applicationServerKey: urlBase64ToUint8Array(publicKey),
        });
    }

    const encoding = (PushManager.supportedContentEncodings || ['aesgcm'])[0];
    const json = subscription.toJSON();

    await api('POST', '/push/subscription', {
        endpoint: json.endpoint,
        keys: json.keys,
        contentEncoding: encoding,
    });

    return subscription;
}

export async function unsubscribe() {
    const subscription = await currentSubscription();
    if (!subscription) {
        return;
    }

    await api('DELETE', '/push/subscription', { endpoint: subscription.endpoint });
    await subscription.unsubscribe();
}

export function sendTestPush() {
    return api('POST', '/push/test');
}

export function registerPushToggle(Alpine) {
    Alpine.data('pushToggle', () => ({
        supported: pushSupported(),
        subscribed: false,
        busy: false,
        denied: 'Notification' in window && Notification.permission === 'denied',

        async init() {
            if (!this.supported) {
                return;
            }

            this.subscribed = !!(await currentSubscription());
        },

        notify(type, title, message = '') {
            window.dispatchEvent(new CustomEvent('notify', { detail: { type, title, message } }));
        },

        async toggle() {
            this.busy = true;
            const i18n = window.CoreArr?.i18n ?? {};

            try {
                if (this.subscribed) {
                    await unsubscribe();
                    this.subscribed = false;
                    this.notify('info', i18n.pushDisabled ?? 'Push disabled');
                } else {
                    await subscribe();
                    this.subscribed = true;
                    this.notify('success', i18n.pushEnabled ?? 'Push enabled');
                }
            } catch (error) {
                this.denied = Notification.permission === 'denied';
                this.notify('error', i18n.pushError ?? 'Push error', this.denied ? (i18n.pushDenied ?? '') : error.message);
            } finally {
                this.busy = false;
            }
        },

        async test() {
            this.busy = true;
            try {
                await sendTestPush();
                this.notify('success', window.CoreArr?.i18n?.pushTestSent ?? 'Sent');
            } catch (error) {
                this.notify('error', window.CoreArr?.i18n?.pushError ?? 'Push error', error.message);
            } finally {
                this.busy = false;
            }
        },
    }));
}

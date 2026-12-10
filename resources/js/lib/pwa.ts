/** Installable app (PWA) and phone notifications (Web Push). */

interface InstallPromptEvent extends Event {
    prompt: () => Promise<void>;
    userChoice: Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

let deferredPrompt: InstallPromptEvent | null = null;
const listeners = new Set<() => void>();

export function registerServiceWorker(): void {
    if (typeof window === 'undefined' || !('serviceWorker' in navigator)) {
        return;
    }

    window.addEventListener('beforeinstallprompt', (e) => {
        e.preventDefault();
        deferredPrompt = e as InstallPromptEvent;
        listeners.forEach((l) => l());
    });
    window.addEventListener('appinstalled', () => {
        deferredPrompt = null;
        listeners.forEach((l) => l());
    });
    window.addEventListener('load', () => {
        navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch(() => undefined);
    });
}

export function onInstallChange(listener: () => void): () => void {
    listeners.add(listener);

    return () => listeners.delete(listener);
}

export function canPromptInstall(): boolean {
    return deferredPrompt !== null;
}

export async function promptInstall(): Promise<boolean> {
    if (!deferredPrompt) {
        return false;
    }
    await deferredPrompt.prompt();
    const { outcome } = await deferredPrompt.userChoice;
    deferredPrompt = null;
    listeners.forEach((l) => l());

    return outcome === 'accepted';
}

export function isInstalled(): boolean {
    return (
        typeof window !== 'undefined' &&
        (window.matchMedia('(display-mode: standalone)').matches || (navigator as Navigator & { standalone?: boolean }).standalone === true)
    );
}

/** iPhone and iPad Safari have no install prompt: members add it from the Share menu. */
export function isIos(): boolean {
    return typeof navigator !== 'undefined' && /iphone|ipad|ipod/i.test(navigator.userAgent);
}

export function pushSupported(): boolean {
    return typeof window !== 'undefined' && 'serviceWorker' in navigator && 'PushManager' in window && 'Notification' in window;
}

export function urlBase64ToUint8Array(base64: string): Uint8Array<ArrayBuffer> {
    const padding = '='.repeat((4 - (base64.length % 4)) % 4);
    const raw = atob((base64 + padding).replace(/-/g, '+').replace(/_/g, '/'));

    const out = new Uint8Array(new ArrayBuffer(raw.length));
    for (let i = 0; i < raw.length; i++) {
        out[i] = raw.charCodeAt(i);
    }

    return out;
}

function csrf(): string {
    return document.querySelector<HTMLMetaElement>('meta[name="csrf-token"]')?.content ?? '';
}

async function send(method: 'POST' | 'DELETE', body: unknown): Promise<void> {
    const res = await fetch('/push/subscriptions', {
        method,
        headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-CSRF-TOKEN': csrf() },
        credentials: 'same-origin',
        body: JSON.stringify(body),
    });
    if (!res.ok) {
        throw new Error('The server did not accept this device.');
    }
}

export async function currentSubscription(): Promise<PushSubscription | null> {
    if (!pushSupported()) {
        return null;
    }
    const reg = await navigator.serviceWorker.getRegistration('/');

    return reg ? reg.pushManager.getSubscription() : null;
}

/** Asks permission, subscribes this device and saves it. Returns false if the member said no. */
export async function enablePush(vapidKey: string): Promise<boolean> {
    if (!pushSupported()) {
        return false;
    }
    if ((await Notification.requestPermission()) !== 'granted') {
        return false;
    }
    const reg = (await navigator.serviceWorker.getRegistration('/')) ?? (await navigator.serviceWorker.register('/sw.js', { scope: '/' }));
    await navigator.serviceWorker.ready;
    const sub = await reg.pushManager.subscribe({ userVisibleOnly: true, applicationServerKey: urlBase64ToUint8Array(vapidKey) });
    const json = sub.toJSON();
    await send('POST', { endpoint: json.endpoint, keys: json.keys, contentEncoding: (PushManager.supportedContentEncodings ?? ['aes128gcm'])[0] });

    return true;
}

export async function disablePush(): Promise<void> {
    const sub = await currentSubscription();
    if (sub) {
        await send('DELETE', { endpoint: sub.endpoint });
        await sub.unsubscribe();
    }
}

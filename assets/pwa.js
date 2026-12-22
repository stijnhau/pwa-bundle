/*
 * Browser side of stijnhau/pwa-bundle: registers the service worker, and keeps hold of the browser's
 * install offer so the app can make it from its own button. No UI:
 *
 *     import { installApp, installState, onInstallStateChange, registerServiceWorker } from '@stijnhau/pwa-bundle/pwa.js';
 *     registerServiceWorker();                    // on every page
 *     onInstallStateChange((state) => { button.hidden = 'available' !== state; });
 *     button.addEventListener('click', installApp);
 *
 * Import it on every page: the browser makes its offer once, soon after the page has loaded.
 */
let installOffer = null;
let installed = isStandalone();
const listeners = new Set();

window.addEventListener('beforeinstallprompt', (event) => {
    event.preventDefault();
    installOffer = event;
    changed();
});
window.addEventListener('appinstalled', () => {
    installOffer = null;
    installed = true;
    changed();
});

export function registerServiceWorker(url = '/sw.js') {
    if (!('serviceWorker' in navigator) || !window.isSecureContext) {
        return;
    }
    // After the page has loaded, so installing the worker doesn't compete with the page for bandwidth.
    const register = () => navigator.serviceWorker.register(url).catch((error) => {
        // Without a worker the site still works, it just isn't installable or offline-aware.
        console.warn('Service worker not registered:', error);
    });
    if (document.readyState === 'complete') {
        register();
    } else {
        window.addEventListener('load', register, { once: true });
    }
}

/**
 * 'installed' (running as the app, or just installed), 'available' (installApp() offers it),
 * 'ios' (only by hand: Share, then Add to Home Screen) or 'unavailable'
 * (this browser can't, or only from its own menu).
 */
export function installState() {
    if (installed) {
        return 'installed';
    }
    if (installOffer) {
        return 'available';
    }

    return isIos() ? 'ios' : 'unavailable';
}

/** Calls back with installState(), now and whenever it changes. Returns a function that stops it. */
export function onInstallStateChange(callback) {
    listeners.add(callback);
    callback(installState());

    return () => listeners.delete(callback);
}

/** Shows the browser's install dialog, from a click. True when the user accepted. */
export async function installApp() {
    const offer = installOffer;
    if (!offer) {
        return false;
    }
    // The offer can be made only once.
    installOffer = null;
    changed();
    await offer.prompt();
    const { outcome } = await offer.userChoice;

    return outcome === 'accepted';
}

function changed() {
    listeners.forEach((callback) => callback(installState()));
}

function isStandalone() {
    return window.matchMedia('(display-mode: standalone)').matches
        || window.matchMedia('(display-mode: fullscreen)').matches
        || window.navigator.standalone === true;
}

function isIos() {
    // iPadOS reports itself as a Mac, but one with a touch screen.
    return /iPad|iPhone|iPod/.test(navigator.userAgent)
        || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);
}

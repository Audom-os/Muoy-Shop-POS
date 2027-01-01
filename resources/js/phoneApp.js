/**
 * The Android app shows this website. It does what its web view cannot: print, save files and update itself.
 * It adds «MuoyApp» to the page and its version to the browser's name (lib/shop_page.dart in the app).
 */
const app = window.MuoyApp;
export const tell = (what, more = {}) => app.postMessage(JSON.stringify({ what, ...more }));

/** The version of the app this page is shown in, or an empty text in a browser. */
export const appVersion = app ? navigator.userAgent.match(/MuoyShopApp\/([\d.]+)/)?.[1] ?? '' : '';
/** Newer apps print straight to a receipt printer. */
export const printsItself = Boolean(app) && / Printer\b/.test(navigator.userAgent);
/** The newest also hold a line to a label printer, whose language the website speaks (labelPrinter.js). */
export const printsLabels = Boolean(app) && / Labels\b/.test(navigator.userAgent);
/** It rings for new orders by itself, also while it is closed (alarm.js). Android 8 and newer. */
export const ringsItself = Boolean(app) && / Rings\b/.test(navigator.userAgent);

/**
 * App 1.0.0 looks for updates in a place that does not exist, and the first 1.0.2 cannot see the 1.0.2 that replaced it.
 * Their phone's browser gets the new one instead.
 */
export const mustReplace = appVersion === '1.0.0' || (appVersion === '1.0.2' && !printsItself);
export const lookForUpdate = () => {
    if (mustReplace) location.href = 'https://github.com/Audom-os/Muoy-Shop-APK/releases/latest/download/Muoy-Shop.apk';
    else tell('update');
};

export const openBluetooth = () => tell('bluetooth');

const waiting = new Map();
/** Asks the app something it answers (_answer in lib/shop_page.dart). */
export const asks = (what, more) => new Promise((resolve) => {
    const id = `${Date.now()}-${Math.random()}`;
    waiting.set(id, resolve);
    tell(what, { id, ...more });
});
window.muoyAnswer = (id, answer) => {
    waiting.get(id)?.(answer);
    waiting.delete(id);
};

if (app) {
    window.print = () => tell('print');
    // Like any other app, its pages are not zoomed by two fingers. In a browser they still are.
    document.querySelector('meta[name=viewport]').content = 'width=device-width, initial-scale=1, maximum-scale=1, user-scalable=no';
}

/** Hands a file to the app, or to the browser. */
export async function saveFile(blob, name) {
    if (app) {
        const data = await new Promise((resolve, reject) => {
            const reader = new FileReader();
            reader.onload = () => resolve(reader.result.split(',')[1]);
            reader.onerror = () => reject(reader.error);
            reader.readAsDataURL(blob);
        });
        tell('save', { name, data });
        return;
    }
    const link = document.createElement('a');
    link.href = URL.createObjectURL(blob);
    link.download = name;
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
}

/**
 * The Android app shows this website. It does what its web view cannot: print, save files and update itself.
 * It adds «MuoyApp» to the page and its version to the browser's name (lib/shop_page.dart in the app).
 */
const app = window.MuoyApp;
const tell = (what, more = {}) => app.postMessage(JSON.stringify({ what, ...more }));

/** The version of the app this page is shown in, or an empty text in a browser. */
export const appVersion = app ? navigator.userAgent.match(/MuoyShopApp\/([\d.]+)/)?.[1] ?? '' : '';
/** App 1.0.0 looks for updates in a place that does not exist. Its phone's browser gets the new one instead. */
export const mustReplace = appVersion === '1.0.0';
export const lookForUpdate = () => {
    if (mustReplace) location.href = 'https://github.com/Audom-os/Muoy-Shop-APK/releases/latest/download/Muoy-Shop.apk';
    else tell('update');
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

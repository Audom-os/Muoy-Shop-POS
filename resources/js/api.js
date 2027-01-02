import { reactive } from 'vue';
import { saveFile } from './phoneApp';

/** Whether the last try reached the server. A phone often says that it has Internet when nothing gets through. */
export const net = reactive({ online: navigator.onLine });
window.addEventListener('offline', () => { net.online = false; });

/** Small fetch wrapper: JSON in, JSON out, Laravel CSRF cookie, readable errors. */
export class ApiError extends Error {
    constructor(status, message, errors = {}) {
        super(message);
        this.status = status;
        this.errors = Object.fromEntries(Object.entries(errors).map(([k, v]) => [k, v[0]]));
    }
}

let onSignedOut = () => {};
export const whenSignedOut = (fn) => { onSignedOut = fn; };
export const signedOut = () => onSignedOut();

function csrf() {
    const match = document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/);
    return match ? decodeURIComponent(match[1]) : '';
}

function messageFor(status, body) {
    if (status === 419) return 'សម័យប្រើប្រាស់ផុតកំណត់។ សូមផ្ទុកទំព័រឡើងវិញ (Refresh)។';
    if (status === 401) return 'សូមចូលគណនីម្ដងទៀត';
    if (status === 403) return body?.message || 'គណនីនេះមិនមានសិទ្ធិទេ';
    if (status === 404) return 'រកមិនឃើញទិន្នន័យ';
    if (status === 429) return 'ព្យាយាមច្រើនដងពេក។ សូមរង់ចាំ 1 នាទី។';
    if (status === 422) return Object.values(body?.errors ?? {})[0]?.[0] ?? body?.message ?? 'ទិន្នន័យមិនត្រឹមត្រូវ';
    return 'ម៉ាស៊ីនមេមានបញ្ហា។ សូមព្យាយាមម្ដងទៀត។';
}

const NO_ANSWER = 'មិនអាចភ្ជាប់ទៅម៉ាស៊ីនមេបានទេ។ សូមពិនិត្យអ៊ីនធឺណិត។';

/** timeout: for how many milliseconds an answer is waited for. */
async function request(method, url, data, { timeout = data instanceof FormData ? 300000 : 60000, again = false } = {}) {
    const asked = [method, url, data];
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    let body;
    if (method === 'GET') {
        const query = new URLSearchParams(Object.entries(data ?? {}).filter(([, v]) => v !== '' && v != null && v !== false)
            .map(([k, v]) => [k, v === true ? 1 : v]));
        if (query.size) url += `?${query}`;
    } else {
        headers['X-XSRF-TOKEN'] = csrf();
        if (data instanceof FormData) body = data;
        else if (data) {
            headers['Content-Type'] = 'application/json';
            body = JSON.stringify(data);
        }
    }

    let res;
    let json = null;
    const stop = new AbortController();
    const timer = setTimeout(() => stop.abort(), timeout);
    try {
        res = await fetch(`/api/${url}`, { method, headers, body, credentials: 'same-origin', signal: stop.signal });
        const text = await res.text();
        try { json = text ? JSON.parse(text) : null; } catch { if (res.ok) throw new Error('not from the shop'); } // the sign-in page of a WiFi
        net.online = true;
        if (res.headers.get('x-vercel-cache') === 'STALE') window.dispatchEvent(new Event('muoy-stale')); // live.js looks again
    } catch {
        net.online = false;
        throw new ApiError(0, NO_ANSWER);
    } finally {
        clearTimeout(timer);
    }

    // A page that was open for a long time has an old key. Any answer brings the new one.
    if (res.status === 419 && !again) {
        await request('GET', 'me', null, { timeout });
        return request(...asked, { timeout, again: true });
    }
    if (!res.ok) {
        if (res.status === 401) onSignedOut();
        throw new ApiError(res.status, messageFor(res.status, json), json?.errors);
    }
    return json;
}

/** Fetches a file and has it saved. Errors are readable, unlike with a plain link. */
async function download(url, params) {
    let res;
    try {
        res = await fetch(`/api/${url}?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    } catch {
        throw new ApiError(0, NO_ANSWER);
    }
    if (!res.ok) {
        const json = await res.json().catch(() => null);
        if (res.status === 401) onSignedOut();
        throw new ApiError(res.status, messageFor(res.status, json), json?.errors);
    }
    await saveFile(await res.blob(), res.headers.get('Content-Disposition')?.match(/filename="?([^";]+)/)?.[1] ?? 'report.xlsx');
}

export default {
    download,
    get: (url, params, options) => request('GET', url, params, options),
    post: (url, data, options) => request('POST', url, data, options),
    put: (url, data) => request('PUT', url, data),
    delete: (url, data) => request('DELETE', url, data),
};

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

async function request(method, url, data) {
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
    try {
        res = await fetch(`/api/${url}`, { method, headers, body, credentials: 'same-origin' });
    } catch {
        throw new ApiError(0, 'មិនអាចភ្ជាប់ទៅម៉ាស៊ីនមេបានទេ។ សូមពិនិត្យអ៊ីនធឺណិត។');
    }

    const json = res.status === 204 ? null : await res.json().catch(() => null);
    if (!res.ok) {
        if (res.status === 401) onSignedOut();
        throw new ApiError(res.status, messageFor(res.status, json), json?.errors);
    }
    return json;
}

/** Fetches a file and hands it to the browser to save. Errors are readable, unlike with a plain link. */
async function download(url, params) {
    let res;
    try {
        res = await fetch(`/api/${url}?${new URLSearchParams(params)}`, { headers: { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' }, credentials: 'same-origin' });
    } catch {
        throw new ApiError(0, 'មិនអាចភ្ជាប់ទៅម៉ាស៊ីនមេបានទេ។ សូមពិនិត្យអ៊ីនធឺណិត។');
    }
    if (!res.ok) {
        const json = await res.json().catch(() => null);
        if (res.status === 401) onSignedOut();
        throw new ApiError(res.status, messageFor(res.status, json), json?.errors);
    }
    const link = document.createElement('a');
    link.href = URL.createObjectURL(await res.blob());
    link.download = res.headers.get('Content-Disposition')?.match(/filename="?([^";]+)/)?.[1] ?? 'report.xlsx';
    link.click();
    setTimeout(() => URL.revokeObjectURL(link.href), 60000);
}

export default {
    download,
    get: (url, params) => request('GET', url, params),
    post: (url, data) => request('POST', url, data),
    put: (url, data) => request('PUT', url, data),
    delete: (url) => request('DELETE', url),
};

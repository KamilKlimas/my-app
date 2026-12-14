// The only place that calls fetch. Every function resolves to the same small shape,
// { ok, status, code, data }, so callers branch on status and code and never need try/catch.
// status 0 with code 'network' means no HTTP answer at all.

const JSON_TYPE = 'application/json';

function csrfToken() {
    return document.querySelector('meta[name="csrf-token"]')?.content ?? '';
}

async function readJson(response) {
    if (!response.headers.get('Content-Type')?.includes(JSON_TYPE)) {
        return null;
    }

    try {
        return await response.json();
    } catch (error) {
        return null;
    }
}

async function request(url, { method = 'GET', body = undefined, signal = undefined } = {}) {
    const headers = { Accept: JSON_TYPE };

    if (method !== 'GET') {
        headers['X-CSRF-Token'] = csrfToken();
    }

    let response;

    try {
        // No Content-Type for FormData: the browser adds it together with the multipart boundary.
        response = await fetch(url, { method, headers, body, signal, credentials: 'same-origin' });
    } catch (error) {
        // Also AbortError and TimeoutError (a signal fired): to the caller that is "no answer" too.
        return { ok: false, status: 0, code: 'network', data: null };
    }

    // A fatal PHP error still answers with an HTML 500, so a missing JSON body is its own code.
    const payload = await readJson(response);

    if (response.ok && payload?.data) {
        return { ok: true, status: response.status, code: null, data: payload.data };
    }

    return { ok: false, status: response.status, code: payload?.error?.code ?? 'unexpected', data: null };
}

export function uploadDemo(file) {
    const body = new FormData();
    body.append('demo', file);

    return request('/api/demos', { method: 'POST', body });
}

export function getDemoStatus(id, signal) {
    return request(`/api/demos/${encodeURIComponent(id)}/status`, { signal });
}

export function getDuelRadar(id, signal) {
    return request(`/api/duels/${encodeURIComponent(id)}`, { signal });
}

// search is the page's own query string ("" or "?map=…"), so the canvas shows what the server-rendered table shows.
export function getHotspotRadar(search, signal) {
    return request(`/api/hotspots${search}`, { signal });
}

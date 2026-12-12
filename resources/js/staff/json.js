/**
 * Same-origin JSON calls of the staff cards (CONTRACTS R9 to R12). The session cookie and the CSRF
 * token travel as on any staff form; nothing is cached, and an error is reduced to its code.
 */

/**
 * @typedef {{ok: boolean, status: number, data: object}} JsonResult
 */

/**
 * @param {'GET'|'POST'|'PUT'} method
 * @param {string} url
 * @param {{body?: object, csrfToken?: string, fetchImpl?: typeof fetch}} [options]
 * @returns {Promise<JsonResult>}
 */
export async function requestJson(method, url, { body, csrfToken = '', fetchImpl = (...args) => globalThis.fetch(...args) } = {}) {
    const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
    if (method !== 'GET') {
        headers['Content-Type'] = 'application/json';
        headers['X-CSRF-TOKEN'] = csrfToken;
    }
    try {
        const response = await fetchImpl(url, {
            method,
            credentials: 'same-origin',
            cache: 'no-store',
            headers,
            body: body === undefined ? undefined : JSON.stringify(body),
        });
        const data = await readJson(response);
        if (response.status === 401 || response.status === 419) {
            data.error = 'session_expired';
        } else if (response.status === 429) {
            data.error = 'throttled';
        }

        return { ok: response.ok, status: response.status, data };
    } catch {
        return { ok: false, status: 0, data: { error: 'network' } };
    }
}

/** The CSRF token of the staff layout. */
export function csrfToken(doc = globalThis.document) {
    return doc?.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '';
}

/**
 * A reason as the server accepts it (BookingAdmin::reason, UpdateMeetingSettingsRequest): 10 to 500
 * characters after trimming. The server checks it again.
 */
export function validReason(text) {
    const length = [...String(text ?? '').trim()].length;

    return length >= 10 && length <= 500;
}

/** Text for a failed call: the server's own Arabic message when it gave one. */
export function failureText(result, fallback) {
    const { error, message } = result.data ?? {};
    if (error === 'network') {
        return 'تعذّر الاتصال بالخادم. تحقّق من الشبكة ثم أعد المحاولة.';
    }
    if (error === 'session_expired') {
        return 'انتهت جلسة الدخول. حدّث الصفحة وسجّل الدخول من جديد.';
    }
    if (error === 'throttled') {
        return 'محاولات كثيرة متتالية. انتظر قليلًا ثم أعد المحاولة.';
    }

    return typeof message === 'string' && message !== '' ? message : fallback;
}

/** A UTC instant as date and time in the business time zone, digits left to right. */
export function localDateTime(at, timeZone) {
    if (!at) {
        return '—';
    }
    const date = new Date(at);
    if (Number.isNaN(date.getTime())) {
        return '—';
    }

    return new Intl.DateTimeFormat('en-GB', { timeZone, year: 'numeric', month: '2-digit', day: '2-digit', hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(date);
}

/** @param {Response} response */
async function readJson(response) {
    try {
        const parsed = await response.json();

        return parsed !== null && typeof parsed === 'object' ? parsed : {};
    } catch {
        return {};
    }
}

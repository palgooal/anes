/**
 * The meeting endpoints over Fetch (CONTRACTS R2, R3, R4, R5, R6 and R13). Same-origin calls carry the
 * session cookie and the CSRF token; the exchange (R13) goes to the signalling host with credentials
 * so its host-only admission cookie is stored. Responses are never cached (no-store on the server).
 * Nothing secret is logged: an error is reduced to its code.
 */

/**
 * @typedef {{ok: boolean, status: number, data: object}} ApiResult
 */

export class MeetingApi {
    /**
     * @param {{state: string, join: string, leave: string, activate: string, extend?: string}} urls  activate holds "__JOIN__"; extend is the provider's only
     * @param {string} csrfToken
     * @param {typeof fetch} [fetchImpl]
     */
    constructor(urls, csrfToken, fetchImpl = (...args) => globalThis.fetch(...args)) {
        this.urls = urls;
        this.csrfToken = csrfToken;
        this.fetch = fetchImpl;
    }

    /** R2. @returns {Promise<ApiResult>} */
    state() {
        return this.call('GET', this.urls.state);
    }

    /**
     * R3.
     *
     * @param {'video'|'audio'|null} mode
     * @param {string} proof  SHA-256 hex of the nonce
     * @returns {Promise<ApiResult>}
     */
    join(mode, proof) {
        return this.call('POST', this.urls.join, mode === null ? { proof } : { mode, proof });
    }

    /**
     * R4.
     *
     * @param {string} joinId
     * @param {string} participantSid
     * @returns {Promise<ApiResult>}
     */
    activate(joinId, participantSid) {
        return this.call('POST', this.urls.activate.replace('__JOIN__', encodeURIComponent(joinId)), { participant_sid: participantSid });
    }

    /**
     * R5, the provider only. The same request_id is sent again when the same request is retried:
     * the server answers a repeated id with the first outcome (CONTRACTS 3.4).
     *
     * @param {number} minutes  5, 10 or 15
     * @param {string} requestId  a UUID made by the page for this request
     * @returns {Promise<ApiResult>}
     */
    extend(minutes, requestId) {
        return this.call('POST', this.urls.extend, { minutes, request_id: requestId });
    }

    /** R6. @returns {Promise<ApiResult>} */
    leave() {
        return this.call('POST', this.urls.leave, {});
    }

    /**
     * R13, cross-origin to the signalling host. The code is in the body only (CT-01-C07).
     *
     * @param {string} url  from R3's exchange.url
     * @param {{join_id: string, code: string, proof: string}} body  proof is the nonce itself
     * @returns {Promise<ApiResult>}
     */
    async exchange(url, body) {
        try {
            const response = await this.fetch(url, {
                method: 'POST',
                mode: 'cors',
                credentials: 'include',
                cache: 'no-store',
                referrerPolicy: 'no-referrer',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json' },
                body: JSON.stringify(body),
            });

            return { ok: response.ok, status: response.status, data: await readJson(response) };
        } catch {
            return { ok: false, status: 0, data: { error: 'network' } };
        }
    }

    /**
     * @param {'GET'|'POST'} method
     * @param {string} url
     * @param {object} [body]
     * @returns {Promise<ApiResult>}
     */
    async call(method, url, body) {
        const headers = { Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest' };
        if (method !== 'GET') {
            headers['Content-Type'] = 'application/json';
            headers['X-CSRF-TOKEN'] = this.csrfToken;
        }
        try {
            const response = await this.fetch(url, {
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

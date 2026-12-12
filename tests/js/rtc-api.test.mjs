// RTC-07 F1: the browser proof and the endpoint calls (resources/js/rtc/proof.js, api.js).
// Run with Node's built-in runner: node --test tests/js
import assert from 'node:assert/strict';
import { createHash, webcrypto } from 'node:crypto';
import { describe, it } from 'node:test';

import { MeetingApi } from '../../resources/js/rtc/api.js';
import { newNonce, proofOf } from '../../resources/js/rtc/proof.js';

describe('proof', () => {
    it('makes a 256-bit nonce as 64 hexadecimal characters, new each time', () => {
        const first = newNonce(webcrypto);
        assert.match(first, /^[0-9a-f]{64}$/);
        assert.notEqual(newNonce(webcrypto), first);
    });

    it('sends the SHA-256 the server computes over the nonce text (RtcAdmissionExchange)', async () => {
        const nonce = newNonce(webcrypto);
        assert.equal(await proofOf(nonce, webcrypto), createHash('sha256').update(nonce).digest('hex'));
    });
});

/** A fetch that records each call and answers with the given status and body. */
function recorder(status = 200, body = {}) {
    const calls = [];
    const fetchImpl = async (url, init) => {
        calls.push({ url, init });
        return { ok: status >= 200 && status < 300, status, json: async () => body };
    };

    return { calls, fetchImpl };
}

const urls = { state: '/rtc/bookings/7/state', join: '/rtc/bookings/7/join', leave: '/rtc/bookings/7/leave', activate: '/rtc/grants/__JOIN__/activate', extend: '/rtc/bookings/7/extend' };

describe('MeetingApi', () => {
    it('sends R3 with the CSRF token, same-origin credentials and no caching', async () => {
        const { calls, fetchImpl } = recorder(200, { token: 't' });
        await new MeetingApi(urls, 'csrf-value', fetchImpl).join('audio', 'ab'.repeat(32));
        const [{ url, init }] = calls;
        assert.equal(url, '/rtc/bookings/7/join');
        assert.equal(init.method, 'POST');
        assert.equal(init.credentials, 'same-origin');
        assert.equal(init.cache, 'no-store');
        assert.equal(init.headers['X-CSRF-TOKEN'], 'csrf-value');
        assert.deepEqual(JSON.parse(init.body), { mode: 'audio', proof: 'ab'.repeat(32) });
    });

    it('leaves the mode out for the provider', async () => {
        const { calls, fetchImpl } = recorder();
        await new MeetingApi(urls, 'c', fetchImpl).join(null, 'cd'.repeat(32));
        assert.deepEqual(JSON.parse(calls[0].init.body), { proof: 'cd'.repeat(32) });
    });

    it('puts the join id in R4 path and the participant id in the body', async () => {
        const { calls, fetchImpl } = recorder();
        await new MeetingApi(urls, 'c', fetchImpl).activate('J'.repeat(43), 'PA_abc');
        assert.equal(calls[0].url, `/rtc/grants/${'J'.repeat(43)}/activate`);
        assert.deepEqual(JSON.parse(calls[0].init.body), { participant_sid: 'PA_abc' });
    });

    it('sends R13 cross-origin with credentials, the code in the body only and no referrer', async () => {
        const { calls, fetchImpl } = recorder(200, { server_time: 'x' });
        const result = await new MeetingApi(urls, 'c', fetchImpl).exchange('https://rtc.example.test/rtc/session', { join_id: 'j', code: 'k', proof: 'n' });
        const [{ url, init }] = calls;
        assert.equal(url, 'https://rtc.example.test/rtc/session');
        assert.equal(init.mode, 'cors');
        assert.equal(init.credentials, 'include');
        assert.equal(init.referrerPolicy, 'no-referrer');
        assert.equal(init.headers['X-CSRF-TOKEN'], undefined, 'The session CSRF token never goes to the signalling host.');
        assert.deepEqual(JSON.parse(init.body), { join_id: 'j', code: 'k', proof: 'n' });
        assert.equal(result.ok, true);
    });

    it('reduces failures to a code: signed out, throttled, network', async () => {
        assert.equal((await new MeetingApi(urls, 'c', recorder(419).fetchImpl).state()).data.error, 'session_expired');
        assert.equal((await new MeetingApi(urls, 'c', recorder(429).fetchImpl).state()).data.error, 'throttled');
        const offline = await new MeetingApi(urls, 'c', async () => { throw new TypeError('Failed to fetch'); }).state();
        assert.deepEqual(offline, { ok: false, status: 0, data: { error: 'network' } });
    });

    it('sends R5 with the minutes and the request id, and the same id again on a retry (F3)', async () => {
        const { calls, fetchImpl } = recorder(200, { state: 'confirmed' });
        const api = new MeetingApi(urls, 'csrf-value', fetchImpl);
        await api.extend(10, 'req-1');
        await api.extend(10, 'req-1');
        assert.equal(calls[0].url, '/rtc/bookings/7/extend');
        assert.equal(calls[0].init.method, 'POST');
        assert.equal(calls[0].init.headers['X-CSRF-TOKEN'], 'csrf-value');
        assert.deepEqual(JSON.parse(calls[0].init.body), { minutes: 10, request_id: 'req-1' });
        assert.deepEqual(JSON.parse(calls[1].init.body), JSON.parse(calls[0].init.body));
        const refused = await new MeetingApi(urls, 'c', recorder(409, { error: 'already_extended' }).fetchImpl).extend(5, 'req-2');
        assert.equal(refused.data.error, 'already_extended');
    });

    it('keeps the server error code of a refusal', async () => {
        const result = await new MeetingApi(urls, 'c', recorder(409, { error: 'too_early', message: 'x' }).fetchImpl).join(null, 'p');
        assert.equal(result.ok, false);
        assert.equal(result.data.error, 'too_early');
    });
});

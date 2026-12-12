// RTC-07 F4: the administrator's meeting card (R9, R10, R11) and the meeting-setting card (R12)
// (resources/js/staff/meeting-card.js, meeting-settings.js, json.js). Run with: node --test tests/js
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { failureText, requestJson, validReason } from '../../resources/js/staff/json.js';
import { adminView, followUntil, MeetingCardController, PERMANENT_TEXT, REASON_TEXT } from '../../resources/js/staff/meeting-card.js';
import { MeetingSettingsController, saveOutcome, settingsView, STALE_TEXT, UNAVAILABLE_TEXT } from '../../resources/js/staff/meeting-settings.js';

const REASON = 'سبب إداري واضح للاختبار';
const URLS = { state: '/staff/bookings/ANS-1/rtc', end: '/staff/bookings/ANS-1/rtc/end', switch: '/staff/bookings/ANS-1/rtc/switch-to-link' };

/** A fetch answering in turn from `answers` ([status, body]); the last one repeats. */
function scripted(answers) {
    const calls = [];
    const fetchImpl = async (url, init) => {
        const [status, body] = answers[Math.min(calls.length, answers.length - 1)];
        calls.push({ url, init, body: init.body === undefined ? undefined : JSON.parse(init.body) });
        return { ok: status >= 200 && status < 300, status, json: async () => body };
    };
    return { calls, fetchImpl };
}

const noWait = async () => {};

describe('json', () => {
    it('sends the CSRF token on writes only, never caches, and reduces failures to a code', async () => {
        const { calls, fetchImpl } = scripted([[200, {}]]);
        await requestJson('GET', '/a', { fetchImpl, csrfToken: 't' });
        await requestJson('PUT', '/a', { fetchImpl, csrfToken: 't', body: { x: 1 } });
        assert.equal(calls[0].init.headers['X-CSRF-TOKEN'], undefined);
        assert.equal(calls[1].init.headers['X-CSRF-TOKEN'], 't');
        assert.equal(calls[1].init.cache, 'no-store');
        assert.deepEqual((await requestJson('GET', '/a', { fetchImpl: async () => { throw new Error('down'); } })).data, { error: 'network' });
        assert.equal((await requestJson('POST', '/a', scripted([[419, {}]]))).data.error, 'session_expired');
    });

    it('accepts a reason of 10 to 500 characters after trimming, as the server does', () => {
        assert.equal(validReason('   قصير   '), false);
        assert.equal(validReason(REASON), true);
        assert.equal(validReason('أ'.repeat(501)), false);
    });

    it('shows the server message when there is one', () => {
        assert.equal(failureText({ data: { error: 'status', message: 'رسالة الخادم' } }, 'بديل'), 'رسالة الخادم');
        assert.equal(failureText({ data: {} }, 'بديل'), 'بديل');
    });
});

describe('adminView (R11)', () => {
    const state = {
        channel: 'rtc',
        meeting: { status: 'live', end_reason: null, effective_ends_at: '2026-12-06T07:10:00Z', extended_seconds: 600, end_unverified: false, connected_roles: ['beneficiary', 'provider'] },
        fallback: { available: true, state: null, link_form_enabled: false },
    };

    it('shows roles, the business-time end and the extension, and offers both actions on a live meeting', () => {
        const view = adminView(state, 'Asia/Riyadh');
        assert.equal(view.channel, 'جلسة أنيس');
        assert.equal(view.status, 'جارية');
        assert.equal(view.ends, '06/12/2026, 10:10');
        assert.equal(view.extension, '10 دقائق');
        assert.equal(view.connected, 'المستفيد، المرشد');
        assert.equal(view.canEnd, true);
        assert.equal(view.canSwitch, true);
    });

    it('offers nothing while ending, and names the reason after the end', () => {
        const ending = adminView({ ...state, meeting: { ...state.meeting, status: 'ending', end_unverified: true, connected_roles: [] }, fallback: { available: false } }, 'Asia/Riyadh');
        assert.equal(ending.canEnd, false);
        assert.equal(ending.canSwitch, false);
        assert.equal(ending.connected, 'لا أحد');
        assert.notEqual(ending.note, '');
        const ended = adminView({ channel: 'link', meeting: { ...state.meeting, status: 'ended', end_reason: 'switched_to_link' }, fallback: { available: false, link_form_enabled: true } }, 'Asia/Riyadh');
        assert.equal(ended.reason, 'التحويل إلى الرابط الخارجي');
        assert.equal(ended.switched, true);
    });

    it('carries no identity even if one were sent', () => {
        const view = adminView({ ...state, meeting: { ...state.meeting, connected_roles: ['provider'], identity: 'u-42' } }, 'UTC');
        assert.equal(JSON.stringify(view).includes('u-42'), false);
    });
});

describe('MeetingCardController (R9, R10)', () => {
    it('requires the reason and a confirmation before ending, and sends only the reason', async () => {
        const { calls, fetchImpl } = scripted([[200, { state: 'ended', verified: true }]]);
        let asked = 0;
        const card = new MeetingCardController({ urls: URLS, csrfToken: 't', fetchImpl, confirm: () => { asked += 1; return asked > 1; }, wait: noWait });
        assert.deepEqual(await card.end('قصير'), { outcome: 'invalid', text: REASON_TEXT });
        assert.equal((await card.end(REASON)).outcome, 'cancelled');
        assert.equal(calls.length, 0);
        assert.equal((await card.end(`  ${REASON}  `)).outcome, 'done');
        assert.deepEqual(calls[0].body, { reason: REASON });
        assert.equal(calls[0].url, URLS.end);
    });

    it('never sends a second action while one is running', async () => {
        let release;
        const fetchImpl = (url, init) => new Promise((resolve) => { release = () => resolve({ ok: true, status: 200, json: async () => ({ verified: true }) }); });
        const card = new MeetingCardController({ urls: URLS, csrfToken: 't', fetchImpl, confirm: () => true, wait: noWait });
        const first = card.end(REASON);
        assert.equal((await card.switchToLink(REASON, true)).outcome, 'busy');
        await new Promise((resolve) => { setImmediate(resolve); });
        release();
        assert.equal((await first).outcome, 'done');
        assert.equal(card.busy, false);
    });

    it('requires the explicit permanent confirmation for the switch, then sends confirm_permanent', async () => {
        const { calls, fetchImpl } = scripted([[200, { state: 'ended', verified: true }]]);
        const prompts = [];
        const card = new MeetingCardController({ urls: URLS, csrfToken: 't', fetchImpl, confirm: (text) => { prompts.push(text); return true; }, wait: noWait });
        assert.equal((await card.switchToLink(REASON, false)).outcome, 'invalid');
        assert.equal(calls.length, 0);
        assert.equal((await card.switchToLink(REASON, true)).outcome, 'verified');
        assert.deepEqual(prompts, [PERMANENT_TEXT]);
        assert.deepEqual(calls[0].body, { reason: REASON, confirm_permanent: true });
    });

    it('after 202 follows R11 a bounded number of times and opens nothing until verified', async () => {
        const pending = { fallback: { link_form_enabled: false } };
        const verified = scripted([[202, { state: 'ending', verified: false }], [200, pending], [200, { fallback: { link_form_enabled: true } }]]);
        const card = new MeetingCardController({ urls: URLS, csrfToken: 't', fetchImpl: verified.fetchImpl, confirm: () => true, wait: noWait });
        assert.equal((await card.switchToLink(REASON, true)).outcome, 'verified');
        assert.equal(verified.calls.length, 3);
        assert.equal(verified.calls[1].url, URLS.state);

        const stuck = scripted([[202, { state: 'ending', verified: false }], [200, pending]]);
        const waits = [];
        const slow = new MeetingCardController({ urls: URLS, csrfToken: 't', fetchImpl: stuck.fetchImpl, confirm: () => true, wait: async (ms) => { waits.push(ms); } });
        assert.equal((await slow.switchToLink(REASON, true)).outcome, 'unverified');
        assert.equal(stuck.calls.length, 1 + 15);
        assert.ok(waits.every((ms) => ms === 2000));
    });

    it('shows the refusal the server gives', async () => {
        const { fetchImpl } = scripted([[409, { error: 'end_unverified', message: 'لم يُتحقق بعد من إنهاء الاجتماع المدمج' }]]);
        const card = new MeetingCardController({ urls: URLS, csrfToken: 't', fetchImpl, confirm: () => true, wait: noWait });
        assert.deepEqual(await card.switchToLink(REASON, true), { outcome: 'failed', text: 'لم يُتحقق بعد من إنهاء الاجتماع المدمج' });
    });

    it('followUntil reads one at a time and stops at the limit', async () => {
        let reads = 0;
        const result = await followUntil(async () => { reads += 1; return { n: reads }; }, (value) => value.n === 3, { wait: noWait, limit: 5 });
        assert.deepEqual(result, { done: true, value: { n: 3 } });
        assert.equal((await followUntil(async () => ({}), () => false, { wait: noWait, limit: 2 })).done, false);
    });
});

describe('meeting settings (R12)', () => {
    const state = { technical_switch: 'off', default_channel: 'rtc', effective_default: 'link', changed_at: '2026-12-01T06:00:00Z',
        history: [{ at: '2026-12-01T06:00:00Z', actor: 'مسؤول', from: 'link', to: 'rtc', reason: 'سبب التغيير الأول' }] };

    it('shows the switch read-only, the effective default stated plainly, and the history', () => {
        const view = settingsView(state, 'Asia/Riyadh');
        assert.equal(view.switchText, 'معطّل');
        assert.equal(view.current, 'rtc');
        assert.equal(view.effectiveText, 'الحجوزات الجديدة ستُنشأ برابط خارجي لأن التشغيل التقني معطّل.');
        assert.deepEqual(view.history[0], { at: '01/12/2026, 09:00', actor: 'مسؤول', from: 'رابط خارجي', to: 'جلسة أنيس', reason: 'سبب التغيير الأول' });
        assert.equal(settingsView({ ...state, technical_switch: 'on', effective_default: 'rtc' }, 'UTC').effectiveText, 'الحجوزات الجديدة ستُنشأ عبر: جلسة أنيس.');
    });

    it('disables the control when the setting is unreadable (503 setting_unavailable)', () => {
        const view = settingsView({ technical_switch: 'on', default_channel: null, effective_default: 'link', error: 'setting_unavailable', history: [] }, 'UTC');
        assert.equal(view.unavailable, true);
        assert.equal(view.current, null);
        assert.equal(view.message, UNAVAILABLE_TEXT);
    });

    it('sends the value it showed as expected_current, with the trimmed reason', async () => {
        const { calls, fetchImpl } = scripted([[200, state], [200, { default_channel: 'link', effective_default: 'link', notice: 'switch_off' }]]);
        const card = new MeetingSettingsController({ url: '/staff/settings/meetings', csrfToken: 't', fetchImpl });
        assert.equal((await card.save('link', REASON)).outcome, 'invalid');
        await card.load();
        assert.equal((await card.save('link', 'قصير')).outcome, 'invalid');
        assert.equal((await card.save('', REASON)).outcome, 'invalid');
        const saved = await card.save('link', ` ${REASON} `);
        assert.equal(saved.outcome, 'saved');
        assert.equal(calls[1].init.method, 'PUT');
        assert.deepEqual(calls[1].body, { default_channel: 'link', expected_current: 'rtc', reason: REASON });
        assert.match(saved.text, /التشغيل التقني معطّل/);
    });

    it('maps 409, 503, 403, 422 and unchanged to the card texts', () => {
        assert.deepEqual(saveOutcome({ ok: false, status: 409, data: { error: 'stale', default_channel: 'link' } }), { text: STALE_TEXT, reload: true });
        assert.deepEqual(saveOutcome({ ok: false, status: 503, data: { error: 'setting_unavailable' } }), { text: UNAVAILABLE_TEXT, reload: true });
        assert.equal(saveOutcome({ ok: false, status: 403, data: {} }).reload, false);
        assert.equal(saveOutcome({ ok: false, status: 422, data: { error: 'invalid', message: 'اكتب السبب' } }).text, 'اكتب السبب');
        assert.match(saveOutcome({ ok: true, status: 200, data: { notice: 'unchanged' } }).text, /لم يتغير شيء/);
    });

    it('never sends a second save while one is running', async () => {
        let release;
        const fetchImpl = (url, init) => init.method === 'GET'
            ? Promise.resolve({ ok: true, status: 200, json: async () => state })
            : new Promise((resolve) => { release = () => resolve({ ok: true, status: 200, json: async () => ({ default_channel: 'link' }) }); });
        const card = new MeetingSettingsController({ url: '/s', csrfToken: 't', fetchImpl });
        await card.load();
        const first = card.save('link', REASON);
        assert.equal((await card.save('link', REASON)).outcome, 'busy');
        await new Promise((resolve) => { setImmediate(resolve); });
        release();
        assert.equal((await first).outcome, 'saved');
    });
});

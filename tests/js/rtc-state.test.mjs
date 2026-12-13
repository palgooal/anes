// RTC-07 F1: the meeting page's pure rules (resources/js/rtc/state.js, messages.js, clock.js).
// Run with Node's built-in runner: node --test tests/js
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { ServerClock } from '../../resources/js/rtc/clock.js';
import { LOST_TEXT, STATUS_TEXT, endMessage, errorMessage, remoteAbsentText } from '../../resources/js/rtc/messages.js';
import { SECOND_TAB_REASON, activationRefusal, afterDisconnect, lobbyView, lostView, publishPlan, refusalOutcome, singleFlight } from '../../resources/js/rtc/state.js';

const at = (iso) => Date.parse(iso);

function rtcState(meeting = {}, role = 'beneficiary') {
    return {
        server_time: '2026-12-06T05:55:00.000Z',
        channel: 'rtc',
        role,
        booking: { starts_at: '2026-12-06T06:00:00Z', ends_at: '2026-12-06T07:00:00Z', effective_ends_at: '2026-12-06T07:00:00Z' },
        meeting: {
            status: 'provisioned', mode: 'video', effective_ends_at: '2026-12-06T07:00:00Z', extended_seconds: 0, end_reason: null,
            joinable_from: '2026-12-06T06:00:00Z', device_check_from: '2026-12-06T05:50:00Z', ...meeting,
        },
    };
}

describe('lobbyView', () => {
    it('keeps joining closed before joinable_from and opens it at that instant', () => {
        assert.equal(lobbyView(rtcState(), at('2026-12-06T05:59:59Z')).canJoin, false);
        assert.equal(lobbyView(rtcState(), at('2026-12-06T06:00:00Z')).canJoin, true);
    });

    it('offers the device check from device_check_from', () => {
        assert.equal(lobbyView(rtcState(), at('2026-12-06T05:49:59Z')).deviceCheck, false);
        assert.equal(lobbyView(rtcState(), at('2026-12-06T05:50:00Z')).deviceCheck, true);
    });

    it('shows the end state for an ended or ending meeting, with its reason', () => {
        const ended = lobbyView(rtcState({ status: 'ended', end_reason: 'admin' }), at('2026-12-06T06:10:00Z'));
        assert.deepEqual(ended, { view: 'ended', message: endMessage('admin') });
        assert.equal(lobbyView(rtcState({ status: 'ending', end_reason: 'deadline' }), at('2026-12-06T06:10:00Z')).view, 'ended');
    });

    it('treats the effective end as the end even before R2 reports it', () => {
        assert.deepEqual(lobbyView(rtcState(), at('2026-12-06T07:00:00Z')), { view: 'ended', message: endMessage('deadline') });
    });

    it('reads none after the end this page showed as the deadline, and nothing else (RTC07-F6-D01)', () => {
        const none = { ...rtcState(), channel: 'none', meeting: null };
        const deadline = { view: 'ended', message: endMessage('deadline') };
        // The page showed 07:00 (the countdown's confirmed end): from that instant, none is the deadline.
        assert.deepEqual(lobbyView(none, at('2026-12-06T07:00:00Z'), '2026-12-06T07:00:00Z'), deadline);
        assert.deepEqual(afterDisconnect(none, at('2026-12-06T07:00:01Z'), '2026-12-06T07:00:00Z'), deadline);
        // A confirmed extension to 07:05 is the end compared with: before it, none is not the deadline.
        assert.equal(lobbyView(none, at('2026-12-06T07:02:00Z'), '2026-12-06T07:05:00Z').view, 'channel');
        // Before the end (a cancellation in time) and without a known end (a page opened later): the channel message.
        assert.equal(lobbyView(none, at('2026-12-06T06:59:59Z'), '2026-12-06T07:00:00Z').view, 'channel');
        assert.equal(lobbyView(none, at('2026-12-06T08:00:00Z')).view, 'channel');
        // The switch to the link and an unavailable channel keep their own messages after the end.
        for (const channel of ['link', 'rtc_unavailable']) {
            assert.equal(lobbyView({ ...none, channel }, at('2026-12-06T08:00:00Z'), '2026-12-06T07:00:00Z').view, 'channel');
        }
        // An ended meeting keeps its reason: R2's status wins over the known end.
        assert.deepEqual(lobbyView(rtcState({ status: 'ended', end_reason: 'admin' }), at('2026-12-06T08:00:00Z'), '2026-12-06T07:00:00Z'), { view: 'ended', message: endMessage('admin') });
    });
    it('shows the channel message for link, rtc_unavailable and no meeting', () => {
        for (const channel of ['link', 'rtc_unavailable', 'none']) {
            const view = lobbyView({ ...rtcState(), channel, meeting: null }, at('2026-12-06T06:10:00Z'));
            assert.equal(view.view, 'channel');
            assert.ok(view.message.length > 0);
        }
    });

    it('lets only the beneficiary choose the mode (RTC-DEC-02)', () => {
        assert.equal(lobbyView(rtcState({}, 'beneficiary'), at('2026-12-06T06:00:00Z')).chooseMode, true);
        assert.equal(lobbyView(rtcState({}, 'provider'), at('2026-12-06T06:00:00Z')).chooseMode, false);
    });
});

describe('afterDisconnect', () => {
    it('offers joining again while the meeting is live: a removal is not an end (RTC07-DEF-01)', () => {
        assert.deepEqual(afterDisconnect(rtcState({ status: 'live' }), at('2026-12-06T06:10:00Z')), { view: 'lost' });
    });

    it('shows the end state when R2 says the meeting is over', () => {
        assert.equal(afterDisconnect(rtcState({ status: 'ended', end_reason: 'deadline' }), at('2026-12-06T07:00:01Z')).view, 'ended');
        assert.equal(afterDisconnect({ ...rtcState(), channel: 'link', meeting: null }, at('2026-12-06T06:10:00Z')).view, 'ended');
    });

    it('does not guess when R2 cannot be read', () => {
        assert.deepEqual(afterDisconnect(null, at('2026-12-06T06:10:00Z')), { view: 'lost' });
    });
});

describe('refusalOutcome', () => {
    it('ends the page for refusals that joining again cannot fix', () => {
        for (const code of ['not_found', 'ended', 'switched_to_link', 'ineligible']) {
            assert.equal(refusalOutcome(code).final, true, code);
        }
    });

    it('offers joining again for transient refusals', () => {
        for (const code of ['expired', 'not_connected', 'identity_mismatch', 'media_unavailable', 'network', 'signal_failed', 'too_early']) {
            assert.equal(refusalOutcome(code).final, false, code);
        }
    });

    it('never shows an unknown code as such', () => {
        assert.equal(errorMessage('some_internal_code'), errorMessage('not_found'));
        assert.equal(refusalOutcome(undefined).message, errorMessage('not_found'));
    });
});

describe('activationRefusal', () => {
    it('treats not_found as a lost connection (CT-01-C04-A1 b)', () => {
        assert.equal(activationRefusal('not_found'), 'lost');
    });

    // RTC07-F1-OPEN-03 (F5 Q1-A): the sweep revokes the grant before it removes the connection, so
    // R4's not_found can arrive while the connection still looks connected. F1 expected 'refused'
    // here, which showed the end state; the answer no longer depends on the local connection state.
    it('treats not_found that arrives before the removal as lost, not as the end (OPEN-03)', () => {
        assert.equal(activationRefusal('not_found'), 'lost');
        assert.equal(refusalOutcome('not_found').final, true, 'R3 not_found stays final: only R4 goes through activationRefusal');
    });

    it('keeps every other refusal a refusal', () => {
        for (const code of ['expired', 'identity_mismatch', 'ended', 'network', 'throttled', 'not_connected', 'media_unavailable']) {
            assert.equal(activationRefusal(code), 'refused', code);
        }
    });

    it('lets R2 decide after the OPEN-03 race: joining again while live, the end state when over', () => {
        assert.equal(activationRefusal('not_found'), 'lost');
        assert.deepEqual(afterDisconnect(rtcState({ status: 'live' }), at('2026-12-06T06:10:00Z')), { view: 'lost' });
        assert.equal(afterDisconnect(rtcState({ status: 'ended', end_reason: 'admin' }), at('2026-12-06T06:10:00Z')).view, 'ended');
        assert.deepEqual(afterDisconnect(null, at('2026-12-06T06:10:00Z')), { view: 'lost' });
    });
});

describe('lostView', () => {
    it('names another tab or device when the media server replaced this connection (DUPLICATE_IDENTITY)', () => {
        assert.deepEqual(lostView(SECOND_TAB_REASON, true), { message: LOST_TEXT.second_tab, action: LOST_TEXT.second_tab_action });
        assert.equal(SECOND_TAB_REASON, 'DUPLICATE_IDENTITY');
    });

    it('keeps the general text and "rejoin" for every other reason', () => {
        for (const reason of ['NOT_ACTIVATED', 'SIGNAL_CLOSE', 'PARTICIPANT_REMOVED', 'UNKNOWN_REASON', undefined]) {
            assert.deepEqual(lostView(reason, true), { message: STATUS_TEXT.lost, action: LOST_TEXT.rejoin_action }, String(reason));
        }
    });

    it('concludes nothing when R2 could not be read, and offers trying again', () => {
        assert.deepEqual(lostView('NOT_ACTIVATED', false), { message: LOST_TEXT.unknown, action: LOST_TEXT.retry_action });
    });
});

describe('singleFlight', () => {
    it('ignores a call made while one runs, and releases after success', async () => {
        let calls = 0;
        let finish;
        const run = singleFlight(() => new Promise((resolve) => {
            calls += 1;
            finish = resolve;
        }));
        const first = run();
        assert.equal(run.running(), true);
        assert.equal(await run(), false);
        finish('ok');
        assert.equal(await first, 'ok');
        assert.equal(run.running(), false);
        const again = run();
        finish('ok');
        await again;
        assert.equal(calls, 2);
    });

    it('releases after a failure', async () => {
        const run = singleFlight(async () => {
            throw new Error('refused');
        });
        await assert.rejects(run());
        assert.equal(run.running(), false);
    });

    it('passes the arguments through', async () => {
        const run = singleFlight(async (devices) => devices);
        assert.deepEqual(await run({ audioinput: 'mic-2' }), { audioinput: 'mic-2' });
    });
});

describe('publishPlan', () => {
    it('publishes only what R4 granted, and no camera in audio mode', () => {
        assert.deepEqual(publishPlan('video', { publish: ['camera', 'microphone'] }), { microphone: true, camera: true });
        assert.deepEqual(publishPlan('audio', { publish: ['microphone'] }), { microphone: true, camera: false });
        assert.deepEqual(publishPlan('audio', { publish: ['camera', 'microphone'] }), { microphone: true, camera: false });
        assert.deepEqual(publishPlan('video', undefined), { microphone: false, camera: false });
    });
});

describe('remoteAbsentText', () => {
    it('names the other role, waiting or gone', () => {
        assert.match(remoteAbsentText('beneficiary', false), /المرشد/);
        assert.match(remoteAbsentText('provider', true), /غادر المستفيد/);
    });
});

describe('ServerClock', () => {
    it('reads time on the server clock from the last server_time', () => {
        let local = at('2026-12-06T05:00:00Z');
        const clock = new ServerClock(() => local);
        clock.sync('2026-12-06T05:00:10.000Z');
        local += 1000;
        assert.equal(clock.now(), at('2026-12-06T05:00:11Z'));
    });

    it('ignores a missing or invalid server_time', () => {
        const clock = new ServerClock(() => 1000);
        clock.sync(undefined);
        clock.sync('not a date');
        assert.equal(clock.now(), 1000);
    });
});

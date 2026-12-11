// RTC-07 F1: the meeting page's pure rules (resources/js/rtc/state.js, messages.js, clock.js).
// Run with Node's built-in runner: node --test tests/js
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import { ServerClock } from '../../resources/js/rtc/clock.js';
import { endMessage, errorMessage, remoteAbsentText } from '../../resources/js/rtc/messages.js';
import { activationRefusal, afterDisconnect, lobbyView, publishPlan, refusalOutcome } from '../../resources/js/rtc/state.js';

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
    it('treats not_found after the connection was lost as a lost connection (CT-01-C04-A1 b)', () => {
        assert.equal(activationRefusal('not_found', true), 'lost');
    });

    it('keeps not_found on a live connection, and every other refusal, a refusal', () => {
        assert.equal(activationRefusal('not_found', false), 'refused');
        for (const code of ['expired', 'identity_mismatch', 'ended', 'network', 'throttled']) {
            assert.equal(activationRefusal(code, true), 'refused');
        }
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

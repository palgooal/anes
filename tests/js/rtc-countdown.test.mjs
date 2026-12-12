// RTC-07 F3: the countdown and the extension decisions (resources/js/rtc/countdown.js).
// Run with Node's built-in runner: node --test tests/js
import assert from 'node:assert/strict';
import { describe, it } from 'node:test';

import {
    FOLLOW_LIMIT_MS, LatestOnly, PendingFollower, announcementFor, clockTime, confirmedEndOf, extensionInForce,
    extensionNotice, extensionOffered, extensionOutcome, formatRemaining, minutesText, remainingMs, stageOf,
} from '../../resources/js/rtc/countdown.js';

const END = '2026-12-20T10:45:00Z';
const at = (iso) => Date.parse(iso);

/** A provider's R2 while live, read at the given server time. */
function providerState(readAt, overrides = {}) {
    return {
        server_time: readAt,
        channel: 'rtc',
        role: 'provider',
        booking: { starts_at: '2026-12-20T10:00:00Z', ends_at: END, effective_ends_at: END },
        meeting: { status: 'live', effective_ends_at: END, extended_seconds: 0 },
        extension: { available: false, options: [], opens_at: '2026-12-20T10:40:00Z' },
        ...overrides,
    };
}

describe('countdown', () => {
    it('counts down from the server clock to effective_ends_at as hh:mm:ss', () => {
        assert.equal(formatRemaining(remainingMs(END, at('2026-12-20T09:44:58Z'))), '01:00:02');
        assert.equal(formatRemaining(remainingMs(END, at('2026-12-20T10:44:59.200Z'))), '00:00:01', 'Rounded up: zero only at the end.');
        assert.equal(formatRemaining(remainingMs(END, at('2026-12-20T10:46:00Z'))), '00:00:00', 'Never below zero.');
        assert.equal(formatRemaining(remainingMs(undefined, 0)), '--:--:--');
    });

    it('changes stage at five minutes and at one minute', () => {
        assert.equal(stageOf(5 * 60 * 1000 + 1), 'normal');
        assert.equal(stageOf(5 * 60 * 1000), 'warn');
        assert.equal(stageOf(60 * 1000 + 1), 'warn');
        assert.equal(stageOf(60 * 1000), 'danger');
        assert.equal(stageOf(0), 'over');
        assert.equal(stageOf(null), 'normal');
    });

    it('announces each warning once, the furthest one after a skipped tick, and nothing when the end moved later', () => {
        assert.equal(announcementFor('normal', 'normal'), null);
        assert.equal(announcementFor('normal', 'warn'), 'warn');
        assert.equal(announcementFor('warn', 'warn'), null, 'No repeat on the next tick.');
        assert.equal(announcementFor('warn', 'danger'), 'danger');
        assert.equal(announcementFor('normal', 'danger'), 'danger', 'A page in the background skipped the five-minute tick.');
        assert.equal(announcementFor('danger', 'warn'), null, 'An extension moved the end later.');
        assert.equal(announcementFor('danger', 'over'), null);
        assert.equal(announcementFor(null, 'warn'), 'warn', 'Joining inside the last five minutes is announced once.');
        assert.equal(announcementFor(null, 'normal'), null);
    });
});

describe('extension offer (provider)', () => {
    it('opens at opens_at and closes two seconds before the end, by the server clock', () => {
        const state = providerState('2026-12-20T10:30:00.000Z');
        assert.equal(extensionOffered(state, at('2026-12-20T10:39:59.999Z')), false);
        assert.equal(extensionOffered(state, at('2026-12-20T10:40:00Z')), true);
        assert.equal(extensionOffered(state, at('2026-12-20T10:44:57.999Z')), true);
        assert.equal(extensionOffered(state, at('2026-12-20T10:44:58Z')), false, 'RTC-EXT-15.');
    });

    it('stays closed when R2 read inside the window said no, after an extension, and for anyone but a live provider', () => {
        const now = at('2026-12-20T10:42:00Z');
        assert.equal(extensionOffered(providerState('2026-12-20T10:41:00Z'), now), false, 'R2 inside the window: available false.');
        assert.equal(extensionOffered(providerState('2026-12-20T10:41:00Z', { extension: { available: true, options: [5, 10, 15], opens_at: '2026-12-20T10:40:00Z' } }), now), true);
        assert.equal(extensionOffered(providerState('2026-12-20T10:30:00Z', { meeting: { status: 'live', effective_ends_at: END, extended_seconds: 300 } }), now), false);
        assert.equal(extensionOffered(providerState('2026-12-20T10:30:00Z', { meeting: { status: 'ending', effective_ends_at: END, extended_seconds: 0 } }), now), false);
        assert.equal(extensionOffered({ ...providerState('2026-12-20T10:30:00Z'), role: 'beneficiary' }, now), false);
        assert.equal(extensionOffered({ ...providerState('2026-12-20T10:30:00Z'), extension: undefined }, now), false);
        assert.equal(extensionOffered(null, now), false);
    });
});

describe('extension notice (beneficiary)', () => {
    const extended = {
        server_time: '2026-12-20T10:43:00Z',
        channel: 'rtc',
        role: 'beneficiary',
        booking: { ends_at: END, effective_ends_at: '2026-12-20T10:55:00Z' },
        meeting: { status: 'live', effective_ends_at: '2026-12-20T10:55:00Z', extended_seconds: 600, extension_state: 'confirmed' },
    };

    it('comes from server state once per extension, including one already in force at join', () => {
        assert.deepEqual(extensionNotice(null, extended), { minutes: 10, endsAt: '2026-12-20T10:55:00Z' });
        assert.equal(extensionNotice(600, extended), null, 'Not shown again for the same extension.');
        assert.equal(extensionNotice(null, { ...extended, meeting: { ...extended.meeting, extended_seconds: 0, effective_ends_at: END, extension_state: null } }), null);
        assert.equal(extensionNotice(null, { ...extended, role: 'provider' }), null);
    });

    it('is shown for a confirmed extension only: never while pending, never once reverted (RTC07-F3-OBS-01)', () => {
        const pending = { ...extended, meeting: { ...extended.meeting, extension_state: 'pending' } };
        assert.equal(extensionInForce(pending), false);
        assert.equal(extensionNotice(null, pending), null);
        const reverted = { ...extended, meeting: { ...extended.meeting, effective_ends_at: END, extension_state: 'reverted' } };
        assert.equal(extensionInForce(reverted), false);
        assert.equal(extensionNotice(null, reverted), null);
        assert.equal(extensionInForce(extended), true);
    });

    it('words the duration and the new end in the association time zone', () => {
        assert.equal(minutesText(5), '5 دقائق');
        assert.equal(minutesText(10), '10 دقائق');
        assert.equal(minutesText(15), '15 دقيقة');
        assert.equal(clockTime('2026-12-20T07:55:00Z', 'Asia/Riyadh'), '10:55');
        assert.equal(clockTime('nonsense', 'Asia/Riyadh'), '');
    });
});

describe('extension outcome (R5)', () => {
    it('counts only R5 "confirmed" as an extension', () => {
        assert.deepEqual(extensionOutcome({ ok: true, status: 200, data: { state: 'confirmed', effective_ends_at: END } }), { outcome: 'confirmed' });
        assert.deepEqual(extensionOutcome({ ok: true, status: 200, data: { state: 'pending' } }), { outcome: 'refused', code: 'not_confirmed' });
    });

    it('keeps refusals final and lets a failure in transit be retried', () => {
        for (const code of ['not_provider', 'window_not_open', 'final_seconds', 'already_extended', 'ended', 'conflict', 'unavailable', 'invalid_minutes', 'not_confirmed', 'session_expired']) {
            assert.deepEqual(extensionOutcome({ ok: false, status: 409, data: { error: code } }), { outcome: 'refused', code });
        }
        assert.deepEqual(extensionOutcome({ ok: false, status: 0, data: { error: 'network' } }), { outcome: 'retry', code: 'network' });
        assert.deepEqual(extensionOutcome({ ok: false, status: 429, data: { error: 'throttled' } }), { outcome: 'retry', code: 'throttled' });
        assert.deepEqual(extensionOutcome({ ok: false, status: 502, data: {} }), { outcome: 'retry', code: 'network' });
        assert.deepEqual(extensionOutcome({ ok: false, status: 422, data: {} }), { outcome: 'refused', code: 'invalid_request' });
    });
});

describe('confirmed end (RTC07-F3-OBS-01)', () => {
    const NEW_END = '2026-12-20T10:55:00Z';
    const r2 = (extensionState, effectiveEnd) => ({
        booking: { ends_at: END, effective_ends_at: effectiveEnd },
        meeting: { status: 'live', effective_ends_at: effectiveEnd, extended_seconds: extensionState === null ? 0 : 600, extension_state: extensionState },
    });

    it('keeps the last confirmed end while pending, and the original end on a first join during pending', () => {
        assert.equal(confirmedEndOf(r2('pending', NEW_END), END), END, 'The claimed end is not shown before confirmation.');
        assert.equal(confirmedEndOf(r2('pending', NEW_END), null), END, 'First join during pending: booking.ends_at.');
    });

    it('moves to the new end once confirmed, and back to the earlier end when reverted', () => {
        assert.equal(confirmedEndOf(r2('confirmed', NEW_END), END), NEW_END);
        assert.equal(confirmedEndOf(r2('reverted', END), NEW_END), END);
        assert.equal(confirmedEndOf(r2(null, END), null), END);
        assert.equal(confirmedEndOf(null, END), END);
    });
});

describe('late answers (RTC07-F3-OBS-01)', () => {
    it('never lets an older read replace a newer one, nor a read started before a confirmed R5', () => {
        const reads = new LatestOnly();
        const first = reads.begin();
        const second = reads.begin();
        assert.equal(reads.accept(second), true);
        assert.equal(reads.accept(first), false, 'The older answer arrived late.');
        const third = reads.begin();
        reads.supersede();
        assert.equal(reads.accept(third), false, 'Started before R5 confirmed.');
        assert.equal(reads.accept(reads.begin()), true);
    });
});

/** A manual clock and timer queue for the follower. */
function manualScheduler() {
    let now = 0;
    let nextId = 1;
    const timers = new Map();

    return {
        scheduler: {
            setTimer: (callback, ms) => {
                const id = nextId++;
                timers.set(id, { at: now + ms, callback });

                return id;
            },
            clearTimer: (id) => timers.delete(id),
            now: () => now,
        },
        pending: () => timers.size,
        /** Moves the clock on and runs the timers that are due, letting their reads answer. */
        async advance(ms) {
            now += ms;
            for (const [id, timer] of [...timers]) {
                if (timer.at <= now) {
                    timers.delete(id);
                    timer.callback();
                }
            }
            for (let turn = 0; turn < 10; turn += 1) {
                await Promise.resolve();
            }
        },
    };
}

const pendingState = { meeting: { extension_state: 'pending' } };
const confirmedState = { meeting: { extension_state: 'confirmed' } };

describe('pending follow-up (RTC07-F3-OBS-01)', () => {
    it('reads R2 once a second and stops as soon as R2 is no longer pending', async () => {
        const clock = manualScheduler();
        const answers = [pendingState, pendingState, confirmedState];
        let reads = 0;
        const follower = new PendingFollower(async () => answers[reads++], clock.scheduler);
        assert.equal(follower.follow(), true);
        await clock.advance(999);
        assert.equal(reads, 0, 'Not before a second.');
        await clock.advance(1);
        await clock.advance(1000);
        await clock.advance(1000);
        assert.equal(reads, 3);
        assert.equal(follower.active, false);
        assert.equal(clock.pending(), 0, 'No timer left.');
    });

    it('runs one cycle at a time and one read at a time', async () => {
        const clock = manualScheduler();
        let reads = 0;
        let release;
        const follower = new PendingFollower(() => {
            reads += 1;

            return new Promise((resolve) => { release = resolve; });
        }, clock.scheduler);
        assert.equal(follower.follow(), true);
        assert.equal(follower.follow(), false, 'A second cycle does not start while one runs.');
        await clock.advance(1000);
        await clock.advance(3000);
        assert.equal(reads, 1, 'No new read while the first has not answered.');
        assert.equal(clock.pending(), 0);
        release(pendingState);
        await clock.advance(0);
        assert.equal(clock.pending(), 1, 'The next read is scheduled after the answer.');
        follower.stop();
    });

    it('stops at the 15-second limit without deciding anything, and a later sync starts a new cycle', async () => {
        const clock = manualScheduler();
        let reads = 0;
        const follower = new PendingFollower(async () => { reads += 1; return pendingState; }, clock.scheduler);
        follower.follow();
        for (let second = 0; second < 20; second += 1) {
            await clock.advance(1000);
        }
        assert.equal(follower.active, false);
        assert.equal(reads, FOLLOW_LIMIT_MS / 1000);
        assert.equal(clock.pending(), 0);
        assert.equal(follower.follow(), true, 'The next sync may follow again.');
        follower.stop();
    });

    it('keeps going after a failed read until the limit', async () => {
        const clock = manualScheduler();
        const answers = [null, pendingState, confirmedState];
        let reads = 0;
        const follower = new PendingFollower(async () => {
            const answer = answers[reads++];
            if (answer === null) {
                throw new Error('network');
            }

            return answer;
        }, clock.scheduler);
        follower.follow();
        await clock.advance(1000);
        await clock.advance(1000);
        await clock.advance(1000);
        assert.equal(reads, 3);
        assert.equal(follower.active, false);
    });

    it('releases its timer on stop and ignores an answer still on its way (leaving or the end)', async () => {
        const clock = manualScheduler();
        let release;
        let reads = 0;
        const follower = new PendingFollower(() => {
            reads += 1;

            return new Promise((resolve) => { release = resolve; });
        }, clock.scheduler);
        follower.follow();
        follower.stop();
        assert.equal(clock.pending(), 0, 'Timer released.');
        follower.follow();
        await clock.advance(1000);
        follower.stop();
        release(pendingState);
        await clock.advance(1000);
        assert.equal(reads, 1);
        assert.equal(clock.pending(), 0, 'The late answer schedules nothing.');
    });
});

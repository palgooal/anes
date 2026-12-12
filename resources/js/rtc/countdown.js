/**
 * The countdown and the extension of the meeting page (ANIS-RTC-005-FRONTEND 2.5; RTC-07 F3), as
 * pure decisions from the server's state (R2, R5) and the server clock, plus the follow-up of a
 * pending extension with injected timers. No DOM and no network here, so the rules are tested with
 * Node's built-in runner (tests/js). The server decides again on every request: these only choose
 * what the page shows.
 */

/** The countdown turns to its warning stage at five minutes left. */
export const WARN_MS = 5 * 60 * 1000;

/** The countdown turns to its final stage at one minute left. */
export const DANGER_MS = 60 * 1000;

/** RTC-EXT-15: the extension option closes in the final two seconds, as R5 refuses them. */
export const FINAL_MS = 2000;

/** RTC-EXT-03: the durations offered (R5 accepts these only). */
export const EXTENSION_MINUTES = [5, 10, 15];

const STAGE_RANK = { normal: 0, warn: 1, danger: 2, over: 3 };

/**
 * @param {string|null|undefined} endsAt  ISO time from the server
 * @param {number} nowMs  server-clock milliseconds
 * @returns {number|null}  milliseconds left, never below zero; null without a valid end
 */
export function remainingMs(endsAt, nowMs) {
    const endsAtMs = Date.parse(endsAt ?? '');

    return Number.isFinite(endsAtMs) ? Math.max(0, endsAtMs - nowMs) : null;
}

/**
 * hh:mm:ss, rounded up to the second, so 00:00:00 means the end has come.
 *
 * @param {number|null} ms
 * @returns {string}
 */
export function formatRemaining(ms) {
    if (ms === null || !Number.isFinite(ms)) {
        return '--:--:--';
    }
    const seconds = Math.ceil(Math.max(0, ms) / 1000);
    const pad = (value) => String(value).padStart(2, '0');

    return `${pad(Math.floor(seconds / 3600))}:${pad(Math.floor((seconds % 3600) / 60))}:${pad(seconds % 60)}`;
}

/**
 * @param {number|null} ms
 * @returns {'normal'|'warn'|'danger'|'over'}
 */
export function stageOf(ms) {
    if (ms === null) {
        return 'normal';
    }
    if (ms <= 0) {
        return 'over';
    }
    if (ms <= DANGER_MS) {
        return 'danger';
    }

    return ms <= WARN_MS ? 'warn' : 'normal';
}

/**
 * The warning to announce when the stage moves on: once per crossing, the furthest one when a
 * tick skipped a stage (a page in the background), and nothing when the end moved later (an
 * extension) or the stage did not change.
 *
 * @param {'normal'|'warn'|'danger'|'over'|null} previous  null before the first tick
 * @param {'normal'|'warn'|'danger'|'over'} current
 * @returns {'warn'|'danger'|null}
 */
export function announcementFor(previous, current) {
    if (current !== 'warn' && current !== 'danger') {
        return null;
    }

    return previous === null || STAGE_RANK[current] > STAGE_RANK[previous] ? current : null;
}

/**
 * Whether the provider is offered the extension now (FRONTEND 2.5; CONTRACTS 3.1): a live
 * meeting not yet extended, from opens_at until the final two seconds. R2's offer is advisory:
 * when R2 was read inside the window and said no, the option stays closed; R5 decides in any case.
 *
 * @param {object|null} state  the last R2 body
 * @param {number} nowMs
 * @returns {boolean}
 */
export function extensionOffered(state, nowMs) {
    const meeting = state?.meeting;
    const offer = state?.extension;
    if (state?.role !== 'provider' || state.channel !== 'rtc' || !meeting || !offer || meeting.status !== 'live' || (meeting.extended_seconds ?? 0) > 0) {
        return false;
    }
    const opensAtMs = Date.parse(offer.opens_at ?? '');
    const endsAtMs = Date.parse(meeting.effective_ends_at ?? '');
    if (!Number.isFinite(opensAtMs) || !Number.isFinite(endsAtMs)) {
        return false;
    }
    const readAtMs = Date.parse(state.server_time ?? '');
    if (Number.isFinite(readAtMs) && readAtMs >= opensAtMs && offer.available !== true) {
        return false;
    }

    return nowMs >= opensAtMs && nowMs < endsAtMs - FINAL_MS;
}

/**
 * The extension state R2 reports (CONTRACTS 3.1, amendment 0.4.1).
 *
 * @param {object|null} state
 * @returns {'pending'|'confirmed'|'reverted'|null}
 */
export function extensionStateOf(state) {
    const value = state?.meeting?.extension_state;

    return value === 'pending' || value === 'confirmed' || value === 'reverted' ? value : null;
}

/**
 * Whether R2 shows a confirmed extension in force (RTC07-F3-OBS-01): only "confirmed" counts.
 * A pending one is not yet decided; a reverted one is back on the earlier end.
 *
 * @param {object|null} state
 * @returns {boolean}
 */
export function extensionInForce(state) {
    return extensionStateOf(state) === 'confirmed' && (state?.meeting?.extended_seconds ?? 0) > 0;
}

/**
 * The end the countdown shows, from server state that is confirmed only: while an extension is
 * pending, the last confirmed end stays; a page that has none yet (first join during pending)
 * uses booking.ends_at, the meeting's original end (CONTRACTS 3.1).
 *
 * @param {object|null} state  an R2 body
 * @param {string|null} confirmedEnd  the end shown so far, or null
 * @returns {string|null}
 */
export function confirmedEndOf(state, confirmedEnd) {
    if (extensionStateOf(state) === 'pending') {
        return confirmedEnd ?? state?.booking?.ends_at ?? null;
    }

    return state?.meeting?.effective_ends_at ?? confirmedEnd;
}
/**
 * The beneficiary's notice (RTC-EXT-06), from server state only: shown once for each extension
 * the page learns of, including one already in force when the page joins.
 *
 * @param {number|null} noticedSeconds  extended_seconds of the notice already shown, or null
 * @param {object|null} state
 * @returns {{minutes: number, endsAt: string}|null}
 */
export function extensionNotice(noticedSeconds, state) {
    if (state?.role !== 'beneficiary' || !extensionInForce(state)) {
        return null;
    }
    const seconds = state.meeting.extended_seconds;
    if (seconds === noticedSeconds) {
        return null;
    }

    return { minutes: Math.round(seconds / 60), endsAt: state.meeting.effective_ends_at };
}

/**
 * What an R5 answer means for the page: confirmed (only R5's own "confirmed" counts), a refusal
 * with its code, or a failure in transit, which may be retried with the same request_id.
 *
 * @param {{ok: boolean, status: number, data: object}} result
 * @returns {{outcome: 'confirmed'|'refused'|'retry', code?: string}}
 */
export function extensionOutcome(result) {
    if (result.ok) {
        return result.data?.state === 'confirmed' ? { outcome: 'confirmed' } : { outcome: 'refused', code: 'not_confirmed' };
    }
    const code = typeof result.data?.error === 'string' ? result.data.error : '';
    if (code === 'network' || code === 'throttled' || (code === '' && (result.status === 0 || result.status >= 500))) {
        return { outcome: 'retry', code: code || 'network' };
    }

    return { outcome: 'refused', code: code || 'invalid_request' };
}

/**
 * The time of day in the association's time zone, as hh:mm with Latin digits.
 *
 * @param {string} at  ISO time
 * @param {string} timeZone  IANA name from the page
 * @returns {string}
 */
export function clockTime(at, timeZone) {
    const atMs = Date.parse(at ?? '');
    if (!Number.isFinite(atMs)) {
        return '';
    }
    try {
        return new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23', timeZone }).format(atMs);
    } catch {
        return new Intl.DateTimeFormat('en-GB', { hour: '2-digit', minute: '2-digit', hourCycle: 'h23' }).format(atMs);
    }
}

/**
 * "5 دقائق", "10 دقائق", "15 دقيقة": the Arabic count form.
 *
 * @param {number} minutes
 * @returns {string}
 */
export function minutesText(minutes) {
    return minutes >= 3 && minutes <= 10 ? `${minutes} دقائق` : `${minutes} دقيقة`;
}

/** RTC07-F3-OBS-01: R2 is read again this often while an extension is pending. */
export const FOLLOW_INTERVAL_MS = 1000;

/** RTC07-F3-OBS-01: one follow-up cycle lasts at most this long (owner, 2026-12-12). */
export const FOLLOW_LIMIT_MS = 15000;

/**
 * Keeps a late answer from replacing a newer one: each read takes a number when it starts, and
 * an answer is applied only when no read started after it has been applied already.
 */
export class LatestOnly {
    #issued = 0;
    #applied = 0;

    /** @returns {number} the number of a read that starts now */
    begin() {
        this.#issued += 1;

        return this.#issued;
    }

    /**
     * @param {number} ticket
     * @returns {boolean} whether this answer may be applied (it then becomes the newest)
     */
    accept(ticket) {
        if (ticket <= this.#applied) {
            return false;
        }
        this.#applied = ticket;

        return true;
    }

    /** A newer confirmed state came from elsewhere (R5): every read already started is stale. */
    supersede() {
        this.#applied = this.#issued;
    }
}

/**
 * The follow-up of a pending extension: R2 once a second, one read at a time, one cycle at a time,
 * for at most FOLLOW_LIMIT_MS. It stops when R2 no longer says pending, at the limit, or on stop().
 * Stopping at the limit decides nothing: the page keeps its last confirmed state, and the next
 * read from any source brings the server's state back.
 */
export class PendingFollower {
    #read;
    #setTimer;
    #clearTimer;
    #now;
    #timer = null;
    #cycle = 0;
    #active = false;
    #deadline = 0;

    /**
     * @param {() => Promise<object|null>} read  reads R2 and resolves with the state now in force
     * @param {{setTimer?: Function, clearTimer?: Function, now?: () => number}} [scheduler]
     */
    constructor(read, { setTimer = (callback, ms) => setTimeout(callback, ms), clearTimer = (id) => clearTimeout(id), now = () => Date.now() } = {}) {
        this.#read = read;
        this.#setTimer = setTimer;
        this.#clearTimer = clearTimer;
        this.#now = now;
    }

    /** @returns {boolean} whether a cycle is running */
    get active() {
        return this.#active;
    }

    /** Starts a cycle; does nothing while one runs. @returns {boolean} whether one started */
    follow() {
        if (this.#active) {
            return false;
        }
        this.#active = true;
        this.#cycle += 1;
        this.#deadline = this.#now() + FOLLOW_LIMIT_MS;
        this.#schedule(this.#cycle);

        return true;
    }

    /** Ends the cycle and releases its timer; an answer still on its way is then ignored. */
    stop() {
        this.#active = false;
        this.#cycle += 1;
        if (this.#timer !== null) {
            this.#clearTimer(this.#timer);
            this.#timer = null;
        }
    }

    /** @param {number} cycle */
    #schedule(cycle) {
        this.#timer = this.#setTimer(() => this.#tick(cycle), FOLLOW_INTERVAL_MS);
    }

    /** One read; the next is scheduled only after it answered, so reads never overlap. */
    async #tick(cycle) {
        this.#timer = null;
        if (cycle !== this.#cycle) {
            return;
        }
        let state = null;
        try {
            state = await this.#read();
        } catch {
            state = null;
        }
        if (cycle !== this.#cycle) {
            return;
        }
        if ((state !== null && extensionStateOf(state) !== 'pending') || this.#now() >= this.#deadline) {
            this.stop();

            return;
        }
        this.#schedule(cycle);
    }
}

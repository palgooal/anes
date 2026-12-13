/**
 * Pure decisions of the meeting page from the server's state (R2) and the server clock. No DOM and
 * no network here, so the rules are tested with Node's built-in runner (tests/js). The server
 * decides again on every request; these only choose what the page shows.
 */
import { CHANNEL_MESSAGES, LOST_TEXT, STATUS_TEXT, endMessage, errorMessage } from './messages.js';

/** Refusals after which joining again cannot help: the page shows the end state (D). */
const FINAL_REFUSALS = ['not_found', 'ended', 'switched_to_link', 'ineligible'];

/**
 * What the page shows before joining, from R2 (CONTRACTS 3.1).
 *
 * @param {object} state  the R2 body
 * @param {number} nowMs  server-clock milliseconds
 * @param {string|null} knownEnd  the confirmed end this page already showed for the meeting, or null
 * @returns {{view: 'channel'|'ended'|'lobby', message?: string, canJoin?: boolean, joinableAtMs?: number, deviceCheck?: boolean, chooseMode?: boolean}}
 */
export function lobbyView(state, nowMs, knownEnd = null) {
    // RTC07-F6-D01: past its effective end the channel resolves to none and R2 carries no meeting
    // (ANIS-RTC-005 §6.3). When this page already showed the meeting's confirmed end (the
    // countdown's, extensions included) and the server clock is past it, that none is the deadline
    // (FRONTEND §3: "انتهى وقت الجلسة"). Without that end (a page opened later), or before it (a
    // cancellation in time), none keeps its own message; link and other channels are untouched.
    const knownEndMs = Date.parse(knownEnd ?? '');
    if (state?.channel === 'none' && Number.isFinite(knownEndMs) && nowMs >= knownEndMs) {
        return { view: 'ended', message: endMessage('deadline') };
    }
    if (state?.channel !== 'rtc' || !state.meeting) {
        return { view: 'channel', message: CHANNEL_MESSAGES[state?.channel] ?? CHANNEL_MESSAGES.none };
    }
    const meeting = state.meeting;
    if (meeting.status === 'ended' || meeting.status === 'ending') {
        return { view: 'ended', message: endMessage(meeting.end_reason) };
    }
    const endsAtMs = Date.parse(meeting.effective_ends_at);
    if (Number.isFinite(endsAtMs) && nowMs >= endsAtMs) {
        return { view: 'ended', message: endMessage('deadline') };
    }
    const joinableAtMs = Date.parse(meeting.joinable_from);
    const deviceCheckMs = Date.parse(meeting.device_check_from);

    return {
        view: 'lobby',
        canJoin: Number.isFinite(joinableAtMs) && nowMs >= joinableAtMs,
        joinableAtMs,
        deviceCheck: !Number.isFinite(deviceCheckMs) || nowMs >= deviceCheckMs,
        // RTC-DEC-02: the beneficiary's choice counts at the first join of a meeting only; the
        // server applies that rule and R3 returns the mode in force.
        chooseMode: state.role === 'beneficiary',
    };
}

/**
 * What a refused request leads to: the end state, or a message with joining offered again.
 *
 * @param {string|undefined|null} code
 * @returns {{final: boolean, message: string}}
 */
export function refusalOutcome(code) {
    return { final: FINAL_REFUSALS.includes(code ?? ''), message: errorMessage(code) };
}

/**
 * What an R4 refusal leads to (CT-01-C04-A1 b; RTC07-F1-OPEN-03, owner decision F5 Q1-A). R4
 * answers not_found when the grant is no longer valid: the enforcer revokes the grant of a
 * connection that did not activate in time before it removes the connection, so the answer can
 * arrive while the connection still looks connected here. The page closes that connection and
 * treats it as lost, whatever its local state: R2 then decides between the end state and joining
 * again, which always takes a new grant through R3. Any other refusal stays a refusal.
 *
 * @param {string} code
 * @returns {'lost'|'refused'}
 */
export function activationRefusal(code) {
    return code === 'not_found' ? 'lost' : 'refused';
}

/** The media server's reason when another tab or device of the same person joined (F5 Q2-A). */
export const SECOND_TAB_REASON = 'DUPLICATE_IDENTITY';

/**
 * The text and the button of the "connection lost" view. Joining again is always the user's own
 * click: the page never rejoins by itself, so two tabs never take the meeting from each other.
 *
 * @param {string|undefined} reason  the disconnect reason name from room.js
 * @param {boolean} stateKnown  false when R2 could not be read: nothing is concluded about the meeting
 * @returns {{message: string, action: string}}
 */
export function lostView(reason, stateKnown) {
    if (reason === SECOND_TAB_REASON) {
        return { message: LOST_TEXT.second_tab, action: LOST_TEXT.second_tab_action };
    }
    if (!stateKnown) {
        return { message: LOST_TEXT.unknown, action: LOST_TEXT.retry_action };
    }

    return { message: STATUS_TEXT.lost, action: LOST_TEXT.rejoin_action };
}

/**
 * Wraps an async action so that a call made while it runs is ignored (resolves false): one join
 * or rejoin at a time. The guard is released when the action settles, success or failure.
 *
 * @template T
 * @param {(...args: any[]) => Promise<T>} action
 * @returns {((...args: any[]) => Promise<T|false>) & {running: () => boolean}}
 */
export function singleFlight(action) {
    let running = false;
    const run = async (...args) => {
        if (running) {
            return false;
        }
        running = true;
        try {
            return await action(...args);
        } finally {
            running = false;
        }
    };
    run.running = () => running;

    return run;
}

/**
 * After the media server closed the connection, what R2 says decides: the end state when the
 * meeting is over or no longer integrated, otherwise "connection lost" with joining again
 * (FRONTEND 3; a removal is not an end, RTC07-DEF-01).
 *
 * @param {object|null} state  the R2 body, or null when R2 could not be read
 * @param {number} nowMs
 * @param {string|null} knownEnd  the confirmed end the page showed (see lobbyView), or null
 * @returns {{view: 'ended'|'lost', message?: string}}
 */
export function afterDisconnect(state, nowMs, knownEnd = null) {
    if (state === null) {
        return { view: 'lost' };
    }
    const lobby = lobbyView(state, nowMs, knownEnd);

    return lobby.view === 'lobby' ? { view: 'lost' } : { view: 'ended', message: lobby.message };
}

/**
 * The media sources this page publishes, from R3's mode and R4's permissions.
 *
 * @param {string} mode  'video' or 'audio'
 * @param {{publish?: string[]}|undefined} permissions
 * @returns {{microphone: boolean, camera: boolean}}
 */
export function publishPlan(mode, permissions) {
    const allowed = Array.isArray(permissions?.publish) ? permissions.publish : [];

    return { microphone: allowed.includes('microphone'), camera: mode === 'video' && allowed.includes('camera') };
}

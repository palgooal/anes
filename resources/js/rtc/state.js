/**
 * Pure decisions of the meeting page from the server's state (R2) and the server clock. No DOM and
 * no network here, so the rules are tested with Node's built-in runner (tests/js). The server
 * decides again on every request; these only choose what the page shows.
 */
import { CHANNEL_MESSAGES, endMessage, errorMessage } from './messages.js';

/** Refusals after which joining again cannot help: the page shows the end state (D). */
const FINAL_REFUSALS = ['not_found', 'ended', 'switched_to_link', 'ineligible'];

/**
 * What the page shows before joining, from R2 (CONTRACTS 3.1).
 *
 * @param {object} state  the R2 body
 * @param {number} nowMs  server-clock milliseconds
 * @returns {{view: 'channel'|'ended'|'lobby', message?: string, canJoin?: boolean, joinableAtMs?: number, deviceCheck?: boolean, chooseMode?: boolean}}
 */
export function lobbyView(state, nowMs) {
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
 * What an R4 refusal leads to (CT-01-C04-A1 b). When the connection was already lost (the
 * enforcer removes a connection that did not activate in time and revokes its grant), R4 answers
 * not_found for that grant: the page treats it as a lost connection, where R2 decides between
 * the end state and joining again with a new grant. Any other refusal stays a refusal.
 *
 * @param {string} code
 * @param {boolean} connectionLost
 * @returns {'lost'|'refused'}
 */
export function activationRefusal(code, connectionLost) {
    return code === 'not_found' && connectionLost ? 'lost' : 'refused';
}

/**
 * After the media server closed the connection, what R2 says decides: the end state when the
 * meeting is over or no longer integrated, otherwise "connection lost" with joining again
 * (FRONTEND 3; a removal is not an end, RTC07-DEF-01).
 *
 * @param {object|null} state  the R2 body, or null when R2 could not be read
 * @param {number} nowMs
 * @returns {{view: 'ended'|'lost', message?: string}}
 */
export function afterDisconnect(state, nowMs) {
    if (state === null) {
        return { view: 'lost' };
    }
    const lobby = lobbyView(state, nowMs);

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

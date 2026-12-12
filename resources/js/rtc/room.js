/**
 * One participant's connection to the meeting (ANIS-RTC-005 8.1 to 8.4; CONTRACTS 5): join (R3),
 * admission exchange (R13), connect with the connect-only token, activation (R4), then publish
 * what the server granted. The order is the security order: nothing is published before R4, and
 * the media server enforces that whatever this page does (the token grants no publish, subscribe
 * or data). Secrets (the token, the exchange code, the nonce, the join id) live in private fields
 * or locals only: never in the DOM, the URL, storage or the console.
 */
import { DisconnectReason, LogLevel, Room, RoomEvent, Track, setLogLevel } from 'livekit-client';
import { isPresent, mediaErrorKind, speakerSelectable } from './devices.js';
import { newNonce, proofOf } from './proof.js';
import { activationRefusal, publishPlan } from './state.js';

setLogLevel(LogLevel.warn);

/** How long the page waits for the media server to apply R4's permissions. */
const PERMISSION_WAIT_MS = 5000;

/** One retry of R4 when the media server has not listed the connection yet (409 not_connected). */
const ACTIVATE_RETRY_MS = 800;

/**
 * @typedef {object} SessionEvents
 * @property {(status: string) => void} status
 * @property {(track: import('livekit-client').RemoteTrack) => void} remoteTrack
 * @property {(track: import('livekit-client').RemoteTrack) => void} remoteTrackGone
 * @property {(present: boolean, hasLeft: boolean) => void} remotePresence
 * @property {(muted: boolean) => void} remoteVideoMuted
 * @property {(track: import('livekit-client').LocalTrack|null) => void} localVideo
 * @property {(state: {microphone: boolean, camera: boolean, cameraAllowed: boolean}) => void} controls
 * @property {() => void} live
 * @property {() => void} reconnecting
 * @property {() => void} reconnected
 * @property {(reason: string) => void} disconnected
 * @property {(code: string) => void} refused
 * @property {() => void} mediaDenied
 * @property {() => void} metadataChanged
 * @property {() => void} devicesChanged
 * @property {(kind: string|undefined) => void} deviceError
 */

export class MeetingSession {
    #joinId = null;
    #activatedSid = null;
    #room = null;
    #leaving = false;
    #wanted = { microphone: true, camera: true };
    #plan = { microphone: false, camera: false };
    #mode = 'video';
    #wakeLock = null;

    /**
     * @param {import('./api.js').MeetingApi} api
     * @param {import('./clock.js').ServerClock} clock
     * @param {SessionEvents} events
     */
    constructor(api, clock, events) {
        this.api = api;
        this.clock = clock;
        this.events = events;
    }

    /**
     * R3, R13, connect, R4 and publish. Resolves false when a step was refused (already reported).
     *
     * @param {'video'|'audio'|null} mode  the beneficiary's choice; null for the provider
     * @param {{devices?: Partial<Record<'audioinput'|'videoinput'|'audiooutput', string>>, camera?: boolean}} [options]
     *   the devices chosen in the device check (F2), and camera false when the camera was refused
     * @returns {Promise<boolean>}
     */
    async join(mode, options = {}) {
        this.#leaving = false;
        if (options.camera === false) {
            this.#wanted.camera = false;
        }
        this.events.status('connecting');
        const nonce = newNonce();
        const joined = await this.api.join(mode, await proofOf(nonce));
        if (!joined.ok) {
            this.events.refused(joined.data.error ?? 'network');

            return false;
        }
        this.clock.sync(joined.data.server_time);
        const { ws_url: wsUrl, token, join_id: joinId, exchange } = joined.data;
        this.#mode = joined.data.mode === 'audio' ? 'audio' : 'video';
        this.#joinId = joinId;

        const admitted = await this.api.exchange(exchange?.url ?? '', { join_id: joinId, code: exchange?.code ?? '', proof: nonce });
        if (!admitted.ok) {
            this.#joinId = null;
            this.events.refused(admitted.data.error === 'expired' ? 'expired' : admitted.status === 0 ? 'network' : 'not_found');

            return false;
        }

        const room = new Room(roomOptions(options.devices ?? {}));
        this.#room = room;
        this.#listen(room);
        try {
            await room.connect(wsUrl, token, { autoSubscribe: true });
        } catch {
            this.#room = null;
            this.#joinId = null;
            this.events.refused('signal_failed');

            return false;
        }
        this.#presence(false);

        return this.#activate();
    }

    /** R6, then close the connection. */
    async leave() {
        this.#leaving = true;
        await this.api.leave();
        await this.#close();
    }

    /** @returns {Promise<void>} */
    async toggleMicrophone() {
        await this.#setSource('microphone', !this.#wanted.microphone);
    }

    /** @returns {Promise<void>} */
    async toggleCamera() {
        await this.#setSource('camera', !this.#wanted.camera);
    }

    /**
     * Switches a device during the call (FRONTEND 2.4). Muted stays muted and a camera turned off
     * stays off (the library keeps the track's state); a failure leaves the meeting running on the
     * previous device. Before R4 only the choice for later tracks changes: nothing is published.
     *
     * @param {'audioinput'|'videoinput'|'audiooutput'} kind
     * @param {string} deviceId
     * @returns {Promise<{ok: boolean, reason?: string}>}
     */
    async switchDevice(kind, deviceId) {
        const room = this.#room;
        if (room === null) {
            return { ok: false, reason: 'not_connected' };
        }
        if (kind === 'audiooutput' && !speakerSelectable()) {
            return { ok: false, reason: 'unsupported' };
        }
        try {
            const ok = await room.switchActiveDevice(kind, deviceId);

            return ok ? { ok: true } : { ok: false, reason: 'failed' };
        } catch (error) {
            return { ok: false, reason: mediaErrorKind(error) };
        } finally {
            this.#reportControls();
        }
    }

    /**
     * The devices in use now, by kind (undefined before a track or a choice exists).
     *
     * @returns {Partial<Record<'audioinput'|'videoinput'|'audiooutput', string>>}
     */
    activeDevices() {
        const room = this.#room;

        return room === null ? {} : Object.fromEntries(['audioinput', 'videoinput', 'audiooutput'].map((kind) => [kind, room.getActiveDevice(kind)]));
    }

    /**
     * After a device change: a device in use that is gone is replaced by the default (or the
     * first one left), so an unplugged microphone or camera does not end the call.
     *
     * @returns {Promise<string[]>} the kinds that were switched
     */
    async recoverMissingDevices() {
        const room = this.#room;
        if (room === null || !navigator.mediaDevices?.enumerateDevices) {
            return [];
        }
        const devices = await navigator.mediaDevices.enumerateDevices();
        const switched = [];
        for (const kind of ['audioinput', 'videoinput', 'audiooutput']) {
            const active = room.getActiveDevice(kind);
            if (isPresent(devices, kind, active) || (kind === 'audiooutput' && !speakerSelectable())) {
                continue;
            }
            const replacement = devices.find((device) => device.kind === kind && device.deviceId === 'default') ?? devices.find((device) => device.kind === kind);
            if (replacement !== undefined && (await this.switchDevice(kind, replacement.deviceId)).ok) {
                switched.push(kind);
            }
        }

        return switched;
    }

    /** Close without R6 (the page is ending or the server refused). */
    async close() {
        this.#leaving = true;
        await this.#close();
    }

    async #close() {
        const room = this.#room;
        this.#room = null;
        this.#joinId = null;
        this.#activatedSid = null;
        this.#releaseWakeLock();
        if (room !== null) {
            await room.disconnect();
        }
    }

    /**
     * R4 for the current connection, then wait for the media server's permissions and publish.
     *
     * @returns {Promise<boolean>}
     */
    async #activate() {
        const room = this.#room;
        if (room === null || this.#joinId === null) {
            return false;
        }
        this.events.status('activating');
        const sid = room.localParticipant.sid;
        let activated = await this.api.activate(this.#joinId, sid);
        if (!activated.ok && activated.data.error === 'not_connected') {
            await new Promise((resolve) => setTimeout(resolve, ACTIVATE_RETRY_MS));
            activated = await this.api.activate(this.#joinId, sid);
        }
        if (!activated.ok) {
            const code = activated.data.error ?? 'network';
            const replaced = this.#room !== room;
            if (activationRefusal(code) === 'lost') {
                // The grant is gone (RTC07-F1-OPEN-03): this connection is closed here even when it
                // still looks connected, and R2 decides what follows. The Disconnected handler has
                // reported it already when this connection was replaced or lost meanwhile.
                if (!replaced) {
                    await this.close();
                    this.events.disconnected('NOT_ACTIVATED');
                }

                return false;
            }
            await this.close();
            this.events.refused(code);

            return false;
        }
        this.clock.sync(activated.data.server_time);
        this.#activatedSid = sid;
        this.#plan = publishPlan(this.#mode, activated.data.permissions);
        await this.#permissionsApplied(room);
        await this.#publishWanted();
        this.#requestWakeLock();
        this.events.live();

        return true;
    }

    /** @param {Room} room */
    #permissionsApplied(room) {
        if (room.localParticipant.permissions?.canPublish) {
            return Promise.resolve();
        }

        return new Promise((resolve) => {
            const done = () => {
                clearTimeout(timer);
                room.off(RoomEvent.ParticipantPermissionsChanged, check);
                resolve();
            };
            const check = () => {
                if (room.localParticipant.permissions?.canPublish) {
                    done();
                }
            };
            const timer = setTimeout(done, PERMISSION_WAIT_MS);
            room.on(RoomEvent.ParticipantPermissionsChanged, check);
        });
    }

    async #publishWanted() {
        await this.#setSource('microphone', this.#wanted.microphone);
        await this.#setSource('camera', this.#wanted.camera && this.#plan.camera);
    }

    /**
     * @param {'microphone'|'camera'} source
     * @param {boolean} enabled
     */
    async #setSource(source, enabled) {
        const room = this.#room;
        if (room === null || this.#activatedSid === null) {
            return;
        }
        if (enabled && !this.#plan[source]) {
            return;
        }
        this.#wanted[source] = enabled;
        try {
            if (source === 'microphone') {
                await room.localParticipant.setMicrophoneEnabled(enabled);
            } else {
                await room.localParticipant.setCameraEnabled(enabled);
            }
        } catch (error) {
            this.#wanted[source] = false;
            if (error?.name === 'NotAllowedError' || error?.name === 'SecurityError') {
                this.events.mediaDenied();
            }
        }
        this.#reportControls();
    }

    #reportControls() {
        const participant = this.#room?.localParticipant;
        this.events.controls({
            microphone: participant?.isMicrophoneEnabled ?? false,
            camera: participant?.isCameraEnabled ?? false,
            cameraAllowed: this.#plan.camera,
        });
    }

    /** @param {Room} room */
    #listen(room) {
        room.on(RoomEvent.TrackSubscribed, (track) => this.events.remoteTrack(track))
            .on(RoomEvent.TrackUnsubscribed, (track) => this.events.remoteTrackGone(track))
            .on(RoomEvent.TrackMuted, (publication, participant) => {
                if (!participant.isLocal && publication.source === Track.Source.Camera) {
                    this.events.remoteVideoMuted(true);
                }
            })
            .on(RoomEvent.TrackUnmuted, (publication, participant) => {
                if (!participant.isLocal && publication.source === Track.Source.Camera) {
                    this.events.remoteVideoMuted(false);
                }
            })
            .on(RoomEvent.ParticipantConnected, () => this.#presence(false))
            .on(RoomEvent.ParticipantDisconnected, () => this.#presence(true))
            .on(RoomEvent.LocalTrackPublished, (publication) => {
                if (publication.source === Track.Source.Camera) {
                    this.events.localVideo(publication.track ?? null);
                }
                this.#reportControls();
            })
            .on(RoomEvent.LocalTrackUnpublished, (publication) => {
                if (publication.source === Track.Source.Camera) {
                    this.events.localVideo(null);
                }
                this.#reportControls();
            })
            .on(RoomEvent.RoomMetadataChanged, () => this.events.metadataChanged())
            .on(RoomEvent.MediaDevicesChanged, () => this.events.devicesChanged())
            .on(RoomEvent.MediaDevicesError, (_error, kind) => this.events.deviceError(kind))
            .on(RoomEvent.Reconnecting, () => this.events.reconnecting())
            .on(RoomEvent.Reconnected, () => this.#reconnected(room))
            .on(RoomEvent.Disconnected, (reason) => {
                if (this.#room !== room) {
                    return;
                }
                this.#room = null;
                this.#activatedSid = null;
                this.#releaseWakeLock();
                if (!this.#leaving) {
                    this.events.disconnected(DisconnectReason[reason] ?? 'UNKNOWN_REASON');
                }
            });
    }

    /**
     * After a resumed connection nothing changes. After a full reconnection the media server gives
     * the connection a new id and no media permission, so R4 runs again for it (ANIS-RTC-005 8.4;
     * RTC07-DEF-01 keeps it in the room meanwhile).
     *
     * @param {Room} room
     */
    async #reconnected(room) {
        if (this.#room !== room) {
            return;
        }
        const sameConnection = room.localParticipant.sid === this.#activatedSid && room.localParticipant.permissions?.canPublish;
        if (!sameConnection && !(await this.#activate())) {
            return;
        }
        this.#presence(false);
        this.events.reconnected();
    }

    /** @param {boolean} hasLeft */
    #presence(hasLeft) {
        const present = (this.#room?.remoteParticipants.size ?? 0) > 0;
        this.events.remotePresence(present, hasLeft && !present);
    }

    #requestWakeLock() {
        if (this.#wakeLock !== null || !('wakeLock' in navigator)) {
            return;
        }
        navigator.wakeLock.request('screen').then((lock) => {
            this.#wakeLock = lock;
            lock.addEventListener('release', () => {
                this.#wakeLock = null;
            });
        }).catch(() => {});
    }

    #releaseWakeLock() {
        this.#wakeLock?.release().catch(() => {});
        this.#wakeLock = null;
    }

    /** The page became visible again: a wake lock is released by the browser when it is hidden. */
    resumeWakeLock() {
        if (this.#activatedSid !== null) {
            this.#requestWakeLock();
        }
    }
}

/**
 * The room's options with the devices chosen in the device check. The ids are preferences, not
 * exact constraints, so a device unplugged since then falls back to the default.
 *
 * @param {Partial<Record<'audioinput'|'videoinput'|'audiooutput', string>>} devices
 * @returns {import('livekit-client').RoomOptions}
 */
export function roomOptions(devices) {
    const options = { adaptiveStream: true, dynacast: true, disconnectOnPageLeave: true };
    if (devices.audioinput) {
        options.audioCaptureDefaults = { deviceId: devices.audioinput };
    }
    if (devices.videoinput) {
        options.videoCaptureDefaults = { deviceId: devices.videoinput };
    }
    if (devices.audiooutput && speakerSelectable()) {
        options.audioOutput = { deviceId: devices.audiooutput };
    }

    return options;
}
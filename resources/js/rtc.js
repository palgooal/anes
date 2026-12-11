/**
 * The meeting page (R1; ANIS-RTC-005-FRONTEND 2.3 and 3; RTC-07 F1): states A (lobby), B (call),
 * C (reconnecting) and D (ended, unavailable or left). It reads R2 for every decision and shows
 * what the server says; the connection itself is MeetingSession (./rtc/room.js). Server text is
 * shown with textContent only.
 */
import { MeetingApi } from './rtc/api.js';
import { ServerClock } from './rtc/clock.js';
import { STATUS_TEXT, errorMessage, remoteAbsentText } from './rtc/messages.js';
import { MeetingSession } from './rtc/room.js';
import { afterDisconnect, lobbyView, refusalOutcome } from './rtc/state.js';

/** R2 is read again this often while waiting in the lobby. */
const LOBBY_POLL_MS = 15000;

const root = document.querySelector('[data-rtc-meeting]');
if (root !== null) {
    startMeetingPage(root);
}

/** @param {HTMLElement} root */
function startMeetingPage(root) {
    const role = root.dataset.role === 'provider' ? 'provider' : 'beneficiary';
    const $ = (selector) => root.querySelector(selector);
    const panels = {
        lobby: $('[data-panel="lobby"]'),
        stage: $('[data-panel="stage"]'),
        reconnecting: $('[data-panel="reconnecting"]'),
        ended: $('[data-panel="ended"]'),
    };
    const status = $('[data-status]');
    const joinButton = $('[data-join]');
    const lobbyNote = $('[data-lobby-note]');
    const preview = $('[data-preview]');
    const remoteVideo = $('[data-remote-video]');
    const remotePlaceholder = $('[data-remote-placeholder]');
    const localVideo = $('[data-local-video]');
    const audioSink = $('[data-audio]');
    const toggles = { microphone: $('[data-toggle="microphone"]'), camera: $('[data-toggle="camera"]') };
    const leaveDialog = $('[data-leave-dialog]');
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const clock = new ServerClock();
    clock.sync(root.dataset.serverTime);
    const api = new MeetingApi({
        state: root.dataset.stateUrl,
        join: root.dataset.joinUrl,
        leave: root.dataset.leaveUrl,
        activate: root.dataset.activateUrl,
    }, csrf);

    let lobbyTimer = null;
    let previewStream = null;
    let remoteMuted = false;
    let remoteVideoAttached = false;
    /** @type {Map<object, HTMLMediaElement>} the audio element made for each remote track */
    const audioElements = new Map();
    /** Removes audio elements left without a stream (detached by the library). */
    const pruneAudio = () => {
        [...audioSink.children].forEach((element) => {
            if (!element.srcObject) {
                element.remove();
            }
        });
        audioElements.forEach((element, track) => {
            if (!element.isConnected) {
                audioElements.delete(track);
            }
        });
    };

    const session = new MeetingSession(api, clock, {
        status: (key) => setStatus(STATUS_TEXT[key] ?? ''),
        remoteTrack: (track) => {
            if (track.kind === 'video') {
                track.attach(remoteVideo);
                remoteVideoAttached = true;
                remoteMuted = false;
                showRemote();
            } else {
                pruneAudio();
                const element = track.attach();
                audioElements.set(track, element);
                audioSink.append(element);
            }
        },
        remoteTrackGone: (track) => {
            track.detach().forEach((element) => {
                if (element !== remoteVideo) {
                    element.remove();
                }
            });
            // The library may detach a track itself before this event (a full reconnection): the
            // element it was attached to is removed here, and any other emptied one is pruned.
            audioElements.get(track)?.remove();
            audioElements.delete(track);
            pruneAudio();
            if (track.kind === 'video') {
                remoteVideoAttached = false;
                showRemote();
            }
        },
        remotePresence: (present, hasLeft) => {
            remotePlaceholder.textContent = present ? 'الطرف الآخر في الجلسة، والصورة غير مفعّلة.' : remoteAbsentText(role, hasLeft);
            showRemote();
        },
        remoteVideoMuted: (muted) => {
            remoteMuted = muted;
            showRemote();
        },
        localVideo: (track) => {
            if (track === null) {
                localVideo.hidden = true;
            } else {
                track.attach(localVideo);
                localVideo.hidden = false;
            }
        },
        controls: (state) => {
            for (const source of ['microphone', 'camera']) {
                toggles[source].disabled = source === 'camera' && !state.cameraAllowed;
                toggles[source].setAttribute('aria-pressed', String(state[source]));
            }
            toggles.camera.hidden = !state.cameraAllowed;
        },
        live: () => {
            show('stage');
            panels.reconnecting.hidden = true;
            setStatus(STATUS_TEXT.live);
        },
        reconnecting: () => showReconnecting(false),
        reconnected: async () => {
            panels.reconnecting.hidden = true;
            setStatus(STATUS_TEXT.live);
            await readState();
        },
        disconnected: async () => {
            const state = await readState();
            const outcome = afterDisconnect(state, clock.now());
            if (outcome.view === 'ended') {
                showEnded(outcome.message, false);
            } else {
                showReconnecting(true);
            }
        },
        refused: (code) => {
            const outcome = refusalOutcome(code);
            if (outcome.final) {
                showEnded(outcome.message, false);
            } else if (!panels.stage.hidden) {
                showReconnecting(true, outcome.message);
            } else {
                show('lobby');
                joinButton.disabled = false;
                setStatus(outcome.message);
            }
        },
        mediaDenied: () => setStatus(STATUS_TEXT.permission_denied),
        metadataChanged: () => readState(),
    });

    function setStatus(text) {
        status.textContent = text;
    }

    function show(name) {
        for (const [key, panel] of Object.entries(panels)) {
            if (key !== 'reconnecting') {
                panel.hidden = key !== name;
            }
        }
    }

    function showRemote() {
        const hasVideo = remoteVideoAttached && !remoteMuted;
        remoteVideo.hidden = !hasVideo;
        remotePlaceholder.hidden = hasVideo;
    }

    /**
     * @param {boolean} lost  true when the client gave up: joining again is offered
     * @param {string} [message]
     */
    function showReconnecting(lost, message) {
        show('stage');
        panels.reconnecting.hidden = false;
        panels.reconnecting.querySelector('[data-reconnecting-spinner]').hidden = lost;
        panels.reconnecting.querySelector('[data-rejoin]').hidden = !lost;
        panels.reconnecting.querySelector('[data-reconnecting-text]').textContent = message ?? (lost ? STATUS_TEXT.lost : STATUS_TEXT.reconnecting);
        setStatus(lost ? STATUS_TEXT.lost : STATUS_TEXT.reconnecting);
        for (const toggle of Object.values(toggles)) {
            toggle.disabled = true;
        }
    }

    /**
     * @param {string} message
     * @param {boolean} canReturn  after leaving, before the end
     */
    function showEnded(message, canReturn) {
        stopLobbyPolling();
        stopPreview();
        show('ended');
        panels.reconnecting.hidden = true;
        panels.ended.querySelector('[data-ended-message]').textContent = message;
        panels.ended.querySelector('[data-rejoin]').hidden = !canReturn;
        setStatus(message);
    }

    /** R2, applied to the clock. Null when it could not be read. */
    async function readState() {
        const result = await api.state();
        if (!result.ok) {
            return null;
        }
        clock.sync(result.data.server_time);

        return result.data;
    }

    async function refreshLobby() {
        const state = await readState();
        if (state === null) {
            setStatus(errorMessage('network'));

            return;
        }
        const view = lobbyView(state, clock.now());
        if (view.view !== 'lobby') {
            showEnded(view.message, false);

            return;
        }
        show('lobby');
        joinButton.disabled = !view.canJoin;
        lobbyNote.textContent = view.canJoin ? '' : 'يُتاح الدخول عند بدء الموعد.';
        setStatus(view.canJoin ? STATUS_TEXT.ready : STATUS_TEXT.waiting);
        $('[data-mode]')?.toggleAttribute('hidden', !view.chooseMode);
    }

    function startLobbyPolling() {
        stopLobbyPolling();
        lobbyTimer = setInterval(refreshLobby, LOBBY_POLL_MS);
    }

    function stopLobbyPolling() {
        if (lobbyTimer !== null) {
            clearInterval(lobbyTimer);
            lobbyTimer = null;
        }
    }

    function stopPreview() {
        previewStream?.getTracks().forEach((track) => track.stop());
        previewStream = null;
        preview.srcObject = null;
        preview.classList.add('hidden');
    }

    function chosenMode() {
        if (role !== 'beneficiary') {
            return null;
        }

        return root.querySelector('input[name="mode"]:checked')?.value === 'audio' ? 'audio' : 'video';
    }

    async function join() {
        joinButton.disabled = true;
        stopLobbyPolling();
        stopPreview();
        await session.join(chosenMode());
    }

    $('[data-preview-start]').addEventListener('click', async () => {
        stopPreview();
        try {
            previewStream = await navigator.mediaDevices.getUserMedia({ audio: true, video: chosenMode() !== 'audio' });
            preview.srcObject = previewStream;
            preview.classList.toggle('hidden', chosenMode() === 'audio');
            setStatus('الكاميرا والميكروفون جاهزان.');
        } catch {
            setStatus(STATUS_TEXT.permission_denied);
        }
    });
    joinButton.addEventListener('click', join);
    root.querySelectorAll('[data-rejoin]').forEach((button) => button.addEventListener('click', async () => {
        panels.reconnecting.hidden = true;
        await session.close();
        await join();
    }));
    toggles.microphone.addEventListener('click', () => session.toggleMicrophone());
    toggles.camera.addEventListener('click', () => session.toggleCamera());
    $('[data-leave]').addEventListener('click', () => leaveDialog.showModal());
    $('[data-leave-cancel]').addEventListener('click', () => leaveDialog.close());
    $('[data-leave-confirm]').addEventListener('click', async () => {
        leaveDialog.close();
        await session.leave();
        const state = await readState();
        const view = state === null ? { view: 'lobby' } : lobbyView(state, clock.now());
        showEnded(view.view === 'lobby' ? STATUS_TEXT.left : view.message, view.view === 'lobby');
    });
    document.addEventListener('visibilitychange', () => {
        if (document.visibilityState === 'visible') {
            session.resumeWakeLock();
        }
    });

    if (!window.isSecureContext || !navigator.mediaDevices?.getUserMedia || typeof RTCPeerConnection === 'undefined') {
        showEnded(errorMessage(window.isSecureContext ? 'unsupported' : 'insecure'), false);

        return;
    }
    refreshLobby().then(startLobbyPolling);
}

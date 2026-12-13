/**
 * The meeting page (R1; ANIS-RTC-005-FRONTEND 2.3 and 3; RTC-07 F1): states A (lobby), B (call),
 * C (reconnecting) and D (ended, unavailable or left), with the countdown and the extension in B
 * (F3). It reads R2 for every decision and shows
 * what the server says; the connection itself is MeetingSession (./rtc/room.js). Server text is
 * shown with textContent only.
 */
import { MeetingApi } from './rtc/api.js';
import { DeviceCheck, browserFamily, mediaErrorKind, pickDevice, pickerOptions, playTestTone, readChoices, rejoinDevices, saveChoice, speakerSelectable } from './rtc/devices.js';
import { ServerClock } from './rtc/clock.js';
import { LatestOnly, PendingFollower, announcementFor, clockTime, confirmedEndOf, extensionInForce, extensionNotice, extensionOffered, extensionOutcome, extensionStateOf, formatRemaining, minutesText, remainingMs, stageOf } from './rtc/countdown.js';
import { COUNTDOWN_TEXT, DEVICE_TEXT, EXTENSION_TEXT, LOST_TEXT, STATUS_TEXT, errorMessage, extendedText, extensionMessage, extensionNoticeText, permissionHelp, remoteAbsentText } from './rtc/messages.js';
import { MeetingSession } from './rtc/room.js';
import { afterDisconnect, lobbyView, lostView, refusalOutcome, singleFlight } from './rtc/state.js';

/** R2 is read again this often while waiting in the lobby. */
const LOBBY_POLL_MS = 15000;

/** The countdown is redrawn this often; each tick reads the server clock afresh, so nothing drifts. */
const TICK_MS = 1000;

/** The picker name shown for a device whose label the browser withholds (before permission). */
const DEVICE_NAMES = { audioinput: 'الميكروفون', videoinput: 'الكاميرا', audiooutput: 'السماعة' };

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
    const permissionHelpBox = $('[data-permission-help]');
    const deviceArea = $('[data-device-check]');
    const levelMeter = $('[data-level]');
    const devicesButton = $('[data-devices]');
    const devicesDialog = $('[data-devices-dialog]');
    const devicesStatus = $('[data-devices-status]');
    const countdown = $('[data-countdown]');
    const countdownLabel = $('[data-countdown-label]');
    const countdownTime = $('[data-countdown-time] bdi');
    const announcer = $('[data-announce]');
    const extendButton = $('[data-extend]');
    const extendDialog = $('[data-extend-dialog]');
    const extendStatus = $('[data-extend-status]');
    const extendConfirm = $('[data-extend-confirm]');
    const banner = $('[data-extension-banner]');
    const timeZone = root.dataset.timeZone ?? '';
    const lobbyPickers = Object.fromEntries([...root.querySelectorAll('[data-picker]')].map((select) => [select.dataset.picker, select]));
    const callPickers = Object.fromEntries([...root.querySelectorAll('[data-call-picker]')].map((select) => [select.dataset.callPicker, select]));
    const canPickSpeaker = speakerSelectable();
    const storage = (() => {
        try {
            return window.localStorage;
        } catch {
            return null;
        }
    })();
    const csrf = document.querySelector('meta[name="csrf-token"]')?.content ?? '';

    const clock = new ServerClock();
    clock.sync(root.dataset.serverTime);
    const api = new MeetingApi({
        state: root.dataset.stateUrl,
        join: root.dataset.joinUrl,
        leave: root.dataset.leaveUrl,
        activate: root.dataset.activateUrl,
        extend: root.dataset.extendUrl,
    }, csrf);

    let lobbyTimer = null;
    /** The countdown's interval while in the call (F3); released on the end and on leaving. */
    let countdownTimer = null;
    /** The last R2 read in the call: the only source of the end, the extension and the notice. */
    let callState = null;
    /** The end the countdown shows: confirmed server state only (RTC07-F3-OBS-01). */
    let confirmedEnd = null;
    /** R2 answers in the call are applied newest first only: a late one never replaces a newer state. */
    const callReads = new LatestOnly();
    /** Follows a pending extension until R2 says confirmed or reverted (at most 15 s a cycle). */
    const pendingFollower = new PendingFollower(async () => {
        await refreshCall();

        return callState;
    });
    /** The countdown stage of the previous tick, so each warning is announced once. */
    let lastStage = null;
    /** extended_seconds of the notice already shown to the beneficiary. */
    let noticedSeconds = null;
    /** Connected and activated: the extension is offered only then. */
    let inCall = false;
    /** An R5 request is on its way: no second one is sent. */
    let extending = false;
    /** The request being made, kept for a retry with the same request_id (CONTRACTS 3.4). */
    let extensionRequest = null;
    const deviceCheck = new DeviceCheck((level) => {
        levelMeter.value = level;
    });
    /** The camera was refused or missing in the device check: join without publishing it. */
    let cameraRefused = false;
    /** The devices switched to during the call (F5): joining again starts with them. */
    const callChoices = {};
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
            devicesButton.disabled = false;
        },
        live: () => {
            show('stage');
            panels.reconnecting.hidden = true;
            setStatus(STATUS_TEXT.live);
            inCall = true;
            startCountdown();
            refreshCall();
        },
        reconnecting: () => showReconnecting(false),
        reconnected: async () => {
            panels.reconnecting.hidden = true;
            setStatus(STATUS_TEXT.live);
            inCall = true;
            await refreshCall();
        },
        // R2 decides: the end state, or "connection lost" with joining again as the user's own click.
        // When R2 cannot be read, nothing is concluded and trying again is offered (F5).
        disconnected: async (reason) => {
            const state = await readState();
            const outcome = afterDisconnect(state, clock.now(), confirmedEnd);
            if (outcome.view === 'ended') {
                showEnded(outcome.message, false);
            } else {
                const view = lostView(reason, state !== null);
                showReconnecting(true, view.message, view.action);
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
        // R5 rewrote the deadline record: both pages read R2, so the new end and the notice come from server state (CONTRACTS 3.4).
        metadataChanged: () => refreshCall(),
        devicesChanged: async () => {
            const switched = await session.recoverMissingDevices();
            if (switched.length > 0) {
                setStatus(DEVICE_TEXT.recovered);
            }
            if (devicesDialog.open) {
                await fillCallPickers();
            }
        },
        deviceError: () => setStatus(DEVICE_TEXT.device_error),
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
     * @param {string} [action]  the text of the joining-again button
     */
    function showReconnecting(lost, message, action) {
        show('stage');
        panels.reconnecting.hidden = false;
        panels.reconnecting.querySelector('[data-reconnecting-spinner]').hidden = lost;
        const rejoinButton = panels.reconnecting.querySelector('[data-rejoin]');
        rejoinButton.hidden = !lost;
        rejoinButton.textContent = action ?? LOST_TEXT.rejoin_action;
        panels.reconnecting.querySelector('[data-reconnecting-text]').textContent = message ?? (lost ? STATUS_TEXT.lost : STATUS_TEXT.reconnecting);
        setStatus(lost ? (message ?? STATUS_TEXT.lost) : STATUS_TEXT.reconnecting);
        for (const toggle of Object.values(toggles)) {
            toggle.disabled = true;
        }
        devicesButton.disabled = true;
        closeDevicesDialog();
        inCall = false;
        showExtendOption();
    }

    /**
     * @param {string} message
     * @param {boolean} canReturn  after leaving, before the end
     */
    function showEnded(message, canReturn) {
        stopLobbyPolling();
        stopCountdown();
        pendingFollower.stop();
        inCall = false;
        extensionRequest = null;
        showExtendOption();
        if (extendDialog?.open) {
            extendDialog.close();
        }
        if (banner !== null) {
            banner.hidden = true;
        }
        stopPreview();
        closeDevicesDialog();
        devicesButton.disabled = true;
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

    /** R2 in the call: the end, the extension offer and the notice follow it. */
    async function refreshCall() {
        const ticket = callReads.begin();
        const state = await readState();
        if (state !== null && callReads.accept(ticket)) {
            applyCallState(state);
        }
    }

    /** @param {object} state  an R2 body */
    function applyCallState(state) {
        callState = state;
        confirmedEnd = confirmedEndOf(state, confirmedEnd);
        tick();
        const pending = extensionStateOf(state) === 'pending';
        const notice = extensionNotice(noticedSeconds, state);
        if (notice !== null && banner !== null) {
            noticedSeconds = state.meeting.extended_seconds;
            banner.querySelector('[data-extension-banner-text]').textContent = extensionNoticeText(minutesText(notice.minutes), clockTime(notice.endsAt, timeZone));
            banner.hidden = false;
        } else if (banner !== null && !pending && !extensionInForce(state)) {
            banner.hidden = true;
        }
        if (pending && inCall) {
            pendingFollower.follow();
        }
    }

    function startCountdown() {
        stopCountdown();
        lastStage = null;
        tick();
        countdownTimer = setInterval(tick, TICK_MS);
    }

    function stopCountdown() {
        if (countdownTimer !== null) {
            clearInterval(countdownTimer);
            countdownTimer = null;
        }
    }

    /** One redraw: the time left by the server clock, the stage with its text, and the extension option. */
    function tick() {
        const left = remainingMs(confirmedEnd, clock.now());
        const stage = stageOf(left);
        countdownTime.textContent = formatRemaining(left);
        countdownLabel.textContent = COUNTDOWN_TEXT[stage];
        countdown.dataset.stage = stage;
        const announcement = left === null ? null : announcementFor(lastStage, stage);
        if (announcement !== null) {
            announcer.textContent = COUNTDOWN_TEXT[`announce_${announcement}`];
        }
        if (left !== null) {
            lastStage = stage;
        }
        showExtendOption();
    }

    /** The provider's option: offered by the server clock and R2, closed at the final two seconds. */
    function showExtendOption() {
        if (extendButton === null) {
            return;
        }
        const offered = inCall && extensionOffered(callState, clock.now());
        extendButton.hidden = !offered;
        if (!offered && !extending && extendDialog.open) {
            extendDialog.close();
        }
    }

    function chosenMinutes() {
        const checked = extendDialog.querySelector('[data-extend-minutes]:checked');

        return checked === null ? null : Number(checked.value);
    }

    /** R5: one request at a time; a retry of the same choice keeps its request_id. */
    async function requestExtension() {
        if (extending) {
            return;
        }
        const minutes = chosenMinutes();
        if (minutes === null) {
            extendStatus.textContent = EXTENSION_TEXT.choose;

            return;
        }
        if (extensionRequest === null || extensionRequest.minutes !== minutes) {
            extensionRequest = { minutes, requestId: crypto.randomUUID() };
        }
        extending = true;
        extendConfirm.disabled = true;
        extendStatus.textContent = EXTENSION_TEXT.pending;
        const result = await api.extend(extensionRequest.minutes, extensionRequest.requestId);
        extending = false;
        extendConfirm.disabled = false;
        if (typeof result.data?.server_time === 'string') {
            clock.sync(result.data.server_time);
        }
        const { outcome, code } = extensionOutcome(result);
        if (outcome === 'retry') {
            extendStatus.textContent = code === 'throttled' ? errorMessage('throttled') : EXTENSION_TEXT.retry;

            return;
        }
        extensionRequest = null;
        if (outcome === 'confirmed') {
            const text = extendedText(clockTime(result.data.effective_ends_at, timeZone));
            // R5 confirmed it: the countdown moves now, any R2 read started before is stale, and R2 then refreshes everything else.
            callReads.supersede();
            pendingFollower.stop();
            confirmedEnd = result.data.effective_ends_at;
            callState = callState === null ? null : { ...callState, meeting: { ...callState.meeting, effective_ends_at: result.data.effective_ends_at, extended_seconds: result.data.extended_seconds, extension_state: 'confirmed' } };
            extendDialog.close();
            setStatus(text);
            announcer.textContent = text;
        } else {
            extendStatus.textContent = extensionMessage(code);
        }
        await refreshCall();
    }

    async function refreshLobby() {
        const state = await readState();
        if (state === null) {
            setStatus(errorMessage('network'));

            return;
        }
        const view = lobbyView(state, clock.now(), confirmedEnd);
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

    /** Releases the preview camera and microphone and the meter's audio context. */
    function stopPreview() {
        deviceCheck.stop();
        preview.srcObject = null;
        preview.classList.add('hidden');
    }

    /** The device list, or none when the browser refuses to list them. */
    async function listDevices() {
        try {
            return await navigator.mediaDevices.enumerateDevices();
        } catch {
            return [];
        }
    }

    /**
     * Fills one picker. Labels are shown with textContent; an empty list leaves the browser's
     * default as the only choice.
     *
     * @param {HTMLSelectElement} select
     * @param {MediaDeviceInfo[]} devices
     * @param {string} selected
     */
    function fillPicker(select, devices, selected) {
        const kind = select.dataset.picker ?? select.dataset.callPicker;
        const options = pickerOptions(devices, kind, DEVICE_NAMES[kind]);
        select.replaceChildren(...(options.length > 0 ? options : [{ id: '', label: 'الجهاز الافتراضي' }]).map(({ id, label }) => {
            const option = document.createElement('option');
            option.value = id;
            option.textContent = label;

            return option;
        }));
        if (options.some((option) => option.id === selected)) {
            select.value = selected;
        }
    }

    /**
     * Shows the speaker picker only where the browser can use it (F2-D2), with a note otherwise.
     *
     * @param {Record<string, HTMLSelectElement>} pickers
     * @param {HTMLElement} note
     */
    function showSpeakerChoice(pickers, note) {
        pickers.audiooutput?.closest('label')?.toggleAttribute('hidden', !canPickSpeaker);
        note.hidden = canPickSpeaker;
    }

    /** The lobby pickers, on the devices the preview really opened or the saved choice. */
    async function fillLobbyPickers() {
        const devices = await listDevices();
        const saved = readChoices(storage);
        const opened = deviceCheck.openedIds();
        for (const [kind, select] of Object.entries(lobbyPickers)) {
            fillPicker(select, devices, opened[kind] || pickDevice(devices, kind, saved[kind]));
        }
        showSpeakerChoice(lobbyPickers, $('[data-speaker-note]'));
    }

    /** The in-call pickers, on the devices in use. */
    async function fillCallPickers() {
        const devices = await listDevices();
        const saved = readChoices(storage);
        const active = session.activeDevices();
        for (const [kind, select] of Object.entries(callPickers)) {
            fillPicker(select, devices, active[kind] ?? pickDevice(devices, kind, saved[kind]));
        }
        showSpeakerChoice(callPickers, $('[data-call-speaker-note]'));
    }

    function closeDevicesDialog() {
        if (devicesDialog.open) {
            devicesDialog.close();
        }
    }

    /** The devices the call starts with: ids only. */
    function chosenDevices() {
        if (deviceArea.hidden) {
            return readChoices(storage);
        }

        return Object.fromEntries(Object.entries(lobbyPickers)
            .filter(([kind]) => kind !== 'audiooutput' || canPickSpeaker)
            .map(([kind, select]) => [kind, select.value]));
    }

    /** @param {string} text  empty to hide the help */
    function showPermissionHelp(text) {
        permissionHelpBox.textContent = text;
        permissionHelpBox.hidden = text === '';
    }

    /** The device check: started by the user only, never on page load, with the chosen devices. */
    async function startDeviceCheck() {
        showPermissionHelp('');
        const video = chosenMode() !== 'audio';
        preview.srcObject = null;
        if (deviceArea.hidden) {
            // The saved choice, when its device is still present (ids are listed once permission was given before).
            await fillLobbyPickers();
        }
        try {
            const result = await deviceCheck.start({ audioinput: lobbyPickers.audioinput.value, videoinput: lobbyPickers.videoinput.value, video });
            cameraRefused = video && !result.video;
            preview.srcObject = deviceCheck.stream;
            preview.classList.toggle('hidden', !result.video);
            deviceArea.hidden = false;
            await fillLobbyPickers();
            if (result.cameraError !== null) {
                showPermissionHelp(result.cameraError === 'denied' ? permissionHelp(browserFamily(navigator.userAgent), true) : DEVICE_TEXT.camera_refused);
            }
            setStatus(result.video ? DEVICE_TEXT.ready : DEVICE_TEXT.ready_audio);
        } catch (error) {
            stopPreview();
            const kind = mediaErrorKind(error);
            showPermissionHelp(kind === 'denied' ? permissionHelp(browserFamily(navigator.userAgent), false) : DEVICE_TEXT[kind]);
            setStatus(kind === 'denied' ? STATUS_TEXT.permission_denied : DEVICE_TEXT[kind]);
        }
    }

    function chosenMode() {
        if (role !== 'beneficiary') {
            return null;
        }

        return root.querySelector('input[name="mode"]:checked')?.value === 'audio' ? 'audio' : 'video';
    }

    /**
     * One join at a time (F5): a click while a join or a rejoin runs does nothing, so no second R3
     * and no second grant. The guard is released when the attempt ends, success or failure.
     *
     * @param {Record<string, string>} [devices]  the devices to start with; the device check's by default
     */
    const join = singleFlight(async (devices) => {
        joinButton.disabled = true;
        stopLobbyPolling();
        const startWith = devices ?? chosenDevices();
        stopPreview();
        await session.join(chosenMode(), { devices: startWith, camera: !cameraRefused });
    });

    /** The devices joining again starts with: the call's last choice, else the device check's, if still present. */
    async function devicesForRejoin() {
        const present = await navigator.mediaDevices.enumerateDevices().catch(() => []);

        return rejoinDevices({ ...chosenDevices(), ...callChoices }, present);
    }

    /** Joining again from the lost or ended view, by the user's click only: the old connection is closed, then R3. */
    async function rejoin() {
        if (join.running()) {
            return;
        }
        const buttons = root.querySelectorAll('[data-rejoin]');
        buttons.forEach((button) => {
            button.disabled = true;
        });
        try {
            panels.reconnecting.hidden = true;
            await session.close();
            await join(await devicesForRejoin());
        } finally {
            buttons.forEach((button) => {
                button.disabled = false;
            });
        }
    }

    $('[data-preview-start]').addEventListener('click', startDeviceCheck);
    for (const [kind, select] of Object.entries(lobbyPickers)) {
        select.addEventListener('change', async () => {
            saveChoice(storage, kind, select.value);
            if (kind !== 'audiooutput' && deviceCheck.stream !== null) {
                await startDeviceCheck();
            }
        });
    }
    root.querySelectorAll('input[name="mode"]').forEach((radio) => radio.addEventListener('change', () => {
        if (deviceCheck.stream !== null) {
            startDeviceCheck();
        }
    }));
    $('[data-test-tone]').addEventListener('click', async (event) => {
        const button = event.currentTarget;
        button.disabled = true;
        try {
            await playTestTone(canPickSpeaker ? lobbyPickers.audiooutput.value : '');
        } catch {
            setStatus(DEVICE_TEXT.tone_failed);
        } finally {
            button.disabled = false;
        }
    });
    devicesButton.addEventListener('click', async () => {
        devicesStatus.textContent = '';
        await fillCallPickers();
        devicesDialog.showModal();
    });
    $('[data-devices-close]').addEventListener('click', closeDevicesDialog);
    for (const [kind, select] of Object.entries(callPickers)) {
        select.addEventListener('change', async () => {
            select.disabled = true;
            devicesStatus.textContent = '';
            const result = await session.switchDevice(kind, select.value);
            if (result.ok) {
                saveChoice(storage, kind, select.value);
                callChoices[kind] = select.value;
                devicesStatus.textContent = DEVICE_TEXT.switched;
            } else {
                devicesStatus.textContent = result.reason === 'unsupported' ? DEVICE_TEXT.unsupported : DEVICE_TEXT.switch_failed;
                await fillCallPickers();
            }
            select.disabled = false;
        });
    }
    // In the lobby only (in the call the room reports device changes): an unplugged preview
    // device restarts the check on what is left; otherwise the lists are refreshed.
    navigator.mediaDevices?.addEventListener?.('devicechange', async () => {
        if (panels.lobby.hidden || deviceArea.hidden) {
            return;
        }
        const ended = deviceCheck.stream?.getTracks().some((track) => track.readyState === 'ended') ?? false;
        await fillLobbyPickers();
        if (ended) {
            await startDeviceCheck();
        }
    });
    joinButton.addEventListener('click', () => join());
    root.querySelectorAll('[data-rejoin]').forEach((button) => button.addEventListener('click', rejoin));
    extendButton?.addEventListener('click', () => {
        extendStatus.textContent = '';
        extendDialog.showModal();
    });
    $('[data-extend-cancel]')?.addEventListener('click', () => {
        if (!extending) {
            extendDialog.close();
        }
    });
    // Escape does not close the dialog while R5 is on its way: its answer is shown there.
    extendDialog?.addEventListener('cancel', (event) => {
        if (extending) {
            event.preventDefault();
        }
    });
    extendConfirm?.addEventListener('click', requestExtension);
    $('[data-extension-banner-close]')?.addEventListener('click', () => {
        banner.hidden = true;
    });
    toggles.microphone.addEventListener('click', () => session.toggleMicrophone());
    toggles.camera.addEventListener('click', () => session.toggleCamera());
    $('[data-leave]').addEventListener('click', () => leaveDialog.showModal());
    $('[data-leave-cancel]').addEventListener('click', () => leaveDialog.close());
    $('[data-leave-confirm]').addEventListener('click', async () => {
        leaveDialog.close();
        await session.leave();
        const state = await readState();
        const view = state === null ? { view: 'lobby' } : lobbyView(state, clock.now(), confirmedEnd);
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

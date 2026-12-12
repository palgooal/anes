/**
 * The device check of the meeting page (ANIS-RTC-005-FRONTEND 2.3 state A, 7; RTC-07 F2): device
 * lists, the saved choice, the local preview, the microphone level meter and the speaker test tone.
 * Everything here stays in the browser: nothing is sent, and the preview is never published (media
 * goes out only after R4, from MeetingSession). Only device ids are saved, never labels.
 */

/** localStorage key of the saved choice: device ids only. */
export const STORAGE_KEY = 'anis.rtc.devices';

/** The kinds a participant can choose. */
export const KINDS = ['audioinput', 'videoinput', 'audiooutput'];

/** Longest device id kept (browsers use about 64 characters). */
const MAX_ID_LENGTH = 256;

/** How long the speaker test tone plays. */
const TONE_MS = 900;

/**
 * The saved choice, with anything that is not a short device id dropped.
 *
 * @param {Pick<Storage, 'getItem'>|null|undefined} storage
 * @returns {Partial<Record<'audioinput'|'videoinput'|'audiooutput', string>>}
 */
export function readChoices(storage) {
    let saved = null;
    try {
        saved = JSON.parse(storage?.getItem(STORAGE_KEY) ?? 'null');
    } catch {
        return {};
    }
    const choices = {};
    for (const kind of KINDS) {
        const id = saved?.[kind];
        if (typeof id === 'string' && id !== '' && id.length <= MAX_ID_LENGTH) {
            choices[kind] = id;
        }
    }

    return choices;
}

/**
 * Saves one kind's device id with the others kept; never a label or anything else.
 *
 * @param {Pick<Storage, 'getItem'|'setItem'>|null|undefined} storage
 * @param {'audioinput'|'videoinput'|'audiooutput'} kind
 * @param {string} deviceId
 */
export function saveChoice(storage, kind, deviceId) {
    if (!KINDS.includes(kind) || typeof deviceId !== 'string' || deviceId.length > MAX_ID_LENGTH) {
        return;
    }
    const choices = readChoices(storage);
    if (deviceId === '' || deviceId === 'default') {
        delete choices[kind];
    } else {
        choices[kind] = deviceId;
    }
    try {
        storage?.setItem(STORAGE_KEY, JSON.stringify(choices));
    } catch {
        // Storage full or blocked: the choice simply is not remembered.
    }
}

/**
 * The devices joining again starts with (RTC-07 F5): the last choice made in the call, else the
 * choice of the device check, kept only while that device is still present. A device that is gone
 * is left out, so the browser's default is used instead of a join that fails on it.
 *
 * @param {Partial<Record<string, string>>} choices  ids by kind, the call's choices taking precedence
 * @param {Array<{kind: string, deviceId: string}>} devices  the devices present now
 * @returns {Partial<Record<'audioinput'|'videoinput'|'audiooutput', string>>}
 */
export function rejoinDevices(choices, devices) {
    const kept = {};
    for (const kind of KINDS) {
        const id = choices?.[kind];
        if (typeof id === 'string' && id !== '' && id !== 'default' && devices.some((device) => device.kind === kind && device.deviceId === id)) {
            kept[kind] = id;
        }
    }

    return kept;
}

/**
 * The device to use: the saved one while it is still present, otherwise the browser's default
 * (an empty string).
 *
 * @param {Array<{kind: string, deviceId: string}>} devices
 * @param {string} kind
 * @param {string|undefined} savedId
 * @returns {string}
 */
export function pickDevice(devices, kind, savedId) {
    return savedId !== undefined && devices.some((device) => device.kind === kind && device.deviceId === savedId) ? savedId : '';
}

/**
 * The options of one picker. A label is shown only; before permission the browser gives none, so
 * a numbered name stands in.
 *
 * @param {Array<{kind: string, deviceId: string, label: string}>} devices
 * @param {string} kind
 * @param {string} fallbackName  e.g. "الكاميرا"
 * @returns {Array<{id: string, label: string}>}
 */
export function pickerOptions(devices, kind, fallbackName) {
    const seen = new Set();

    return devices.filter((device) => device.kind === kind && device.deviceId !== '' && !seen.has(device.deviceId) && seen.add(device.deviceId))
        .map((device, index) => ({ id: device.deviceId, label: device.label.trim() || `${fallbackName} ${index + 1}` }));
}

/**
 * Whether a device id is still among the devices of its kind (a device unplugged mid-call).
 *
 * @param {Array<{kind: string, deviceId: string}>} devices
 * @param {string} kind
 * @param {string|undefined} deviceId
 */
export function isPresent(devices, kind, deviceId) {
    return deviceId === undefined || deviceId === '' || deviceId === 'default' || devices.some((device) => device.kind === kind && device.deviceId === deviceId);
}

/**
 * The meter's level, 0 to 1, from one frame of time-domain samples (128 is silence): the RMS,
 * scaled so that normal speech fills most of the meter.
 *
 * @param {ArrayLike<number>} samples
 */
export function levelOf(samples) {
    if (samples.length === 0) {
        return 0;
    }
    let sum = 0;
    for (let i = 0; i < samples.length; i++) {
        const value = (samples[i] - 128) / 128;
        sum += value * value;
    }

    return Math.min(1, Math.sqrt(sum / samples.length) * 4);
}

/**
 * Whether this browser can send audio to a chosen speaker (owner decision F2-D2: by feature
 * detection, never by browser name).
 *
 * @param {object} [scope]  globalThis by default
 */
export function speakerSelectable(scope = globalThis) {
    return typeof scope.HTMLMediaElement?.prototype?.setSinkId === 'function';
}

/**
 * What a failed getUserMedia means for the page.
 *
 * @param {unknown} error
 * @returns {'denied'|'not_found'|'busy'|'failed'}
 */
export function mediaErrorKind(error) {
    switch (error?.name) {
        case 'NotAllowedError':
        case 'SecurityError':
        case 'PermissionDeniedError':
            return 'denied';
        case 'NotFoundError':
        case 'OverconstrainedError':
        case 'DevicesNotFoundError':
            return 'not_found';
        case 'NotReadableError':
        case 'TrackStartError':
        case 'AbortError':
            return 'busy';
        default:
            return 'failed';
    }
}

/**
 * The browser family, for the permission help text only (FRONTEND 3).
 *
 * @param {string} userAgent
 * @returns {'edge'|'chrome'|'firefox'|'safari'|'other'}
 */
export function browserFamily(userAgent) {
    if (/Edg\//.test(userAgent)) {
        return 'edge';
    }
    if (/Firefox\//.test(userAgent)) {
        return 'firefox';
    }
    if (/Chrome\/|CriOS\//.test(userAgent)) {
        return 'chrome';
    }

    return /Safari\//.test(userAgent) ? 'safari' : 'other';
}

/**
 * getUserMedia constraints for a chosen device: the exact device when one is chosen, the default
 * otherwise.
 *
 * @param {string} deviceId
 * @returns {MediaTrackConstraints|boolean}
 */
export function constraintFor(deviceId) {
    return deviceId === '' ? true : { deviceId: { exact: deviceId } };
}

/**
 * The local device check: one preview stream, the level meter on its microphone, and the test
 * tone. Started only by the user's action; stop() releases the camera, the microphone and every
 * Web Audio resource.
 */
export class DeviceCheck {
    /** @type {MediaStream|null} */
    #stream = null;
    /** @type {AudioContext|null} */
    #meterContext = null;
    #meterFrame = 0;

    /** @param {(level: number) => void} onLevel */
    constructor(onLevel) {
        this.onLevel = onLevel;
    }

    /** @returns {MediaStream|null} */
    get stream() {
        return this.#stream;
    }

    /**
     * Opens the chosen devices. With the camera refused or missing, the microphone alone is tried,
     * so that audio-only stays possible (FRONTEND 3).
     *
     * @param {{audioinput: string, videoinput: string, video: boolean}} choice
     * @returns {Promise<{video: boolean, cameraError: ?string}>}
     */
    async start(choice) {
        this.stop();
        let cameraError = null;
        let stream;
        try {
            stream = await navigator.mediaDevices.getUserMedia({ audio: constraintFor(choice.audioinput), video: choice.video ? constraintFor(choice.videoinput) : false });
        } catch (error) {
            if (!choice.video) {
                throw error;
            }
            cameraError = mediaErrorKind(error);
            stream = await navigator.mediaDevices.getUserMedia({ audio: constraintFor(choice.audioinput), video: false });
        }
        this.#stream = stream;
        this.#startMeter(stream);

        return { video: stream.getVideoTracks().length > 0, cameraError };
    }

    /** Releases the preview devices and the meter's audio context. */
    stop() {
        cancelAnimationFrame(this.#meterFrame);
        this.#meterFrame = 0;
        this.#meterContext?.close().catch(() => {});
        this.#meterContext = null;
        this.#stream?.getTracks().forEach((track) => track.stop());
        this.#stream = null;
        this.onLevel(0);
    }

    /**
     * The ids of the devices the preview really opened (the browser may substitute one).
     *
     * @returns {{audioinput: string, videoinput: string}}
     */
    openedIds() {
        return {
            audioinput: this.#stream?.getAudioTracks()[0]?.getSettings().deviceId ?? '',
            videoinput: this.#stream?.getVideoTracks()[0]?.getSettings().deviceId ?? '',
        };
    }

    /** @param {MediaStream} stream */
    #startMeter(stream) {
        if (stream.getAudioTracks().length === 0 || typeof AudioContext === 'undefined') {
            return;
        }
        const context = new AudioContext();
        const analyser = context.createAnalyser();
        analyser.fftSize = 512;
        context.createMediaStreamSource(stream).connect(analyser);
        const samples = new Uint8Array(analyser.fftSize);
        this.#meterContext = context;
        const frame = () => {
            analyser.getByteTimeDomainData(samples);
            this.onLevel(levelOf(samples));
            this.#meterFrame = requestAnimationFrame(frame);
        };
        frame();
    }
}

/**
 * A short test tone on the chosen speaker (or the default one), generated locally: no file and no
 * network. Every resource is released when it ends.
 *
 * @param {string} sinkId  '' for the default speaker
 * @returns {Promise<void>}
 */
export async function playTestTone(sinkId) {
    const context = new AudioContext();
    const oscillator = context.createOscillator();
    const gain = context.createGain();
    const destination = context.createMediaStreamDestination();
    oscillator.frequency.value = 660;
    gain.gain.value = 0.15;
    oscillator.connect(gain).connect(destination);
    const element = new Audio();
    element.srcObject = destination.stream;
    let started = false;
    try {
        if (sinkId !== '' && speakerSelectable()) {
            await element.setSinkId(sinkId);
        }
        oscillator.start();
        started = true;
        await element.play();
        await new Promise((resolve) => setTimeout(resolve, TONE_MS));
    } finally {
        if (started) {
            oscillator.stop();
        }
        element.pause();
        element.srcObject = null;
        destination.stream.getTracks().forEach((track) => track.stop());
        await context.close().catch(() => {});
    }
}

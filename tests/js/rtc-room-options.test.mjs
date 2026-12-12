// RTC-07 F2: the devices chosen in the device check reach the room as preferences only (a device
// unplugged since then falls back to the default), and the speaker only where setSinkId exists.
import assert from 'node:assert/strict';
import { afterEach, describe, it } from 'node:test';
import { roomOptions } from '../../resources/js/rtc/room.js';

const BASE = { adaptiveStream: true, dynacast: true, disconnectOnPageLeave: true };

describe('roomOptions', () => {
    afterEach(() => {
        delete globalThis.HTMLMediaElement;
    });

    it('keeps the F1 options when nothing was chosen', () => {
        assert.deepEqual(roomOptions({}), BASE);
        assert.deepEqual(roomOptions({ audioinput: '', videoinput: '' }), BASE);
    });

    it('passes the chosen microphone and camera as non-exact device ids', () => {
        const options = roomOptions({ audioinput: 'mic-2', videoinput: 'cam-2' });
        assert.deepEqual(options.audioCaptureDefaults, { deviceId: 'mic-2' });
        assert.deepEqual(options.videoCaptureDefaults, { deviceId: 'cam-2' });
        assert.equal(typeof options.audioCaptureDefaults.deviceId, 'string', 'an exact constraint would fail on an unplugged device');
    });

    it('passes the speaker only where the browser can select it (F2-D2)', () => {
        assert.equal(roomOptions({ audiooutput: 'spk-1' }).audioOutput, undefined);
        globalThis.HTMLMediaElement = { prototype: { setSinkId() {} } };
        assert.deepEqual(roomOptions({ audiooutput: 'spk-1' }).audioOutput, { deviceId: 'spk-1' });
    });
});

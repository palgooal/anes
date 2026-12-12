import assert from 'node:assert/strict';
import { describe, it } from 'node:test';
import {
    STORAGE_KEY, browserFamily, constraintFor, isPresent, levelOf, mediaErrorKind, pickDevice, pickerOptions, readChoices, rejoinDevices, saveChoice, speakerSelectable,
} from '../../resources/js/rtc/devices.js';

// RTC-07 F5: joining again starts with the last device choice, if that device is still present.
describe('rejoinDevices', () => {
    const present = [
        { kind: 'audioinput', deviceId: 'default' },
        { kind: 'audioinput', deviceId: 'mic-2' },
        { kind: 'videoinput', deviceId: 'cam-1' },
        { kind: 'audiooutput', deviceId: 'spk-1' },
    ];

    it('keeps the chosen devices that are still present', () => {
        assert.deepEqual(rejoinDevices({ audioinput: 'mic-2', videoinput: 'cam-1', audiooutput: 'spk-1' }, present), { audioinput: 'mic-2', videoinput: 'cam-1', audiooutput: 'spk-1' });
    });

    it('lets the call choice win over the device check choice', () => {
        const choices = { ...{ audioinput: 'mic-1', videoinput: 'cam-1' }, ...{ audioinput: 'mic-2' } };
        assert.deepEqual(rejoinDevices(choices, present), { audioinput: 'mic-2', videoinput: 'cam-1' });
    });

    it('leaves out a device that is gone, so the default is used', () => {
        assert.deepEqual(rejoinDevices({ audioinput: 'mic-gone', videoinput: 'cam-1' }, present), { videoinput: 'cam-1' });
    });

    it('leaves out the default, empty or unknown kinds, and needs a device list', () => {
        assert.deepEqual(rejoinDevices({ audioinput: 'default', videoinput: '', other: 'x' }, present), {});
        assert.deepEqual(rejoinDevices({ audioinput: 'mic-2' }, []), {});
        assert.deepEqual(rejoinDevices(undefined, present), {});
    });

    it('never matches an id of another kind', () => {
        assert.deepEqual(rejoinDevices({ videoinput: 'mic-2' }, present), {});
    });
});

/** An in-memory Storage. */
function memoryStorage(initial = {}) {
    const data = new Map(Object.entries(initial));

    return { getItem: (key) => (data.has(key) ? data.get(key) : null), setItem: (key, value) => data.set(key, String(value)), data };
}

const devices = [
    { kind: 'audioinput', deviceId: 'default', label: 'Default' },
    { kind: 'audioinput', deviceId: 'mic-2', label: 'USB Microphone' },
    { kind: 'videoinput', deviceId: 'cam-1', label: '' },
    { kind: 'videoinput', deviceId: 'cam-2', label: '' },
    { kind: 'audiooutput', deviceId: 'spk-1', label: 'Speakers' },
];

describe('saved choice (device ids only)', () => {
    it('stores only the three kinds as ids, never a label', () => {
        const storage = memoryStorage();
        saveChoice(storage, 'videoinput', 'cam-2');
        saveChoice(storage, 'audioinput', 'mic-2');
        saveChoice(storage, 'label', 'USB Microphone');
        assert.deepEqual(JSON.parse(storage.data.get(STORAGE_KEY)), { audioinput: 'mic-2', videoinput: 'cam-2' });
        assert.doesNotMatch(storage.data.get(STORAGE_KEY), /USB|Speakers/);
    });

    it('forgets a kind set back to the default', () => {
        const storage = memoryStorage({ [STORAGE_KEY]: JSON.stringify({ videoinput: 'cam-2' }) });
        saveChoice(storage, 'videoinput', 'default');
        assert.deepEqual(readChoices(storage), {});
    });

    it('drops anything that is not a short id, and survives broken or blocked storage', () => {
        const storage = memoryStorage({ [STORAGE_KEY]: JSON.stringify({ audioinput: 'x'.repeat(300), videoinput: 42, audiooutput: 'spk-1', name: 'me' }) });
        assert.deepEqual(readChoices(storage), { audiooutput: 'spk-1' });
        assert.deepEqual(readChoices(memoryStorage({ [STORAGE_KEY]: '{not json' })), {});
        assert.deepEqual(readChoices(null), {});
        assert.doesNotThrow(() => saveChoice({ getItem: () => null, setItem: () => { throw new Error('quota'); } }, 'audioinput', 'mic-2'));
    });
});

describe('pickDevice and isPresent', () => {
    it('uses the saved device while present, the default otherwise', () => {
        assert.equal(pickDevice(devices, 'videoinput', 'cam-2'), 'cam-2');
        assert.equal(pickDevice(devices, 'videoinput', 'cam-gone'), '');
        assert.equal(pickDevice(devices, 'videoinput', 'mic-2'), '', 'a saved id of another kind is not used');
        assert.equal(pickDevice(devices, 'audiooutput', undefined), '');
    });

    it('tells when the active device was unplugged', () => {
        assert.equal(isPresent(devices, 'audioinput', 'mic-2'), true);
        assert.equal(isPresent(devices, 'audioinput', 'mic-gone'), false);
        assert.equal(isPresent(devices, 'audioinput', 'default'), true);
        assert.equal(isPresent(devices, 'videoinput', undefined), true);
    });
});

describe('pickerOptions', () => {
    it('numbers devices without a label and removes duplicates', () => {
        assert.deepEqual(pickerOptions([...devices, devices[3]], 'videoinput', 'الكاميرا'), [{ id: 'cam-1', label: 'الكاميرا 1' }, { id: 'cam-2', label: 'الكاميرا 2' }]);
        assert.deepEqual(pickerOptions(devices, 'audioinput', 'الميكروفون').map((o) => o.label), ['Default', 'USB Microphone']);
        assert.deepEqual(pickerOptions([{ kind: 'videoinput', deviceId: '', label: '' }], 'videoinput', 'الكاميرا'), []);
    });
});

describe('levelOf', () => {
    it('is 0 for silence and grows with the signal, capped at 1', () => {
        assert.equal(levelOf(new Uint8Array(64).fill(128)), 0);
        assert.equal(levelOf([]), 0);
        const quiet = levelOf(Uint8Array.from({ length: 64 }, (_, i) => (i % 2 ? 132 : 124)));
        const loud = levelOf(Uint8Array.from({ length: 64 }, (_, i) => (i % 2 ? 200 : 56)));
        assert.ok(quiet > 0 && quiet < loud);
        assert.equal(levelOf(Uint8Array.from({ length: 64 }, (_, i) => (i % 2 ? 255 : 0))), 1);
    });
});

describe('speakerSelectable (F2-D2: feature detection)', () => {
    it('depends on setSinkId only, whatever the browser', () => {
        assert.equal(speakerSelectable({ HTMLMediaElement: { prototype: { setSinkId() {} } } }), true);
        assert.equal(speakerSelectable({ HTMLMediaElement: { prototype: {} } }), false);
        assert.equal(speakerSelectable({}), false);
    });
});

describe('mediaErrorKind, browserFamily, constraintFor', () => {
    it('classifies getUserMedia failures', () => {
        assert.equal(mediaErrorKind({ name: 'NotAllowedError' }), 'denied');
        assert.equal(mediaErrorKind({ name: 'OverconstrainedError' }), 'not_found');
        assert.equal(mediaErrorKind({ name: 'NotReadableError' }), 'busy');
        assert.equal(mediaErrorKind(new Error('x')), 'failed');
    });

    it('names the browser family for the help text only', () => {
        assert.equal(browserFamily('Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/131.0 Safari/537.36 Edg/131.0'), 'edge');
        assert.equal(browserFamily('Mozilla/5.0 (Windows NT 10.0) AppleWebKit/537.36 Chrome/131.0 Safari/537.36'), 'chrome');
        assert.equal(browserFamily('Mozilla/5.0 (Windows NT 10.0; rv:133.0) Gecko/20100101 Firefox/133.0'), 'firefox');
        assert.equal(browserFamily('Mozilla/5.0 (Macintosh) AppleWebKit/605.1.15 Version/18.0 Safari/605.1.15'), 'safari');
        assert.equal(browserFamily(''), 'other');
    });

    it('asks for the exact chosen device, or the default', () => {
        assert.equal(constraintFor(''), true);
        assert.deepEqual(constraintFor('cam-2'), { deviceId: { exact: 'cam-2' } });
    });
});

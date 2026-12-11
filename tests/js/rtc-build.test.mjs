// RTC-07 F1: the production build (npm run build). The media library is bundled for the meeting
// page only; the build carries no test hook (owner decision Q3: the pre-R4 proof tool lives
// outside the repository) and no secret-looking value. Skipped when no build exists.
import assert from 'node:assert/strict';
import { existsSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, it } from 'node:test';

const buildDir = join(import.meta.dirname, '..', '..', 'public', 'build');
const manifestPath = join(buildDir, 'manifest.json');
const built = existsSync(manifestPath);

describe('production build', { skip: built ? false : 'no build: run npm run build first' }, () => {
    const manifest = built ? JSON.parse(readFileSync(manifestPath, 'utf8')) : {};
    const read = (entry) => readFileSync(join(buildDir, manifest[entry].file), 'utf8');

    it('bundles the media library into the meeting entry only', () => {
        assert.ok(manifest['resources/js/rtc.js'], 'The meeting entry is missing from the manifest.');
        assert.match(read('resources/js/rtc.js'), /livekit/i);
        for (const entry of ['resources/js/site.js', 'resources/js/auth.js', 'resources/js/staff.js']) {
            assert.doesNotMatch(read(entry), /livekit|RoomEvent/i, entry);
        }
    });

    it('carries no test hook or debugging handle', () => {
        const code = read('resources/js/rtc.js');
        for (const marker of ['__anisRtcProbe', 'holdBeforeActivate', 'attemptPublish', 'simulateScenario(\'', 'import.meta.env.DEV']) {
            assert.equal(code.includes(marker), false, marker);
        }
    });

    it('carries no token, key or host name', () => {
        const code = read('resources/js/rtc.js');
        assert.doesNotMatch(code, /eyJ[A-Za-z0-9_-]{10,}\.[A-Za-z0-9_-]{10,}/, 'A JWT is in the bundle.');
        assert.doesNotMatch(code, /APIt?[A-Za-z0-9]{8,}|anis\.localhost|example\.test/, 'A key or host name is in the bundle.');
    });
});

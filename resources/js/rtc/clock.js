/**
 * The server's clock as seen from the page (ANIS-RTC-005 10.4). Every time on the page is read
 * through this offset; the client clock never decides anything: the server checks again.
 */
export class ServerClock {
    /** @param {() => number} [localNow] */
    constructor(localNow = () => Date.now()) {
        this.localNow = localNow;
        this.offsetMs = 0;
    }

    /**
     * Align with a server_time received now.
     *
     * @param {string|undefined|null} serverTime  ISO-8601 UTC
     */
    sync(serverTime) {
        const parsed = Date.parse(serverTime ?? '');
        if (Number.isFinite(parsed)) {
            this.offsetMs = parsed - this.localNow();
        }
    }

    /** @returns {number} milliseconds since the epoch, on the server's clock */
    now() {
        return this.localNow() + this.offsetMs;
    }
}

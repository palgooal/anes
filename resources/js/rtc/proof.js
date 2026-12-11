/**
 * The browser's proof for the admission exchange (CONTRACTS 3.2 and 3.2A; CT-01-C04, CT-01-C04-A1).
 * A 256-bit nonce is made here and kept in memory only: the join (R3) sends its SHA-256 hash, and
 * the exchange (R13) sends the nonce itself. It is never written to the page, the URL, storage or
 * the console.
 */

/**
 * @param {Crypto} [cryptoImpl]
 * @returns {string} 64 lowercase hexadecimal characters
 */
export function newNonce(cryptoImpl = globalThis.crypto) {
    const bytes = new Uint8Array(32);
    cryptoImpl.getRandomValues(bytes);

    return toHex(bytes);
}

/**
 * The hash the server compares with: SHA-256 of the nonce's text, in hexadecimal.
 *
 * @param {string} nonce
 * @param {Crypto} [cryptoImpl]
 * @returns {Promise<string>}
 */
export async function proofOf(nonce, cryptoImpl = globalThis.crypto) {
    const digest = await cryptoImpl.subtle.digest('SHA-256', new TextEncoder().encode(nonce));

    return toHex(new Uint8Array(digest));
}

/** @param {Uint8Array} bytes */
function toHex(bytes) {
    return Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');
}

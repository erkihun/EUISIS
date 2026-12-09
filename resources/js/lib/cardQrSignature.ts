/**
 * Checks the signature inside an ID card QR in the browser, with no network
 * (ADR 0067). Mirrors Modules\IdCards\Application\Services\CardQrSigner: a
 * signed QR ends in `/{card reference}/{keyId}.{signature}`, the signature is
 * ES256 over "agelgay-card-qr-v1\n{keyId}\n{card reference}".
 */

export type CardQrKey = { kty: string; crv: string; x: string; y: string; kid: string };

export type CardQrCheck =
    /** The QR was issued by this system. Whether the card is still active is only known online. */
    | { kind: 'genuine'; uuid: string }
    /** It carries a signature that does not verify: made up or altered. */
    | { kind: 'forged'; uuid: string }
    /** A card reference with no signature: printed before signing, or typed by hand. */
    | { kind: 'unsigned'; uuid: string }
    /** Signed under a key this device does not hold yet. */
    | { kind: 'unknown_key'; uuid: string }
    /** Not a card QR at all. */
    | { kind: 'not_card' };

const UUID = '[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}';
const SCAN = new RegExp(`(?:^|/)(${UUID})(?:/([A-Za-z0-9]{1,8})\\.([A-Za-z0-9_-]{86}))?/?(?:[?#].*)?$`, 'i');

function base64UrlBytes(text: string): Uint8Array<ArrayBuffer> | null {
    try {
        const binary = atob(text.replace(/-/g, '+').replace(/_/g, '/').padEnd(Math.ceil(text.length / 4) * 4, '='));
        const bytes = new Uint8Array(new ArrayBuffer(binary.length));
        for (let i = 0; i < binary.length; i += 1) {
            bytes[i] = binary.charCodeAt(i);
        }

        return bytes;
    } catch {
        return null;
    }
}

export async function checkCardQr(scanned: string, keys: CardQrKey[]): Promise<CardQrCheck> {
    const match = scanned.trim().match(SCAN);
    if (!match) {
        return { kind: 'not_card' };
    }

    const uuid = match[1].toLowerCase();
    const keyId = match[2];
    const signature = match[3] ? base64UrlBytes(match[3]) : null;
    if (!keyId || !match[3]) {
        return { kind: 'unsigned', uuid };
    }

    const jwk = keys.find((key) => key.kid === keyId);
    if (!jwk) {
        return { kind: 'unknown_key', uuid };
    }
    if (!signature || signature.length !== 64) {
        return { kind: 'forged', uuid };
    }

    try {
        const key = await crypto.subtle.importKey(
            'jwk',
            { kty: jwk.kty, crv: jwk.crv, x: jwk.x, y: jwk.y },
            { name: 'ECDSA', namedCurve: 'P-256' },
            false,
            ['verify'],
        );
        const message = new TextEncoder().encode(`agelgay-card-qr-v1\n${keyId}\n${uuid}`);
        const genuine = await crypto.subtle.verify({ name: 'ECDSA', hash: 'SHA-256' }, key, signature, message);

        return { kind: genuine ? 'genuine' : 'forged', uuid };
    } catch {
        return { kind: 'forged', uuid };
    }
}

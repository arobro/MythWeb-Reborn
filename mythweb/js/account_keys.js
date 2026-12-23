/**
 * Turns a password into login keys, so that the password itself is never sent.
 * Shared by the login page and the Security settings.  Needs crypto-js.
 **/
const ACCOUNT_SALT = "MythWebSault_";

function hexToWordArray(hex) {
    return CryptoJS.enc.Hex.parse(hex);
}

function wordArrayToHex(wordArray) {
    return wordArray.toString(CryptoJS.enc.Hex);
}

function deriveClientKeys(password, salt) {
    const saltWA = /^[a-fA-F0-9]+$/.test(salt) ? hexToWordArray(salt) : CryptoJS.enc.Utf8.parse(salt);

    // Standard PBKDF2 with SHA-256, 10000 iterations, 32-byte key length using salt string or hex
    const derivedBitsWA = CryptoJS.PBKDF2(password, saltWA, {
        keySize: 256 / 32,
        iterations: 10000,
        hasher: CryptoJS.algo.SHA256
    });

    const clientKeyWA = CryptoJS.SHA256(derivedBitsWA);
    const storedKeyWA = CryptoJS.SHA256(clientKeyWA);

    return {
        clientKeyWA: clientKeyWA,
        storedKeyHex: wordArrayToHex(storedKeyWA)
    };
}

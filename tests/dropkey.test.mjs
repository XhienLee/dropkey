import { test } from 'node:test';
import assert from 'node:assert/strict';
import { sodium } from './helpers.mjs';
import { makeSecretWords, deriveKeyPair, encodePublicKey as sealPub, parsePublicKey as sealParse } from '../js/keypair.js';
import { sealFile, openFile, peek } from '../family/lib.js';

const file = (text, name = 'note.txt') => new File([text], name);
const words12 = () => makeSecretWords().join(' ');

test('dropkey: a file locked for a public key opens only with the 12 words', async () => {
    const s = await sodium();
    const words = words12();
    const pair = deriveKeyPair(s, words);
    const recipient = sealParse(s, sealPub(s, pair.publicKey));
    const params = { passes: 1, memKiB: 64, chunkBytes: 1024 };
    const bytes = await sealFile(s, file('for you', 'gift.txt'), { recipient }, params);
    assert.equal(bytes[5], 2);
    const opened = await openFile(s, bytes, { secretKey: pair.secretKey });
    assert.equal(new TextDecoder().decode(opened.data), 'for you');
    assert.throws(() => peek(s, bytes, { secretKey: deriveKeyPair(s, words12()).secretKey }), { code: 'wrong_key' });
});

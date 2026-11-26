import { sodium, sealFile, openFile, saveFile, call, copyText, messageFor, sizeText } from './family/lib.js';
import { makeSecretWords, deriveKeyPair, encodePublicKey, parsePublicKey, fingerprint } from './js/keypair.js';
import { $, fileButton, notice, renderWords, busy } from './family/ui.js';

const to = new URLSearchParams(location.search).get('to');
const inboxOf = (s, publicKey) => s.to_hex(s.crypto_generichash(16, publicKey));

if (to) drop(); else mine();

async function drop() {
    $('view-me').hidden = true;
    $('view-drop').hidden = false;
    fileButton('pick', 'file', 'pick-name');
    let recipient;
    const s = await sodium();
    try {
        recipient = parsePublicKey(s, to);
        renderWords($('to-fp'), fingerprint(s, recipient));
    } catch {
        notice('drop-alert', "This drop link isn't valid. Ask for a new one.");
        $('send').disabled = true;
        return;
    }
    $('send').addEventListener('click', () => busy($('send'), 'Locking…', async () => {
        notice('drop-alert', '');
        $('sent').hidden = true;
        const file = $('file').files[0];
        if (!file) return notice('drop-alert', 'Choose a file first.');
        try {
            const bytes = await sealFile(s, file, { recipient });
            await call(`api.php?action=put&inbox=${inboxOf(s, recipient)}`, { method: 'POST', body: bytes });
            $('sent').textContent = `${file.name} was sent. Only the owner of this drop box can open it.`;
            $('sent').hidden = false;
        } catch (error) {
            notice('drop-alert', messageFor(error));
        }
    }));
}

function mine() {
    let me = null;

    $('make').addEventListener('click', () => {
        const words = makeSecretWords();
        $('words').value = words.join(' ');
        renderWords($('made-words'), words);
        $('made').hidden = false;
    });

    $('open').addEventListener('click', () => busy($('open'), 'Opening…', async () => {
        notice('me-alert', '');
        try {
            const s = await sodium();
            const pair = deriveKeyPair(s, $('words').value);
            me = { secretKey: pair.secretKey, inbox: inboxOf(s, pair.publicKey) };
            $('link').value = `${location.origin}${location.pathname}?to=${encodePublicKey(s, pair.publicKey)}`;
            renderWords($('fp'), fingerprint(s, pair.publicKey));
            $('words').value = '';
            $('mine').hidden = false;
            $('inbox').hidden = false;
            await refresh();
        } catch (error) {
            notice('me-alert', messageFor(error));
        }
    }));

    $('copy-link').addEventListener('click', (event) => copyText($('link').value, event.currentTarget));
    $('refresh').addEventListener('click', () => refresh());

    async function refresh() {
        notice('inbox-alert', '');
        try {
            const { items } = await (await call(`api.php?action=list&inbox=${me.inbox}`)).json();
            $('inbox-status').textContent = items.length ? `${items.length} ${items.length === 1 ? 'file' : 'files'} waiting.` : 'Nothing here yet. Share your drop link.';
            $('items').replaceChildren();
            $('items').hidden = items.length === 0;
            for (const item of items) {
                const row = document.createElement('li');
                row.className = 'list-item';
                const text = document.createElement('span');
                text.className = 'list-text';
                const name = document.createElement('span');
                name.className = 'list-name';
                name.textContent = `Locked file, ${sizeText(item.size)}`;
                const when = document.createElement('span');
                when.className = 'small muted';
                when.textContent = `Received ${new Date(item.created_at * 1000).toLocaleString()}`;
                text.append(name, when);
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-main btn-small';
                button.textContent = 'Open';
                button.addEventListener('click', () => busy(button, 'Opening…', () => openItem(item.id)));
                row.append(text, button);
                $('items').append(row);
            }
        } catch (error) {
            notice('inbox-alert', messageFor(error));
        }
    }

    async function openItem(id) {
        notice('inbox-alert', '');
        try {
            const s = await sodium();
            const bytes = new Uint8Array(await (await call(`api.php?action=get&id=${id}`)).arrayBuffer());
            const { meta, data } = await openFile(s, bytes, { secretKey: me.secretKey });
            saveFile(meta.name, data);
            notice('inbox-alert', `${meta.name} (${sizeText(meta.size)}) was opened and saved.`, 'ok');
        } catch (error) {
            notice('inbox-alert', error.code === 'wrong_key' ? "These words don't open this file." : messageFor(error));
        }
    }
}

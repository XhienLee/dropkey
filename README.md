# Dropkey

**A private mailbox link. Anyone can send you a file, only you can open it.**

You make a link and share it (in your email signature, on a website, in a message). Anyone with the link can drop a file in. Their browser locks it so that only you can open it, with your 12 secret words.

No account. No app to install. Works on phone and computer.

> **No ready-made website yet.** This is the code for the tool. To use it you (or someone you trust) run it on a web host that supports PHP. Once it is running, anyone can use it from a browser with nothing to install. If you are not technical, ask a friend or a hosting company to set it up, or follow "Run it" below. Running it on your own computer takes one command.

## What is it good for?

- Letting clients, patients or sources send you documents without email
- Collecting files from people who are not technical (they just open a link)
- Getting a file from a stranger where you do not want to share anything about yourself

## How to use it

**Setting up your mailbox (once)**
1. Open the site and press **make new ones** to get 12 secret words (or type the 12 words you already use in Sealkey).
2. Write them down. They are the only way to open your files. They cannot be reset.
3. Press **Show my drop link and inbox**, then **Copy link** and share it.

**Sending a file to someone**
1. Open their drop link.
2. Press **Choose file**, then **Lock it and send** (up to 25 MB). That is all.

**Opening what you received**
1. Open the site, type your 12 words and press **Show my drop link and inbox**.
2. Your files are listed (press **Refresh** to check for new ones). Open them one by one.

## Is it safe? What can it not do?

- **Only you can open the files.** They are locked in the sender's browser with your public key. Not even the person running the site can read them.
- **Lose the 12 words, lose the files.** There is no reset.
- Files stay **7 days**, then they are deleted. Download what you need before that.
- Each mailbox holds up to 20 files at a time.
- **The sender is anonymous.** Dropkey does not tell you who sent a file. If you need to know, ask them to say so inside the file.
- Anyone who has your drop link can fill your mailbox. Do not share it where you do not want files from strangers.
- Someone who can see the list can see that files exist and how big they are, but not what is in them.
- It cannot protect you from a hacked device or a fake copy of the website. Only use a site you trust.

## Questions

**Can the sender see my 12 words?** No. Their link only contains your public key, which is safe to share.
**Can I delete one file?** Not yet. Files delete themselves after 7 days.
**Do I need an account?** No. Your 12 words are your account.

---

## For developers

### How it works

- 12 secret words go through Argon2id into an X25519 key pair. The drop link is `…/?to=sealkey-pub-…` (the public key plus a 4-byte check). The mailbox id is a BLAKE2b-128 hash of the public key.
- The sender's browser makes a one-time X25519 key, derives a key for the file, and seals it as a Sealkey `.seal` (header kdf=2) with XChaCha20-Poly1305 in 1 MiB pieces. The file name and size are locked inside.
- The server stores the sealed blob in the mailbox, checks it is a kdf=2 seal, and enforces size and count limits. It never sees a key.
- The owner re-derives the key pair from the 12 words, lists the mailbox (metadata only, no login) and opens files in the browser.
- Files expire after 7 days (20 per mailbox, no per-file delete).

## Run it

Needs PHP 8.1+ with `pdo_sqlite` and `sodium`. On your own computer:

```bash
FAMILY_DATA_DIR=/tmp/dropkey-data php -d post_max_size=40M -S 127.0.0.1:8800 router.php
```

Open <http://127.0.0.1:8800>. `router.php` only adds the same security headers that `_headers` gives on Netlify (Netlify can't run PHP).

For real hosting use Apache or nginx with PHP-FPM and **HTTPS**. Keep `FAMILY_DATA_DIR` **outside the web root** (the API refuses to run otherwise), and allow request bodies of about 26 MB (`post_max_size`, `client_max_body_size`).

| Setting (environment variable) | Default | Meaning |
|---|---|---|
| `FAMILY_DATA_DIR` | `family_data` next to the repo folder | Database and stored files |
| `FAMILY_MIN_FREE_BYTES` | 1 GiB | Drops stop when free disk falls below this |
| `DROPKEY_PER_INBOX` | 20 | Files one mailbox can hold |
| `DROPKEY_PER_IP_HOUR` | 30 | Drops one address can make per hour |
| `DROPKEY_GLOBAL_HOUR` | 1000 | Drops the whole site can accept per hour |

## Tests

```bash
node --test tests/dropkey.test.mjs
php tests/api.php
pip install -r tests/requirements.txt && python3 -m playwright install chromium
python3 tests/e2e.py
```

They check key pairs, sealing and opening, every server rule (wrong format refused, per-mailbox cap, limits, expiry) and the whole flow in Chromium.

## The key family

Small private tools. One key each, no accounts, nothing to sign up for.

| Tool | What it does | Needs a server? |
|---|---|---|
| [Sealkey](https://github.com/XhienLee/sealkey) | Lock a file with a few words, open it later | No |
| [Stowkey](https://github.com/XhienLee/stowkey) | Private online file storage, one key | Yes (PHP) |
| [Sendkey](https://github.com/XhienLee/sendkey) | Send a file through a link that works once | Yes (PHP + SQLite) |
| [Dropkey](https://github.com/XhienLee/dropkey) | A link anyone can use to send *you* a file privately | Yes (PHP + SQLite) |
| [Stashkey](https://github.com/XhienLee/stashkey) | Private notes you open with 6 words | Yes (PHP + SQLite) |
| [Stampkey](https://github.com/XhienLee/stampkey) | Prove a file is yours and unchanged | No |

## Credits

The word list, file format and crypto in `js/` come from [Sealkey](https://github.com/XhienLee/sealkey). The encryption library is [libsodium](https://github.com/jedisct1/libsodium.js) in `vendor/`. MIT licensed, free to use and change.

# Run with: python3 tests/e2e.py   (needs php and Playwright's Chromium, see tests/requirements.txt)
import json
import os
import pathlib
import random
import shutil
import subprocess
import sys
import tempfile
import time

os.environ['NO_PROXY'] = '*'
from playwright.sync_api import sync_playwright

ROOT = pathlib.Path(__file__).resolve().parent.parent
WORK = pathlib.Path(tempfile.mkdtemp())
PORT = 18900 + random.randint(0, 90)
BASE = f'http://127.0.0.1:{PORT}/'
results = [0, 0]


def check(name, ok, info=''):
    results[0 if ok else 1] += 1
    print(('PASS ' if ok else 'FAIL ') + name + ('' if ok else f'  {info}'), flush=True)


def write(name, data):
    path = WORK / name
    path.write_bytes(data if isinstance(data, bytes) else data.encode())
    return path


env = dict(os.environ, FAMILY_DATA_DIR=str(WORK / 'data'), FAMILY_MIN_FREE_BYTES='0', DROPKEY_PER_IP_HOUR='100')
server = subprocess.Popen(['php', '-d', 'post_max_size=40M', '-S', f'127.0.0.1:{PORT}', '-t', str(ROOT), str(ROOT / 'router.php')], env=env, stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
time.sleep(1.2)


class Tab:
    def __init__(self, context, path):
        self.page = context.new_page()
        self.errors = []
        self.requests = []
        self.page.on('pageerror', lambda e: self.errors.append('PAGEERROR ' + str(e)))
        self.page.on('console', lambda m: self.errors.append(m.text) if m.type == 'error' and 'status of 4' not in m.text else None)
        self.page.on('request', lambda r: self.requests.append(r))
        self.page.goto(BASE + path)


def words_of(page, selector):
    return page.locator(f'{selector} .key-word').all_inner_texts()


def body_has(tab, needle):
    return any(r.method == 'POST' and r.post_data_buffer and needle in r.post_data_buffer for r in tab.requests)


try:
    with sync_playwright() as pw:
        browser = pw.chromium.launch(args=['--no-proxy-server'])
        context = browser.new_context(accept_downloads=True, viewport={'width': 1100, 'height': 900})

        drop = Tab(context, '')
        p = drop.page
        p.click('#make')
        d_words = p.input_value('#words')
        p.click('#open')
        p.wait_for_selector('#mine', state='visible', timeout=90000)
        d_link = p.input_value('#link')
        check('dropkey: 12 words give a drop link and an empty inbox', len(d_words.split()) == 12 and '?to=sealkey-pub-' in d_link and 'Nothing here yet' in p.inner_text('#inbox-status'), p.inner_text('#inbox-status'))
        sender = Tab(context, d_link.replace(BASE, ''))
        s = sender.page
        s.wait_for_selector('#to-fp li', timeout=30000)
        check('dropkey: the sender sees the owner\'s 6-word fingerprint', len(words_of(s, '#to-fp')) == 6 and words_of(s, '#to-fp') == words_of(p, '#fp'))
        s.set_input_files('#file', str(write('gift.txt', 'a private gift')))
        s.click('#send')
        s.wait_for_selector('#sent', state='visible', timeout=90000)
        check('dropkey: the file is sent without its text going over the network', not body_has(sender, b'a private gift') and 'gift.txt was sent' in s.inner_text('#sent'))
        p.click('#refresh')
        p.wait_for_function('document.getElementById("inbox-status").textContent.includes("1 file")', timeout=30000)
        check('dropkey: the inbox shows one waiting file', True)
        with p.expect_download(timeout=90000) as download:
            p.click('#items .btn')
        got = WORK / 'gift-out.txt'
        download.value.save_as(got)
        check('dropkey: the owner opens it with their 12 words', got.read_text() == 'a private gift' and download.value.suggested_filename == 'gift.txt')
        other = Tab(context, '')
        other.page.click('#make')
        other.page.click('#open')
        other.page.wait_for_selector('#mine', state='visible', timeout=90000)
        check('dropkey: a different key sees an empty inbox', 'Nothing here yet' in other.page.inner_text('#inbox-status'))
        bad = Tab(context, '?to=sealkey-pub-nonsense')
        check('dropkey: a broken drop link is refused', bad.page.locator('#drop-alert:not([hidden])').count() == 1 or bad.page.wait_for_selector('#drop-alert:not([hidden])', timeout=10000) is not None)
        check('dropkey: no console errors', not drop.errors and not sender.errors, (drop.errors + sender.errors)[:3])
        browser.close()
finally:
    server.terminate()
    server.wait()
    shutil.rmtree(WORK, ignore_errors=True)

print(f'{results[0]} passed, {results[1]} failed')
sys.exit(1 if results[1] else 0)

#!/usr/bin/env python3
"""Make the README screenshots (light and dark theme) with Playwright/Chromium.

Usage: contrib/screenshots.py [base-url] [output-dir]
       (defaults: http://127.0.0.1:8080 and doc/screenshots)

Run it against an EMPTY test stack, never against a server with real zones: it creates demo zones on
documentation names and prefixes (example.com, example.net, example.org, 192.0.2.0/24, 2001:db8::/32) and
leaves them in place. For example:
    WEB_PORT=8090 DNS_PORT=1063 docker compose -p nsedit-shots up -d --build
    docker run --rm --network host -v "$PWD:/src" -w /src mcr.microsoft.com/playwright/python:v1.65.1-noble \
        sh -c 'pip install -q playwright==1.65.1 && python3 -I contrib/screenshots.py http://127.0.0.1:8090'
    docker compose -p nsedit-shots down -v

Reads NSEDIT_ADMIN_USER / NSEDIT_ADMIN_PASSWORD from .env (never prints them).
"""
import os
import re
import sys

from playwright.sync_api import expect, sync_playwright

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8080'
ROOT = os.path.join(os.path.dirname(os.path.abspath(__file__)), '..')
OUT = sys.argv[2] if len(sys.argv) > 2 else os.path.join(ROOT, 'doc', 'screenshots')

ZONES = ['example.com.', 'example.net.', 'example.org.']
RECORDS = {
    'example.com.': [
        ('', 'A', '192.0.2.10'),
        ('', 'AAAA', '2001:db8::10'),
        ('', 'MX', '10 mail.example.com.'),
        ('', 'TXT', '"v=spf1 mx -all"'),
        ('www', 'A', '192.0.2.10'),
        ('www', 'AAAA', '2001:db8::10'),
        ('mail', 'A', '192.0.2.25'),
        ('mail', 'AAAA', '2001:db8::25'),
        ('ftp', 'CNAME', 'www.example.com.'),
    ],
    'example.net.': [('', 'A', '192.0.2.20'), ('www', 'CNAME', 'example.net.')],
    'example.org.': [('', 'A', '192.0.2.30'), ('www', 'CNAME', 'example.org.')],
}
REVERSE = '192.0.2.0/24 2001:db8::/48'
SHOWN = 'example.com.'

env = {}
with open(os.path.join(ROOT, '.env'), encoding='utf-8') as envfile:
    for line in envfile:
        if '=' in line and not line.startswith('#'):
            k, v = line.rstrip('\n').split('=', 1)
            env[k] = v


def post(page, url, data):
    """Call nsedit's own API in the logged-in session (with the csrf token); fail on Result=ERROR."""
    answer = page.evaluate("""async ([url, data]) => {
        const body = new URLSearchParams();
        for (const [k, v] of Object.entries(data)) {
            for (const item of [].concat(v)) body.append(k, item);
        }
        const r = await fetch(url, {method: 'POST', body, headers: {'X-CSRF-Token': window.csrf_token}});
        return r.json();
    }""", [url, data])
    if answer.get('Result') != 'OK':
        sys.exit(f'{url}: {answer.get("Message")}')
    return answer


def demo_data(page):
    existing = post(page, 'zones.php?action=list', {}).get('Records', [])
    if existing:
        sys.exit('the server already has zones: run this only against an empty test stack')
    ns = ['ns1.example.com.', 'ns2.example.com.']
    for zone in ZONES:
        post(page, 'zones.php?action=create', {'name': zone, 'kind': 'Native', 'nameserver[]': ns})
        for name, rtype, content in RECORDS[zone]:
            post(page, 'zones.php?action=createrecord&zoneid=' + zone,
                 {'name': name, 'type': rtype, 'content': content, 'ttl': '3600'})
    post(page, 'zones.php?action=createreverse', {'prefixes': REVERSE, 'kind': 'Native', 'nameserver[]': ns})
    post(page, 'zones.php?action=createrecord&zoneid=2.0.192.in-addr.arpa.',
         {'name': '10', 'type': 'PTR', 'content': 'www.example.com.', 'ttl': '3600'})
    # PowerDNS's default SOA names a.misconfigured.dns.server.invalid as primary: use ns1 instead
    for zone in post(page, 'zones.php?action=list', {}).get('Records', []):
        records = post(page, 'zones.php?action=listrecords&zoneid=' + zone['id'], {}).get('Records', [])
        for soa in (r for r in records if r['type'] == 'SOA'):
            content = re.sub(r'^\S+ hostmaster\.\S+', 'ns1.example.com. hostmaster.example.com.', soa['content'])
            post(page, 'zones.php?action=editrecord&zoneid=' + zone['id'],
                 {'id': soa['id'], 'name': soa['name'], 'type': 'SOA', 'content': content, 'ttl': soa['ttl']})


def shoot(page, theme, path):
    page.evaluate("t => localStorage.setItem('nsedit-theme', t)", theme)
    page.reload()
    expect(page.locator('html')).to_have_attribute('data-theme', theme)
    page.click('#zoneadmin')
    row = page.locator('#MasterZones > .jtable-main-container > table > tbody > tr.jtable-data-row',
                       has=page.locator('td', has_text=re.compile('^' + re.escape(SHOWN) + '$')))
    row.locator('td.domain').click()
    child = page.locator('#MasterZones .jtable-child-table-container')
    expect(child.locator('td.type', has_text='SOA')).to_have_count(1)
    page.mouse.move(0, 0)
    page.wait_for_timeout(500)  # jTable slides the child table open
    page.screenshot(path=path, full_page=True)
    print('wrote ' + os.path.relpath(path, ROOT))


def main():
    os.makedirs(OUT, exist_ok=True)
    with sync_playwright() as pw:
        browser = pw.chromium.launch()
        page = browser.new_page(viewport={'width': 1280, 'height': 800})
        page.set_default_timeout(15000)
        page.goto(BASE + '/index.php')
        page.fill('input[name=username]', env['NSEDIT_ADMIN_USER'])
        page.fill('input[name=password]', env['NSEDIT_ADMIN_PASSWORD'])
        page.click('input[type=submit]')
        expect(page.locator('#zoneadmin')).to_be_visible()
        demo_data(page)
        shoot(page, 'light', os.path.join(OUT, 'zones-light.png'))
        shoot(page, 'dark', os.path.join(OUT, 'zones-dark.png'))
        browser.close()


if __name__ == '__main__':
    main()

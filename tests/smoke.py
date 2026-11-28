#!/usr/bin/env python3
"""Smoke test for nsedit: runs every action through HTTP against a running instance.

Usage: [KEEP=1] [RIPE_MOCK=1] tests/smoke.py [base-url]      (default base-url: http://127.0.0.1:8080)

Reads NSEDIT_ADMIN_USER / NSEDIT_ADMIN_PASSWORD from .env in the repository root and
never prints them. KEEP=1 leaves the test zones in place, e.g. to query them with dig.
RIPE_MOCK=1 also tests 'RIPE resources'; the stack must then run with tests/ripe-mock/compose.yml.
"""
import http.cookiejar
import ipaddress
import json
import os
import re
import sys
import urllib.parse
import urllib.request

BASE = sys.argv[1] if len(sys.argv) > 1 else 'http://127.0.0.1:8080'
env = {}
with open(os.path.join(os.path.dirname(os.path.abspath(__file__)), '..', '.env'), encoding='utf-8') as envfile:
    for line in envfile:
        if '=' in line and not line.startswith('#'):
            k, v = line.rstrip('\n').split('=', 1)
            env[k] = v
fails = 0

Z = 'smoketest.example.'
CLONE = 'clone.example.'
REV4 = '2.0.192.in-addr.arpa.'
REV6 = '8.b.d.0.1.0.0.2.ip6.arpa.'
SLAVE = 'slave.example.'
# reverse zones made by 'Add reverse zones' for 198.51.100.0/23 and 2001:db8:100::/47
REVP = ['100.51.198.in-addr.arpa.', '101.51.198.in-addr.arpa.',
        '0.0.1.0.8.b.d.0.1.0.0.2.ip6.arpa.', '1.0.1.0.8.b.d.0.1.0.0.2.ip6.arpa.']
# splitting a /56 off a /48 moves the records under the /56 into the new zone
P48 = '0.0.2.0.8.b.d.0.1.0.0.2.ip6.arpa.'
P56 = '1.0.0.0.2.0.8.b.d.0.1.0.0.2.ip6.arpa.'
SUB = 'sub.smoketest.example.'
CUST = 'customer@example.com'


class Client:
    def __init__(self, cookie=None):
        self.jar = http.cookiejar.CookieJar()
        self.op = urllib.request.build_opener(urllib.request.HTTPCookieProcessor(self.jar))
        if cookie:
            self.op.addheaders = [('Cookie', cookie)]
        self.csrf = None

    def req(self, path, data=None, get=None):
        url = BASE + '/' + path + ('?' + urllib.parse.urlencode(get) if get else '')
        body = urllib.parse.urlencode(data, doseq=True).encode() if data is not None else None
        r = urllib.request.Request(url, data=body)
        if self.csrf:
            r.add_header('X-CSRF-Token', self.csrf)
        with self.op.open(r) as resp:
            if resp.headers.get('X-CSRF-Token'):
                self.csrf = resp.headers['X-CSRF-Token']
            return resp.read().decode()

    def j(self, path, action, data=None, **get):
        txt = self.req(path, data if data is not None else {}, dict(action=action, **get))
        try:
            return json.loads(txt)
        except ValueError:
            return {'Result': 'NOJSON', 'Message': txt[:300]}

    def login(self, user, password, **extra):
        self.req('index.php', dict(formname='loginform', username=user, password=password, **extra))
        return 'logout' in self.req('index.php').lower()


def check(name, res, want='OK'):
    global fails
    ok = res.get('Result') == want
    fails += not ok
    print(('ok   ' if ok else 'FAIL ') + name + ('' if ok else '  -> ' + str(res)[:300]))
    return res


def expect(name, ok, detail=''):
    global fails
    fails += not ok
    print(('ok   ' if ok else 'FAIL ') + name + (': ' + str(detail) if detail else ''))


def records(client, zone, rtype=None):
    return [(x['name'], x['type'], x['content'])
            for x in client.j('zones.php', 'listrecords', zoneid=zone).get('Records', [])
            if rtype is None or x['type'] == rtype]


a = Client()
expect('login admin', a.login(env['NSEDIT_ADMIN_USER'], env['NSEDIT_ADMIN_PASSWORD']))

# clean up a previous run
for z in [Z, CLONE, REV4, REV6, SLAVE, P56, P48, SUB] + REVP:
    a.j('zones.php', 'delete', {'id': z})
for u in a.j('users.php', 'list').get('Records', []):
    if u['emailaddress'] == CUST:
        a.j('users.php', 'delete', {'id': u['id']})

# zones and records
check('create zone', a.j('zones.php', 'create', {'name': Z, 'kind': 'Master', 'account': 'admin', 'template': 'None',
                                                 'nameserver[]': ['ns1.example.com.', 'ns2.example.com.']}))
check('create IPv4 reverse zone', a.j('zones.php', 'create', {'name': REV4, 'kind': 'Master', 'nameserver[]': ['ns1.example.com.'], 'template': 'None'}))
check('create IPv6 reverse zone', a.j('zones.php', 'create', {'name': REV6, 'kind': 'Master', 'nameserver[]': ['ns1.example.com.'], 'template': 'None'}))
check('list zones (paged)', a.j('zones.php', 'list', jtStartIndex=0, jtPageSize=10))
check('search zones', a.j('zones.php', 'list', {'domsearch': 'smoke'}))
check('A record', a.j('zones.php', 'createrecord', {'name': 'www', 'type': 'A', 'content': '192.0.2.10', 'ttl': '300', 'disabled': '0', 'setptr': '0'}, zoneid=Z))
check('A record with PTR', a.j('zones.php', 'createrecord', {'name': 'mail', 'type': 'A', 'content': '192.0.2.11', 'ttl': '300', 'disabled': '0', 'setptr': '1'}, zoneid=Z))
check('AAAA record with PTR', a.j('zones.php', 'createrecord', {'name': 'v6', 'type': 'AAAA', 'content': '2001:db8::1', 'ttl': '300', 'disabled': '0', 'setptr': '1'}, zoneid=Z))
check('TXT record (quoting)', a.j('zones.php', 'createrecord', {'name': '', 'type': 'TXT', 'content': 'v=spf1 -all', 'ttl': '3600', 'disabled': '0'}, zoneid=Z))
check('MX record', a.j('zones.php', 'createrecord', {'name': '', 'type': 'MX', 'content': '10 mail.smoketest.example.', 'ttl': '3600', 'disabled': '0'}, zoneid=Z))
check('invalid TTL refused', a.j('zones.php', 'createrecord', {'name': 'x', 'type': 'A', 'content': '192.0.2.1', 'ttl': 'abc'}, zoneid=Z), 'ERROR')
expect('IPv4 PTR created', records(a, REV4, 'PTR') == [('11.2.0.192.in-addr.arpa.', 'PTR', 'mail.smoketest.example.')], records(a, REV4, 'PTR'))
soa_before = [r[2] for r in records(a, REV4, 'SOA')]
bad = a.j('zones.php', 'createrecord', {'name': 'bad', 'type': 'A', 'content': 'not-an-ip', 'ttl': '300', 'disabled': '0', 'setptr': '1'}, zoneid=Z)
check('PTR for an invalid address refused', bad, 'ERROR')
expect('... and the record was not saved', not [r for r in records(a, Z) if r[0] == 'bad.' + Z])
check('PTR by IP address and hostname without dot', a.j('zones.php', 'createrecord', {'name': '192.0.2.40', 'type': 'PTR', 'content': 'host40.example', 'ttl': '300', 'disabled': '0'}, zoneid=REV4))
expect('... stored under the reverse name, hostname made absolute', ('40.2.0.192.in-addr.arpa.', 'PTR', 'host40.example.') in records(a, REV4, 'PTR'))
check('IPv6 PTR by address', a.j('zones.php', 'createrecord', {'name': '2001:db8::40', 'type': 'PTR', 'content': 'host40.example.', 'ttl': '300', 'disabled': '0'}, zoneid=REV6))
expect('... stored under the nibble name', ('0.4.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.' + REV6, 'PTR', 'host40.example.') in records(a, REV6, 'PTR'))
check('PTR for an address outside the zone refused', a.j('zones.php', 'createrecord', {'name': '198.51.100.1', 'type': 'PTR', 'content': 'x.example', 'ttl': '300', 'disabled': '0'}, zoneid=REV4), 'ERROR')
p40 = next(x for x in a.j('zones.php', 'listrecords', zoneid=REV4).get('Records', []) if x['name'] == '40.2.0.192.in-addr.arpa.')
check('edit PTR: new address typed as IP', a.j('zones.php', 'editrecord', {'id': p40['id'], 'name': '192.0.2.41', 'type': 'PTR', 'content': 'host41.example',
                                                                        'ttl': '300', 'disabled': '0'}, zoneid=REV4))
ptrs = records(a, REV4, 'PTR')
expect('... moved to the new reverse name', ('41.2.0.192.in-addr.arpa.', 'PTR', 'host41.example.') in ptrs and not [r for r in ptrs if r[0].startswith('40.')], ptrs)
for zone in (REV4, REV6):  # later checks expect only the PTRs made by "Set PTR"
    for x in a.j('zones.php', 'listrecords', zoneid=zone).get('Records', []):
        if x['type'] == 'PTR' and x['content'] in ('host40.example.', 'host41.example.'):
            check('remove test PTR ' + x['name'], a.j('zones.php', 'deleterecord', {'id': x['id']}, zoneid=zone))
check('CNAME in the reverse zone', a.j('zones.php', 'createrecord', {'name': '13', 'type': 'CNAME', 'content': 'elsewhere.example.', 'ttl': '300', 'disabled': '0'}, zoneid=REV4))
check('A record with PTR that PowerDNS refuses (CNAME there)', a.j('zones.php', 'createrecord', {'name': 'cn', 'type': 'A', 'content': '192.0.2.13', 'ttl': '300', 'disabled': '0', 'setptr': '1'}, zoneid=Z))
expect('... the A record is saved anyway', ('cn.' + Z, 'A', '192.0.2.13') in records(a, Z))
mail = next(x for x in a.j('zones.php', 'listrecords', zoneid=Z).get('Records', []) if x['name'] == 'mail.' + Z and x['type'] == 'A')
check('change the address of a record with PTR', a.j('zones.php', 'editrecord', {'id': mail['id'], 'name': mail['name'], 'type': 'A', 'content': '192.0.2.12',
                                                                              'ttl': '300', 'disabled': '0', 'setptr': '1'}, zoneid=Z))
soa_after = [r[2] for r in records(a, REV4, 'SOA')]
expect('reverse zone serial raised by PTR changes', soa_before != soa_after, soa_after)
expect('... new PTR set, old PTR removed', records(a, REV4, 'PTR') == [('12.2.0.192.in-addr.arpa.', 'PTR', 'mail.smoketest.example.')], records(a, REV4, 'PTR'))
expect('IPv6 PTR created', records(a, REV6, 'PTR') == [('1.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.0.' + REV6, 'PTR', 'v6.smoketest.example.')], records(a, REV6, 'PTR'))
expect('TXT is quoted', ('smoketest.example.', 'TXT', '"v=spf1 -all"') in records(a, Z))
recs = check('list records (sorted)', a.j('zones.php', 'listrecords', zoneid=Z, jtSorting='type ASC'))
check('filter records', a.j('zones.php', 'listrecords', {'label': 'www', 'type': 'A'}, zoneid=Z))
www = next(x for x in recs.get('Records', []) if x['name'].startswith('www.'))
e = check('edit record', a.j('zones.php', 'editrecord', {'id': www['id'], 'name': www['name'], 'type': 'A', 'content': '192.0.2.20',
                                                          'ttl': '600', 'disabled': '1', 'setptr': '0'}, zoneid=Z))
check('delete record', a.j('zones.php', 'deleterecord', {'id': e['Record']['id']}, zoneid=Z))
exported = check('export zone', a.j('zones.php', 'export', zoneid=Z))
expect('... export contains the zone with its SOA', ' SOA ' in ((exported.get('Record') or {}).get('zone') or '').replace('\t', ' '))
check('update zone', a.j('zones.php', 'update', {'id': Z, 'account': 'admin'}))
check('clone zone', a.j('zones.php', 'clone', {'sourcename': Z, 'destname': CLONE.rstrip('.'), 'kind': 'Master'}))
cr = [(n, t) for n, t, c in records(a, CLONE)]
clone_soa = [r[2] for r in records(a, CLONE, 'SOA')]
expect('clone keeps its own SOA (not the one of the source)', len(clone_soa) == 1 and 'smoketest' not in clone_soa[0], clone_soa)
expect('clone has the records of the source', ('mail.' + CLONE, 'A') in cr and (CLONE, 'MX') in cr and cr.count((CLONE, 'SOA')) == 1, cr)
check('zone list for forms', a.j('zones.php', 'formzonelist'))
check('create slave zone', a.j('zones.php', 'create', {'name': SLAVE, 'kind': 'Slave', 'masters': '192.0.2.53, 192.0.2.54'}))
check('list slave zones', a.j('zones.php', 'listslaves'))
check('change slave masters', a.j('zones.php', 'update', {'id': SLAVE, 'masters': '192.0.2.55'}))

# reverse zones for prefixes
NS2 = ['ns1.example.com.', 'ns2.example.com.']
rz = check('reverse zones for two prefixes', a.j('zones.php', 'createreverse', {
    'prefixes': '198.51.100.0/23\n2001:db8:100::/47', 'kind': 'Master', 'account': 'admin', 'nameserver[]': NS2}))
expect('... all four zones created', sorted(rz.get('Record', {}).get('created', [])) == sorted(REVP), rz)
expect('... with the given nameservers', sorted(r[2] for r in records(a, REVP[0], 'NS')) == NS2)
rz = check('reverse zones again: existing ones left alone', a.j('zones.php', 'createreverse', {
    'prefixes': '198.51.100.0/24, 198.51.101.0/24', 'kind': 'Master', 'nameserver[]': NS2}))
expect('... nothing created, two skipped', rz.get('Record', {}).get('created') == [] and len(rz['Record']['skipped']) == 2, rz)
for bad in ('198.51.100.5/24', '198.51.100.0/25', '10.0.0.0/7 nonsense', '2001:db8::/129'):
    check('reverse zones refused: ' + bad, a.j('zones.php', 'createreverse', {'prefixes': bad, 'kind': 'Master', 'nameserver[]': NS2}), 'ERROR')

# RIPE resources, against the stand-in in tests/ripe-mock (RIPE_MOCK=1); never the real RIPE Database
def ripe_rows(client, **data):
    """The RIPE table: one row per prefix."""
    return {r['id']: r for r in client.j('zones.php', 'riperesources', data).get('Records', [])}


def ripe_zones(client, prefix):
    """The reverse zones of one prefix (the child table)."""
    return {r['id']: r for r in client.j('zones.php', 'ripezones', prefix=prefix).get('Records', [])}


if os.environ.get('RIPE_MOCK'):
    for o in a.j('zones.php', 'ripeorgs').get('Records', []):
        a.j('zones.php', 'ripeorgdelete', {'handle': o['handle']})
    check('RIPE: refresh refused without organisations', a.j('zones.php', 'riperefresh'), 'ERROR')
    for bad in ('EXAMPLE1', 'ORG-EXAMPLE1-ARIN', 'ORG-NOPE1-RIPE'):
        check('RIPE: organisation refused: ' + bad, a.j('zones.php', 'ripeorgadd', {'handle': bad}), 'ERROR')
    org = check('RIPE: add organisation (lower case is fine)', a.j('zones.php', 'ripeorgadd', {'handle': 'org-example1-ripe'}))
    expect('... saved upper case, with its name from RIPE', org.get('Record') == {'handle': 'ORG-EXAMPLE1-RIPE', 'name': 'Example Organisation 1'}, org)
    check('RIPE: same organisation again refused', a.j('zones.php', 'ripeorgadd', {'handle': 'ORG-EXAMPLE1-RIPE'}), 'ERROR')
    check('RIPE: second organisation, holding nothing', a.j('zones.php', 'ripeorgadd', {'handle': 'ORG-EXAMPLE2-RIPE'}))
    expect('RIPE: both organisations listed', len(a.j('zones.php', 'ripeorgs').get('Records', [])) == 2)
    st = check('RIPE: status before the first refresh', a.j('zones.php', 'ripestatus'))
    expect('... not fetched yet', st.get('Record', {}).get('fetched') == 0, st)
    check('RIPE: refresh', a.j('zones.php', 'riperefresh'))
    rows = ripe_rows(a)
    expect('RIPE: one row per prefix; the assignment without a RIPE NCC maintainer left out', sorted(rows) == sorted([
        '198.51.100.0/23', '198.18.0.0/23', '198.18.2.0/24', '198.19.0.0/24', '198.19.1.0/25', '2001:db8:100::/47']), sorted(rows))
    summary = {p: (r['zones'], r['onserver'], r['delegated'], r['state']) for p, r in rows.items()}
    want_summary = {
        '198.51.100.0/23': (2, 2, 1, '1× Not delegated in RIPE, 1× OK'),
        '198.18.0.0/23': (2, 0, 0, '2× Not on this server, not delegated in RIPE'),
        '198.18.2.0/24': (1, 0, 0, 'Not on this server, not delegated in RIPE'),
        '198.19.0.0/24': (1, 0, 1, 'Delegated in RIPE, but not on this server'),
        '2001:db8:100::/47': (2, 2, 2, '1× Nameservers in RIPE differ from the NS records, 1× OK'),
    }
    expect('RIPE: summary per prefix', {p: summary[p] for p in want_summary} == want_summary, summary)
    expect('RIPE: /25 shown as not supported', rows['198.19.1.0/25']['state'].endswith('(RFC 2317), not supported') and rows['198.19.1.0/25']['zones'] == 0,
           rows['198.19.1.0/25'])
    expect('RIPE: prefixes of the missing zones, for "Add"', rows['198.18.0.0/23']['missing'] == ['198.18.0.0/24', '198.18.1.0/24'], rows['198.18.0.0/23'])
    zones = {}
    for p in rows:
        zones.update(ripe_zones(a, p))
    want = {
        '100.51.198.in-addr.arpa.': 'OK',
        '101.51.198.in-addr.arpa.': 'Not delegated in RIPE',
        '0.18.198.in-addr.arpa.': 'Not on this server, not delegated in RIPE',
        '1.18.198.in-addr.arpa.': 'Not on this server, not delegated in RIPE',
        '2.18.198.in-addr.arpa.': 'Not on this server, not delegated in RIPE',
        '0.19.198.in-addr.arpa.': 'Delegated in RIPE, but not on this server',
        '0.0.1.0.8.b.d.0.1.0.0.2.ip6.arpa.': 'Nameservers in RIPE differ from the NS records',
        '1.0.1.0.8.b.d.0.1.0.0.2.ip6.arpa.': 'OK',
    }
    got = {k: r['state'] for k, r in zones.items() if k in want}
    expect('RIPE: check per reverse zone (after a 429 from RIPE for one of them)', got == want, got)
    expect('RIPE: zones of one prefix only', sorted(ripe_zones(a, '198.18.0.0/23')) == ['0.18.198.in-addr.arpa.', '1.18.198.in-addr.arpa.'])
    expect('RIPE: only problems: every prefix has one', set(ripe_rows(a, problems='1')) == set(rows))
    st = a.j('zones.php', 'ripestatus').get('Record', {})
    expect('RIPE: fetch time stored', st.get('fetched', 0) > 0 and st.get('orgs') == 2, st)
    check('RIPE: add the missing zone that RIPE delegates', a.j('zones.php', 'createreverse', {
        'prefixes': rows['198.19.0.0/24']['missing'][0], 'kind': 'Master', 'nameserver[]': NS2}))
    expect('... now OK without a new refresh (server side is live)', ripe_rows(a).get('198.19.0.0/24', {}).get('state') == 'OK')
    expect('... and no longer in "only problems"', '198.19.0.0/24' not in ripe_rows(a, problems='1'))
    check('delete zone 0.19.198.in-addr.arpa.', a.j('zones.php', 'delete', {'id': '0.19.198.in-addr.arpa.'}))
    check('RIPE: remove organisation', a.j('zones.php', 'ripeorgdelete', {'handle': 'ORG-EXAMPLE1-RIPE'}))
    expect('... its prefixes are no longer shown', ripe_rows(a) == {})
    check('RIPE: remove the other organisation', a.j('zones.php', 'ripeorgdelete', {'handle': 'ORG-EXAMPLE2-RIPE'}))
else:
    print('skip RIPE resources (needs RIPE_MOCK=1 and the stack from tests/ripe-mock/compose.yml)')

# move records from the parent zone when a zone is split off
def ptr_label(ip, zone):
    return ipaddress.ip_address(ip).reverse_pointer[:-len(zone)]


check('/48 reverse zone', a.j('zones.php', 'createreverse', {'prefixes': '2001:db8:200::/48', 'kind': 'Master', 'nameserver[]': NS2}))
for ip, host in (('2001:db8:200:100::1', 'in56.example.'), ('2001:db8:200:200::1', 'out56.example.')):
    check('PTR in the /48 for ' + ip, a.j('zones.php', 'createrecord', {'name': ptr_label(ip, P48), 'type': 'PTR', 'content': host, 'ttl': '300', 'disabled': '0'}, zoneid=P48))
check('delegation NS for the /56 in the /48', a.j('zones.php', 'createrecord', {'name': P56[:-len(P48) - 1], 'type': 'NS', 'content': 'ns.customer.example.', 'ttl': '300', 'disabled': '0'}, zoneid=P48))
rz = check('split off a /56, moving its records', a.j('zones.php', 'createreverse', {
    'prefixes': '2001:db8:200:100::/56', 'kind': 'Master', 'nameserver[]': NS2, 'moverecords': '1'}))
expect('... reported as 1 record moved from the /48', rz.get('Record', {}).get('moved') == [P56 + ': 1 from ' + P48], rz)
expect('... the PTR is now in the /56', [r[2] for r in records(a, P56, 'PTR')] == ['in56.example.'])
p48 = records(a, P48)
expect('... and no longer in the /48; the other PTR and the delegation NS stay',
       [r[2] for r in p48 if r[1] == 'PTR'] == ['out56.example.'] and (P56, 'NS', 'ns.customer.example.') in p48, p48)
check('A record under a future subzone', a.j('zones.php', 'createrecord', {'name': 'host.sub', 'type': 'A', 'content': '192.0.2.30', 'ttl': '300', 'disabled': '0'}, zoneid=Z))
check('create subzone with "move records"', a.j('zones.php', 'create', {'name': SUB, 'kind': 'Master', 'account': 'admin', 'template': 'None',
                                                                         'nameserver[]': NS2, 'moverecords': '1'}))
expect('... the A record moved into the subzone', ('host.' + SUB, 'A', '192.0.2.30') in records(a, SUB)
       and not [r for r in records(a, Z) if r[0] == 'host.' + SUB])

# users
check('create user', a.j('users.php', 'create', {'emailaddress': CUST, 'password': 'Customer-test-123', 'isadmin': '0'}))
check('list users', a.j('users.php', 'list'))
check('user options', a.j('users.php', 'listoptions'))
uid = next(u['id'] for u in a.j('users.php', 'list')['Records'] if u['emailaddress'] == CUST)
check('update user', a.j('users.php', 'update', {'id': uid, 'isadmin': '0', 'password': 'Customer-test-456'}))
check('give clone to customer', a.j('zones.php', 'update', {'id': CLONE, 'account': CUST}))

# non-admin user
k = Client()
expect('login customer', k.login(CUST, 'Customer-test-456'))
names = [z['name'] for z in k.j('zones.php', 'list').get('Records', [])]
expect('customer only sees own zone', names == [CLONE], names)
check('customer: records of own zone', k.j('zones.php', 'listrecords', zoneid=CLONE))
check('customer: A record with PTR, reverse zone belongs to admin', k.j('zones.php', 'createrecord', {'name': 'cust', 'type': 'A', 'content': '192.0.2.77', 'ttl': '300', 'disabled': '0', 'setptr': '1'}, zoneid=CLONE))
expect('... A record saved, no PTR in the admin\'s zone', ('cust.' + CLONE, 'A', '192.0.2.77') in records(k, CLONE)
       and not [r for r in records(a, REV4, 'PTR') if r[0].startswith('77.')])
check('customer: records of other zone refused', k.j('zones.php', 'listrecords', zoneid=Z), 'ERROR')
check('customer: export of other zone refused', k.j('zones.php', 'export', zoneid=Z), 'ERROR')
check('customer: edit other zone refused', k.j('zones.php', 'createrecord', {'name': 'x', 'type': 'A', 'content': '192.0.2.8'}, zoneid=Z), 'ERROR')
check('customer: users.php refused', k.j('users.php', 'list'), 'ERROR')
check('customer: create zone refused', k.j('zones.php', 'create', {'name': 'no.example.', 'kind': 'Master'}), 'ERROR')
check('customer: reverse zones refused', k.j('zones.php', 'createreverse', {'prefixes': '203.0.113.0/24', 'kind': 'Master', 'nameserver[]': ['ns1.example.com.']}), 'ERROR')
for act in ('ripeorgs', 'riperesources', 'ripezones', 'riperefresh'):
    check('customer: RIPE ' + act + ' refused', k.j('zones.php', act), 'ERROR')
check('customer: add RIPE organisation refused', k.j('zones.php', 'ripeorgadd', {'handle': 'ORG-EXAMPLE1-RIPE'}), 'ERROR')
check('customer: clone zone refused', k.j('zones.php', 'clone', {'sourcename': CLONE, 'destname': 'no.example', 'kind': 'Master'}), 'ERROR')
good = k.csrf
k.csrf = 'wrong'
k.j('zones.php', 'createrecord', {'name': 'csrf', 'type': 'A', 'content': '192.0.2.9'}, zoneid=CLONE)
k.csrf = good
expect('no record created without a valid csrf token', not [r for r in records(k, CLONE) if r[0].startswith('csrf.')])

# change password through the form (csrf token taken from the page)
tok = re.search(r'name="csrf-token" value="([^"]+)"', k.req('index.php'))
k.req('index.php', {'formname': 'changepwform', 'username': CUST, 'password': 'Customer-test-789',
                    'password2': 'Customer-test-789', 'csrf-token': tok.group(1) if tok else ''})
expect('change password through form', Client().login(CUST, 'Customer-test-789'))
check('same page works after the password change (new csrf token)', k.j('zones.php', 'createrecord', {'name': 'afterpw', 'type': 'A', 'content': '192.0.2.78', 'ttl': '300', 'disabled': '0'}, zoneid=CLONE))
check('admin sets a password that starts with $6$', a.j('users.php', 'update', {'id': uid, 'isadmin': '0', 'password': '$6$Customer-test'}))
expect('... and the user can log in with it', Client().login(CUST, '$6$Customer-test'))
check('admin sets the password back', a.j('users.php', 'update', {'id': uid, 'isadmin': '0', 'password': 'Customer-test-789'}))

# auto-login ("remember me", needs NSEDIT_SECRET)
if env.get('NSEDIT_SECRET'):
    al = Client()
    al.login(CUST, 'Customer-test-789', autologin='1')
    cookie = [c.value for c in al.jar if c.name == 'NSEDIT_AUTOLOGIN']
    al2 = Client('NSEDIT_AUTOLOGIN=' + cookie[0]) if cookie else Client()
    al2.req('index.php')
    expect('auto-login with encrypted cookie', bool(cookie) and al2.j('zones.php', 'list').get('Result') == 'OK')
    al3 = Client('NSEDIT_AUTOLOGIN=enc%3Aaaaa%3Abbbb')
    al3.req('index.php')
    expect('forged auto-login cookie refused', al3.j('zones.php', 'list').get('Result') != 'OK')

# logs
check('list logs', a.j('logs.php', 'list'))
check('filter logs', a.j('logs.php', 'list', {'user': 'admin', 'entry': 'zone'}))

# clean up
if not os.environ.get('KEEP'):
    for z in [CLONE, SLAVE, REV4, REV6, SUB, Z, P56, P48] + REVP:
        check('delete zone ' + z, a.j('zones.php', 'delete', {'id': z}))
    check('delete user', a.j('users.php', 'delete', {'id': uid}))
a.req('index.php', get={'logout': 1})
expect('logout', 'loginform' in a.req('index.php'))

print('\nFAILURES:', fails)
sys.exit(1 if fails else 0)

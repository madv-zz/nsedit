<?php
# Stand-in for the RIPE Database REST API in the tests (php -S 0.0.0.0:8000 router.php), so CI
# never queries the real RIPE Database. Only documentation and benchmark address space
# (RFC 5737, RFC 3849, RFC 2544) and example names.
#
# ORG-EXAMPLE1-RIPE holds:
#   198.51.100.0/23     ALLOCATED PA     zones made by the smoke test; .100 delegated, .101 not
#   198.18.0.0-2.255    ALLOCATED PA     not one CIDR block: a /23 and a /24, nothing delegated
#   198.19.0.0/24       ASSIGNED PI      delegated, but not on the server
#   198.19.1.0/25       ASSIGNED PI      longer than /24: not supported
#   198.51.100.0/24     ASSIGNED PA      made by the LIR itself (no RIPE NCC maintainer): left out
#   2001:db8:100::/47   ALLOCATED-BY-RIR zones made by the smoke test; one with other nameservers
# ORG-EXAMPLE2-RIPE exists but holds nothing. Every other organisation does not exist.
# Every second lookup of 101.51.198.in-addr.arpa gets 429 Too Many Requests, like the real RIPE
# Database when asked too much at once: nsedit must try again.

function obj($type, $attrs) {
    $a = array();
    foreach ($attrs as $pair) {
        $a[] = array('name' => $pair[0], 'value' => $pair[1]);
    }
    return array('type' => $type, 'attributes' => array('attribute' => $a));
}

function answer($code, $objects = array()) {
    http_response_code($code);
    header('Content-Type: application/json');
    echo json_encode($code == 200 ? array('objects' => array('object' => $objects))
        : array('errormessages' => array('errormessage' => array(array('severity' => 'Error', 'text' => 'Not found')))));
    exit;
}

$orgs = array('ORG-EXAMPLE1-RIPE' => 'Example Organisation 1', 'ORG-EXAMPLE2-RIPE' => 'Example Organisation 2');
$hm = array('mnt-by', 'RIPE-NCC-HM-MNT');
$end = array('mnt-by', 'RIPE-NCC-END-MNT');
$lir = array('mnt-by', 'EXAMPLE-MNT');
$org1 = array('org', 'ORG-EXAMPLE1-RIPE');
$resources = array(
    obj('inetnum', array(array('inetnum', '198.51.100.0 - 198.51.101.255'), array('netname', 'EXAMPLE-NET-1'), $org1, array('status', 'ALLOCATED PA'), $lir, $hm)),
    obj('inetnum', array(array('inetnum', '198.18.0.0 - 198.18.2.255'), array('netname', 'EXAMPLE-NET-2'), $org1, array('status', 'ALLOCATED PA'), $hm, $lir)),
    obj('inetnum', array(array('inetnum', '198.19.0.0 - 198.19.0.255'), array('netname', 'EXAMPLE-PI-1'), $org1, array('status', 'ASSIGNED PI'), $lir, $end)),
    obj('inetnum', array(array('inetnum', '198.19.1.0 - 198.19.1.127'), array('netname', 'EXAMPLE-PI-2'), $org1, array('status', 'ASSIGNED PI'), $end)),
    obj('inetnum', array(array('inetnum', '198.51.100.0 - 198.51.100.255'), array('netname', 'EXAMPLE-CUSTOMER'), $org1, array('status', 'ASSIGNED PA'), $lir)),
    obj('inet6num', array(array('inet6num', '2001:db8:100::/47'), array('netname', 'EXAMPLE-NET-6'), $org1, array('status', 'ALLOCATED-BY-RIR'), $lir, $hm)),
);
$ns = array(array('nserver', 'ns1.example.com'), array('nserver', 'ns2.example.com'));
$domains = array(
    '100.51.198.in-addr.arpa' => $ns,
    '0.19.198.in-addr.arpa' => $ns,
    '0.0.1.0.8.b.d.0.1.0.0.2.ip6.arpa' => array(array('nserver', 'ns9.example.net'), array('nserver', 'ns2.example.com')),
    '1.0.1.0.8.b.d.0.1.0.0.2.ip6.arpa' => array(array('nserver', 'NS1.example.com.'), array('nserver', 'ns2.example.com 192.0.2.53')),
);

$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
parse_str((string) parse_url($_SERVER['REQUEST_URI'], PHP_URL_QUERY), $query);

if (preg_match('#^/ripe/organisation/([^/]+)$#', $path, $m)) {
    $h = urldecode($m[1]);
    if (!isset($orgs[$h])) answer(404);
    answer(200, array(obj('organisation', array(array('organisation', $h), array('org-name', $orgs[$h])))));
}
if (preg_match('#^/ripe/domain/([^/]+)$#', $path, $m)) {
    $d = strtolower(urldecode($m[1]));
    if ($d == '101.51.198.in-addr.arpa') {
        $flag = sys_get_temp_dir() . '/ripe-mock-429';
        if (!file_exists($flag)) {
            touch($flag);
            header('Retry-After: 1');
            answer(429);
        }
        unlink($flag);
    }
    if (!isset($domains[$d])) answer(404);
    answer(200, array(obj('domain', array_merge(array(array('domain', $d)), $domains[$d]))));
}
if ($path == '/search.json' && ($query['inverse-attribute'] ?? '') == 'org') {
    if (($query['query-string'] ?? '') == 'ORG-EXAMPLE1-RIPE') answer(200, $resources);
    answer(404);
}
answer(404);

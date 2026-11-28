<?php
# RIPE resources: which prefixes the RIPE NCC issued to one or more organisations, and whether the
# RIPE Database delegates their reverse zones. Uses only the public RIPE Database REST API, so no
# API key is needed. The organisation handles and the fetched result are stored in the nsedit
# database (table settings); the result is kept until an admin presses "Refresh from RIPE".

# Base URL of the RIPE Database REST API. Only changed for tests (a mock server).
function ripe_api_url() {
    global $ripe_api_url;
    return rtrim(isset($ripe_api_url) && $ripe_api_url !== '' ? $ripe_api_url : 'https://rest.db.ripe.net', '/');
}

# --- settings in the nsedit database ---

function settings_db() {
    $db = get_db();
    # databases made before this feature do not have the table yet
    $db->exec('CREATE TABLE IF NOT EXISTS settings (name VARCHAR PRIMARY KEY, value TEXT NOT NULL)');
    return $db;
}

function setting_get($name, $default = null) {
    $q = settings_db()->prepare('SELECT value FROM settings WHERE name = ?');
    $q->bindValue(1, $name, SQLITE3_TEXT);
    $row = $q->execute()->fetchArray(SQLITE3_ASSOC);
    if ($row === false) {
        return $default;
    }
    $v = json_decode($row['value'], true);
    return $v === null ? $default : $v;
}

function setting_set($name, $value) {
    $q = settings_db()->prepare('INSERT OR REPLACE INTO settings (name, value) VALUES (?, ?)');
    $q->bindValue(1, $name, SQLITE3_TEXT);
    $q->bindValue(2, json_encode($value), SQLITE3_TEXT);
    $q->execute();
}

# Organisation handles: array(handle => organisation name)
function ripe_orgs() {
    $orgs = setting_get('ripe_orgs', array());
    return is_array($orgs) ? $orgs : array();
}

# --- RIPE Database REST API ---

function ripe_curl_handle($url) {
    $version = trim((string) @file_get_contents(__DIR__ . '/../VERSION'));
    $ch = curl_init($url);
    curl_setopt_array($ch, array(
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_HTTPHEADER     => array('Accept: application/json'),
        CURLOPT_USERAGENT      => 'nsedit/' . ($version !== '' ? $version : 'dev'),
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
    ));
    return $ch;
}

# Answer of one curl handle: array(HTTP status, decoded JSON or null). Status 0 = no answer.
function ripe_curl_result($ch, $body) {
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $json = is_string($body) ? json_decode($body, true) : null;
    return array($code, is_array($json) ? $json : null);
}

# GET one URL. Throws an exception when RIPE does not answer with 200 or 404.
function ripe_get($path) {
    $ch = ripe_curl_handle(ripe_api_url() . $path);
    $body = curl_exec($ch);
    $err = curl_error($ch);
    list($code, $json) = ripe_curl_result($ch, $body);
    if ($code != 200 && $code != 404) {
        throw new Exception('RIPE Database not reachable: ' . ($code ? "HTTP $code" : $err));
    }
    return array($code, $json);
}

# The objects in a RIPE answer as a list of array(type, array(attribute name => list of values)).
function ripe_objects($json) {
    $ret = array();
    foreach ($json['objects']['object'] ?? array() as $o) {
        $attrs = array();
        foreach ($o['attributes']['attribute'] ?? array() as $a) {
            $attrs[strtolower($a['name'] ?? '')][] = (string) ($a['value'] ?? '');
        }
        $ret[] = array((string) ($o['type'] ?? ''), $attrs);
    }
    return $ret;
}

function ripe_valid_handle($handle) {
    return (bool) preg_match('/^ORG-[A-Z0-9][A-Z0-9-]*-RIPE$/', $handle);
}

# The name of an organisation in the RIPE Database, or false when it does not exist.
function ripe_org_name($handle) {
    list($code, $json) = ripe_get('/ripe/organisation/' . rawurlencode($handle));
    if ($code != 200) {
        return false;
    }
    foreach (ripe_objects($json) as $o) {
        if ($o[0] == 'organisation') {
            return $o[1]['org-name'][0] ?? $handle;
        }
    }
    return false;
}

# An IPv4 range "a - b" as a list of CIDR prefixes (a range need not be one block).
function ipv4_range_to_cidrs($range) {
    $parts = array_map('trim', explode('-', $range));
    if (count($parts) != 2) {
        return array();
    }
    $start = ip2long($parts[0]);
    $end = ip2long($parts[1]);
    if ($start === false || $end === false || $start > $end) {
        return array();
    }
    $ret = array();
    while ($start <= $end) {
        # the largest block that starts at $start and does not go past $end
        $bits = 0;
        while ($bits < 32 && ($start & ((1 << ($bits + 1)) - 1)) == 0 && $start + (1 << ($bits + 1)) - 1 <= $end) {
            $bits++;
        }
        $ret[] = long2ip($start) . '/' . (32 - $bits);
        $start += 1 << $bits;
    }
    return $ret;
}

# Resources the RIPE NCC issued to an organisation: list of array(prefix, status, netname).
# Assignments an LIR made itself carry the same org but not a RIPE NCC maintainer: left out.
function ripe_org_resources($handle) {
    list($code, $json) = ripe_get('/search.json?' . implode('&', array(
        'query-string=' . rawurlencode($handle), 'inverse-attribute=org',
        'type-filter=inetnum', 'type-filter=inet6num',
        'flags=no-referenced', 'flags=no-irt', 'source=RIPE')));
    if ($code == 404) {
        return array();  # RIPE answers 404 when nothing matches
    }
    $ret = array();
    foreach (ripe_objects($json) as list($type, $a)) {
        if (!array_intersect($a['mnt-by'] ?? array(), array('RIPE-NCC-HM-MNT', 'RIPE-NCC-END-MNT'))) {
            continue;
        }
        if ($type == 'inetnum') {
            $prefixes = ipv4_range_to_cidrs($a['inetnum'][0] ?? '');
        } elseif ($type == 'inet6num') {
            $prefixes = array(strtolower($a['inet6num'][0] ?? ''));
        } else {
            continue;
        }
        foreach ($prefixes as $p) {
            $ret[] = array($p, $a['status'][0] ?? '', $a['netname'][0] ?? '');
        }
    }
    return $ret;
}

# Look up the domain objects of many reverse zones at once, a few requests in parallel. The RIPE
# Database answers 429 (Too Many Requests) to more than about four at a time: those are tried
# again after a pause. Returns array(zone => list of nameservers, an empty list when not
# delegated, or null when the lookup failed).
function ripe_domains($zones, $parallel = 4, $attempts = 5) {
    $ret = array();
    $todo = $zones;
    for ($attempt = 1; $todo && $attempt <= $attempts; $attempt++) {
        $retry = array();
        $wait = 0;
        foreach (array_chunk($todo, $parallel) as $chunk) {
            $mh = curl_multi_init();
            $handles = array();
            foreach ($chunk as $zone) {
                $ch = ripe_curl_handle(ripe_api_url() . '/ripe/domain/' . rawurlencode(rtrim($zone, '.')));
                curl_setopt($ch, CURLOPT_HEADERFUNCTION, function ($ch, $line) use (&$wait) {
                    if (preg_match('/^Retry-After:\s*([0-9]+)/i', $line, $m)) {
                        $wait = max($wait, min((int) $m[1], 30));
                    }
                    return strlen($line);
                });
                curl_multi_add_handle($mh, $ch);
                $handles[$zone] = $ch;
            }
            do {
                $status = curl_multi_exec($mh, $running);
                if ($running) {
                    curl_multi_select($mh, 1.0);
                }
            } while ($running && $status == CURLM_OK);
            foreach ($handles as $zone => $ch) {
                list($code, $json) = ripe_curl_result($ch, curl_multi_getcontent($ch));
                if ($code == 404) {
                    $ret[$zone] = array();
                } elseif ($code == 200) {
                    $ns = array();
                    foreach (ripe_objects($json) as $o) {
                        foreach ($o[1]['nserver'] ?? array() as $n) {
                            $ns[] = ns_normalise(preg_split('/\s+/', trim($n))[0]);  # "ns.example.com 192.0.2.1"
                        }
                    }
                    $ret[$zone] = $ns;
                } else {
                    $ret[$zone] = null;
                    if ($code == 429 || $code == 0 || $code >= 500) {
                        $retry[] = $zone;
                    }
                }
                curl_multi_remove_handle($mh, $ch);
            }
            curl_multi_close($mh);
        }
        $todo = $retry;
        if ($todo && $attempt < $attempts) {
            sleep(max($wait, $attempt));
        }
    }
    return $ret;
}

function ns_normalise($ns) {
    return rtrim(strtolower($ns), '.');
}

# --- reverse zones ---

# The prefix a reverse zone covers: 2.0.192.in-addr.arpa. gives 192.0.2.0/24.
function reverse_zone_prefix($zone) {
    $zone = strtolower(rtrim($zone, '.'));
    if (string_ends_with($zone, '.in-addr.arpa')) {
        $labels = array_reverse(explode('.', substr($zone, 0, -strlen('.in-addr.arpa'))));
        $len = 8 * count($labels);
        return implode('.', array_pad($labels, 4, '0')) . "/$len";
    }
    if (string_ends_with($zone, '.ip6.arpa')) {
        $nibbles = implode('', array_reverse(explode('.', substr($zone, 0, -strlen('.ip6.arpa')))));
        $len = 4 * strlen($nibbles);
        $packed = @hex2bin(str_pad($nibbles, 32, '0'));
        return $packed === false ? false : inet_ntop($packed) . "/$len";
    }
    return false;
}

# Fetch everything from RIPE for the saved organisations and store it. Needs
# reverse_zones_for_prefix() from zones.php. Throws an exception when RIPE does not answer;
# the previously stored result is then kept.
function ripe_refresh($maxzones = 256) {
    $resources = array();
    $allzones = array();
    foreach (array_keys(ripe_orgs()) as $handle) {
        foreach (ripe_org_resources($handle) as list($prefix, $status, $netname)) {
            $zones = reverse_zones_for_prefix($prefix, $maxzones);
            $resources[] = array(
                'org' => $handle, 'prefix' => $prefix, 'status' => $status, 'netname' => $netname,
                'zones' => is_array($zones) ? $zones : array(),
                'error' => is_array($zones) ? '' : strip_tags(html_entity_decode($zones, ENT_QUOTES)),
            );
            if (is_array($zones)) {
                $allzones = array_merge($allzones, $zones);
            }
        }
    }
    $data = array(
        'fetched'   => time(),
        'resources' => $resources,
        'domains'   => ripe_domains(array_values(array_unique($allzones))),
    );
    setting_set('ripe_data', $data);
    return $data;
}

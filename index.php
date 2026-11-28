<?php

include_once('includes/config.inc.php');
include_once('includes/session.inc.php');
include_once('includes/misc.inc.php');

global $errormsg, $blocklogin;

$docroot = realpath($_SERVER['DOCUMENT_ROOT'] ?? '');
$authdbpath = realpath($authdb);
if ($docroot !== false && $authdbpath !== false && str_starts_with($authdbpath, $docroot . DIRECTORY_SEPARATOR)) {
    $blocklogin = TRUE;
    $errormsg = "You authdb is in your document root and probably downloadable. Please move it to a safe location!";
}

if (isset($_GET['logout']) or isset($_POST['logout'])) {
    logout();
    header("Location: index.php");
    exit(0);
}

if (!is_logged_in() and isset($_POST['formname']) and $_POST['formname'] === "loginform") {
    if (!try_login()) {
        $errormsg = "Error while trying to authenticate you\n";
    }
}

if (is_logged_in() and isset($_POST['formname']) and $_POST['formname'] === "changepwform") {
    if (!is_csrf_safe()) {
        $errormsg = "Invalid CSRF token, please try again.\n";
    } elseif (get_sess_user() == ($_POST['username'] ?? '')) {
        if (!update_user(get_sess_userid(), is_adminuser(), $_POST['password'] ?? '')) {
            $errormsg = "Unable to update password!\n";
        } else {
            # POST-redirect-GET: with a $secret the csrf token depends on the password hash,
            # so the page has to be rendered again to get the new token.
            header('Location: index.php?pwchanged=1');
            exit(0);
        }
    } else {
        $errormsg = "You can only update your own password!";
    }
}

?>
<!DOCTYPE html>
<html>
<head>
    <title>NSEdit!</title>
    <link href="vendor/jquery-ui/jquery-ui.min.css" rel="stylesheet" type="text/css"/>
    <link href="vendor/jtable/themes/metro/blue/jtable.min.css" rel="stylesheet" type="text/css"/>
    <link href="css/base.css" rel="stylesheet" type="text/css"/>
    <?php if ($menutype === 'horizontal') { ?>
    <link href="css/horizontal-menu.css" rel="stylesheet" type="text/css"/>
    <?php } ?>
    <link href="css/dark.css" rel="stylesheet" type="text/css"/>
    <script src="js/theme.js" type="text/javascript"></script>
    <script src="vendor/jquery/jquery.min.js" type="text/javascript"></script>
    <script src="vendor/jquery-ui/jquery-ui.min.js" type="text/javascript"></script>
    <script src="vendor/jtable/jquery.jtable.min.js" type="text/javascript"></script>
    <script src="js/jtable-fixes.js" type="text/javascript"></script>
    <script src="js/addclear/addclear.js" type="text/javascript"></script>
</head>

<?php
if (!is_logged_in()) {
?>
<body onload="document.getElementById('username').focus()">
<button type="button" id="themetoggle" class="theme-toggle">Theme: auto</button>
<div class="loginblock">
    <div class="logo">
        <img src="<?php echo $logo ?>" alt="Logo"/>
    </div>
    <div class="login">
        <?php if (isset($errormsg)) {
            echo '<span style="color: red">' . $errormsg . '</span><br />';
        }
        ?>
        <form action="index.php" method="post">
            <table>
                <tr>
                    <td class="label">Username:</td>
                    <td><input id="username" type="text" name="username"></td>
                </tr>
                <tr>
                    <td class="label">Password:</td>
                    <td><input type="password" name="password"></td>
                </tr>
                <?php
                if (isset($secret) && $secret) {
                ?>
                <tr>
                    <td class="label">Remember me:</td>
                    <td><input type="checkbox" name="autologin" value="1"></td>
                </tr>
                <?php
                }
                ?>
                <tr>
                    <td></td>
                    <td><input type="submit" name="submit" value="Log me in!" <?php if ($blocklogin === TRUE) { echo "disabled"; }; ?>></td>
                </tr>
            </table>
            <input type="hidden" name="formname" value="loginform">
        </form>
    </div>
</div>
</body>
</html>

<?php
exit(0);
}

if ($blocklogin === TRUE) {

       echo "<h2>There is an error in your config!</h2>";
       echo "<a href=\"index.php\">Refresh</a>";
       exit(0);
}

?>
<body>
<div id="wrap">
    <div id="dnssecinfo">
    </div>
    <div id="clearlogs" style="display: none;">
        Are you sure you want to clear the current logs? Maybe download them
        first<?php if($allowrotatelogs) { ?>, or use "Rotate logs" to save
        them on the server<?php } ?>?
    </div>
    <div id="rotatelogs" style="display: none;">
        Are you sure you want to rotate the current logs?
    </div>
    <div id="searchlogs" style="display: none; text-align: right;">
        <table border="0">
        <tr><td>User:</td><td><input type="text" id ="searchlogs-user"><br></td></tr>
        <tr><td>Log Entry:</td><td><input type="text" id ="searchlogs-entry"></td></tr>
        </table>
    </div>
    <div id="searchzone" style="display: none; text-align: right;">
        <table border="0">
        <tr><td>Label:</td><td><input type="text" id ="searchzone-label"><br></td></tr>
        <tr><td>Type:</td><td style="text-align: left;"><select id="searchzone-type">
            <option value=""></option>
            <option value="A">A</option>
            <option value="AAAA">AAAA</option>
            <option value="CERT">CERT</option>
            <option value="CNAME">CNAME</option>
            <option value="ALIAS">ALIAS</option>
            <option value="LOC">LOC</option>
            <option value="MX">MX</option>
            <option value="NAPTR">NAPTR</option>
            <option value="NS">NS</option>
            <option value="PTR">PTR</option>
            <option value="SOA">SOA</option>
            <option value="SPF">SPF</option>
            <option value="SRV">SRV</option>
            <option value="SSHFP">SSHFP</option>
            <option value="TLSA">TLSA</option>
            <option value="CAA">CAA</option>
            <option value="TXT">TXT</option>
            <option value="SMIMEA">SMIMEA</option>
        </select><br></td></tr>
        <tr><td>Content:</td><td><input type="text" id ="searchzone-content"></td></tr>
        </table>
    </div>
    <div id="menu" class="jtable-main-container <?php if ($menutype === 'horizontal') { ?>horizontal<?php } ?>">
        <div class="jtable-title menu-title">
            <div class="jtable-title-text">
                NSEdit!
            </div>
        </div>
        <ul>
            <li><a href="#" id="zoneadmin">Zones</a></li>
            <?php if (is_adminuser()) { ?>
                <li><a href="#" id="useradmin">Users</a></li>
                <li><a href="#" id="logadmin">Logs</a></li>
                <li><a href="#" id="ripeadmin">RIPE</a></li>
            <?php } ?>
            <li><a href="#" id="aboutme">About me</a></li>
            <li><a href="#" id="themetoggle">Theme: auto</a></li>
            <li><a href="index.php?logout=1">Logout</a></li>
        </ul>
    </div>
    <?php if (isset($errormsg)) {
        echo '<span style="color: red">' . $errormsg . '</span><br />';
    } elseif (isset($_GET['pwchanged'])) {
        echo '<span style="color: green" id="pwchanged">Your password has been changed.</span><br />';
    }
    ?>
    <div id="zones">
        <?php if ($allowzoneadd === TRUE) { ?>
        <div style="display: none;" id="ImportZone"></div>
        <?php } ?>
        <?php if (is_adminuser()) { ?>
        <div style="display: none;" id="CloneZone"></div>
        <div style="display: none;" id="ReverseZones"></div>
        <div style="display: none;" id="reverseresult" title="Reverse zones"></div>
        <?php } ?>
        <div class="tables" id="MasterZones">
            <div class="searchbar" id="searchbar">
                <input type="text" id="domsearch" name="domsearch" placeholder="Search...."/>
            </div>
        </div>
        <div class="tables" id="SlaveZones"></div>
    </div>
    <?php if (is_adminuser()) { ?>
    <div id="users">
        <div class="tables" id="Users"></div>
    </div>
    <div id="logs">
        <div class="tables" id="Logs"></div>
        <?php if($allowrotatelogs) { ?>
        <br>Log entries being viewed:
        <select id="logfile">
        <option value="">(Current logs)</option>
        <?php
            $logfiles=listrotatedlogs();
            if($logfiles !== FALSE) {
                foreach ($logfiles as $filename) {
                    echo '<option value="' . $filename . '">' . str_replace(".json","",$filename) . "</option>\n";
                }
            }
        ?></select>
        <?php } else { ?>
        <input type="hidden" id="logfile" value="">
        <?php } ?>
    </div>
    <div id="ripe">
        <div class="tables" id="RipeOrgs"></div>
        <div class="tables" id="RipeResources"></div>
    </div>
    <?php } ?>

    <?php if (has_local_auth()) { ?>
    <div id="AboutMe">
        <div class="tables">
            <p>Hi <?php echo htmlspecialchars(get_sess_user(), ENT_QUOTES); ?>. You can change your password here.</p>

            <form action="index.php" method="POST">
                <table>
                    <tr>
                        <td class="label">Username:</td>
                        <td><input readonly value="<?php echo htmlspecialchars(get_sess_user(), ENT_QUOTES); ?>" id="username" type="text" name="username"></td>
                    </tr>
                    <tr>
                        <td class="label">Password:</td>
                        <td><input type="password" name="password" id="changepw1"></td>
                    </tr>
                    <tr>
                        <td class="label">Password again:</td>
                        <td><input type="password" name="password2" id="changepw2"></td>
                    </tr>
                    <tr>
                        <td></td>
                        <td><input type="submit" name="submit" id="changepwsubmit" value="Change password!"></td>
                    </tr>
                </table>
                <input type="hidden" name="formname" value="changepwform">
                <input type="hidden" name="csrf-token" value="<?php echo htmlspecialchars(CSRF_TOKEN, ENT_QUOTES); ?>">
                <input type="hidden" name="id" value="<?php echo get_sess_userid(); ?>">
            </form>
        </div>
    </div>
    <?php } ?>
</div>
<script type="text/javascript">
window.csrf_token = '<?php echo CSRF_TOKEN ?>';

$(document).ready(function () {
    function csrfSafeMethod(method) {
        // these HTTP methods do not require CSRF protection
        return (/^(GET|HEAD|OPTIONS|TRACE)$/.test(method));
    }
    $.ajaxSetup({
        beforeSend: function(xhr, settings) {
            if (!csrfSafeMethod(settings.type) && !this.crossDomain) {
                xhr.setRequestHeader("X-CSRF-Token", window.csrf_token);
            }
        }
    });
});

function displayDnssecIcon(zone) {
    if (zone.record.dnssec == true) {
        var $img = $('<img class="clickme" src="img/lock.png" title="DNSSec Info" />');
        $img.click(function () {
            $("#dnssecinfo").html("");
            $.each(zone.record.keyinfo, function ( i, val) {
                if (val.dstxt) {
                    $("#dnssecinfo").append("<p><h2>"+val.keytype+"</h2><pre>"+val.dstxt+"</pre></p>");
                }
            });
            $("#dnssecinfo").dialog({
                modal: true,
                title: "DS-records for "+zone.record.name,
                width: 'auto',
                buttons: {
                    Ok: function() {
                        $( this ).dialog( "close" );
                    }
                }
            });
        });
        return $img;
    } else {
        return '<img class="list" src="img/lock_open.png" title="DNSSec Disabled" />';
    }
}

function displayExportIcon(zone) {
    var $img = $('<img class="list clickme" src="img/export.png" title="Export zone" />');
    $img.click(function () {
        var $zexport = $.getJSON("zones.php?zoneid="+zone.record.id+"&action=export", function(data) {
            blob = new Blob([data.Record.zone], { type: 'text/plain' });
            var dl = document.createElement('a');
            dl.addEventListener('click', function(ev) {
                dl.href = URL.createObjectURL(blob);
                dl.download = zone.record.name+'.txt';
            }, false);

            if (document.createEvent) {
                var event = document.createEvent("MouseEvents");
                event.initEvent("click", true, true);
                dl.dispatchEvent(event);
            }
        });
    });
    return $img;
}

function displayContent(fieldName, zone) {
    return function(data) {
        if (typeof(zone) != 'undefined') {
            var rexp = new RegExp("(.*)"+zone);
            var label = rexp.exec(data.record[fieldName]);
            var lspan = $('<span>').text(label[1]);
            var zspan = $('<span class="lightgrey">').text(zone);
            return lspan.add(zspan);
        } else {
            var text = data.record[fieldName];
            if (typeof data.record[fieldName] == 'boolean') {
                text == false ? text = 'No' : text = 'Yes';
            }
            return $('<span>').text(text);
        }
    }
}

function getEpoch() {
    return Math.round(+new Date()/1000);
}

$(document).ready(function () {
    var $epoch = getEpoch();

    $('#SlaveZones').jtable({
        title: 'Slave Zones',
        paging: true,
        pageSize: 20,
        sorting: false,
        messages: {
            addNewRecord: 'Add new slave zone',
            editRecord: 'Edit slave zone',
            noDataAvailable: 'No slave zones found',
            deleteConfirmation: 'This slave zone will be deleted. Are you sure?'
        },
        openChildAsAccordion: true,
        actions: {
            listAction: 'zones.php?action=listslaves',
            updateAction: 'zones.php?action=update',
            <?php if (is_adminuser() or $allowzoneadd === TRUE) { ?>
            createAction: 'zones.php?action=create',
            deleteAction: 'zones.php?action=delete',
            <?php } ?>
        },
        fields: {
            id: {
                key: true,
                type: 'hidden'
            },
            name: {
                title: 'Domain',
                width: '8%',
                display: displayContent('name'),
                edit: false,
                inputClass: 'domain',
                listClass: 'domain'
            },
            dnssec: {
                title: 'DNSSEC',
                width: '3%',
                create: false,
                edit: false,
                display: displayDnssecIcon,
                listClass: 'dnssec'
            },
            <?php if (is_adminuser()) { ?>
            account: {
                title: 'Account',
                width: '8%',
                display: displayContent('account'),
                options: function(data) {
                    return 'users.php?action=listoptions&e='+$epoch;
                },
                defaultValue: 'admin',
                inputClass: 'account',
                listClass: 'account'
            },
            <?php } ?>
            kind: {
                create: true,
                type: 'hidden',
                list: false,
                defaultValue: 'Slave'
            },
            masters: {
                title: 'Masters',
                width: '20%',
                display: function(data) {
                    return $('<span>').text(data.record.masters.join('\n'));
                },
                input: function(data) {
                    var elem = $('<input type="text" name="masters">');
                    if (data && data.record) {
                        elem.attr('value', data.record.masters.join(','));
                    }
                    return elem;
                },
                inputClass: 'masters',
                listClass: 'masters'
            },
            serial: {
                title: 'Serial',
                width: '10%',
                display: displayContent('serial'),
                create: false,
                edit: false,
                inputClass: 'serial',
                listClass: 'serial'
            },
            records: {
                width: '5%',
                title: 'Records',
                paging: true,
                pageSize: 20,
                edit: false,
                create: false,
                display: function (zone) {
                    var $img = $('<img class="list" src="img/list.png" title="Records" />');
                    $img.click(function () {
                        $('#SlaveZones').jtable('openChildTable',
                            $img.closest('tr'), {
                                title: 'Records in ' + zone.record.name,
                                openChildAsAccordion: true,
                                actions: {
                                    listAction: 'zones.php?action=listrecords&zoneid=' + zone.record.id
                                },
                                fields: {
                                    name: {
                                        title: 'Label',
                                        width: '7%',
                                        display: displayContent('name'),
                                        listClass: 'name'
                                    },
                                    type: {
                                        title: 'Type',
                                        width: '2%',
                                        display: displayContent('type'),
                                        listClass: 'type'
                                    },
                                    content: {
                                        title: 'Content',
                                        width: '30%',
                                        display: displayContent('content'),
                                        listClass: 'content'
                                    },
                                    ttl: {
                                        title: 'TTL',
                                        width: '2%',
                                        display: displayContent('ttl'),
                                        listClass: 'ttl'
                                    },
                                    disabled: {
                                        title: 'Disabled',
                                        width: '2%',
                                        display: displayContent('disabled'),
                                        listClass: 'disabled'
                                    }
                                }
                            }, function (data) {
                                data.childTable.jtable('load');
                            })
                    });
                    return $img;
                }
            },
            exportzone: {
                title: '',
                width: '1%',
                create: false,
                edit: false,
                display: displayExportIcon,
                listClass: 'exportzone'
            }
        }
    });
    $('#MasterZones').jtable({
        title: 'Master/Native Zones',
        paging: true,
        pageSize: 20,
        messages: {
            addNewRecord: 'Add new zone',
            editRecord: 'Edit zone',
            noDataAvailable: 'No zones found',
            deleteConfirmation: 'This zone will be deleted. Are you sure?'
        },
        toolbar: {
            hoverAnimation: true,
            hoverAnimationDuration: 60,
            hoverAnimationEasing: undefined,
            items: [
                <?php if ($allowzoneadd === TRUE) { ?>
                {
                    icon: 'vendor/jtable/themes/metro/add.png',
                    text: 'Import a new zone',
                    click: function() {
                        $('#ImportZone').jtable('showCreateForm');
                    }
                },
                <?php } ?>
                <?php if (is_adminuser()) { ?>
                {
                    icon: 'vendor/jtable/themes/metro/add.png',
                    text: 'Clone a zone',
                    click: function() {
                        $('#CloneZone').jtable('showCreateForm');
                    }
                },
                {
                    icon: 'vendor/jtable/themes/metro/add.png',
                    text: 'Add reverse zones',
                    click: function() {
                        $('#ReverseZones').jtable('showCreateForm');
                    }
                },
                <?php } ?>
                ],
        },
        sorting: false,
        selecting: true,
        selectOnRowClick: true,
        selectionChanged: function (data) {
            var $selectedRows = $('#MasterZones').jtable('selectedRows');
            $selectedRows.each(function () {
                var zone = $(this).data('record');
                $('#MasterZones').jtable('openChildTable',
                    $(this).closest('tr'), {
                        title: 'Records in ' + zone.name,
                        messages: {
                            addNewRecord: 'Add to ' + zone.name,
                            noDataAvailable: 'No records for ' + zone.name
                        },
                        toolbar: {
                            items: [
                                {
                                    text: 'Search zone',
                                    click: function() {
                                        $("#searchzone").dialog({
                                            modal: true,
                                            title: "Search zone for ...",
                                            width: 'auto',
                                            buttons: {
                                                Search: function() {
                                                    $( this ).dialog( 'close' );
                                                    opentable.find('.jtable-title-text').text(opentableTitle + " (filtered)");
                                                    opentable.jtable('load', {
                                                        label: $('#searchzone-label').val(),
                                                        type: $('#searchzone-type').val(),
                                                        content: $('#searchzone-content').val()
                                                    });
                                                },
                                                Reset: function() {
                                                    $('#searchzone-label').val('');
                                                    $('#searchzone-type').val('');
                                                    $('#searchzone-content').val('');
                                                    $( this ).dialog( 'close' );
                                                    opentable.find('.jtable-title-text').text(opentableTitle);
                                                    opentable.jtable('load');
                                                    return false;
                                                }
                                            }
                                        });
                                    }
                                }
                            ],
                        },
                        paging: true,
                        sorting: true,
                        pageSize: 20,
                        openChildAsAccordion: true,
                        formCreated: function(event, data) {
                            // tooltip on the Label field: what may be typed there
                            var tip = 'The name relative to the zone (e.g. www), empty for the zone itself, '
                                + 'or a full name ending with a dot.';
                            var v4 = zone.name.match(/^([0-9.]+)\.in-addr\.arpa\.$/);
                            if (v4) {
                                var octets = v4[1].split('.').reverse();
                                while (octets.length < 4) octets.push('10');
                                tip = 'For a PTR record: the IP address (e.g. ' + octets.join('.') + '), '
                                    + 'the last part of the reverse name (e.g. ' + octets[3] + ') '
                                    + 'or the full reverse name ending with .in-addr.arpa. '
                                    + 'Content: the hostname, the final dot may be left out.';
                            } else if (zone.name.match(/\.ip6\.arpa\.$/)) {
                                tip = 'For a PTR record: the IPv6 address (e.g. 2001:db8::10) '
                                    + 'or the full reverse name ending with .ip6.arpa. '
                                    + 'Content: the hostname, the final dot may be left out.';
                            }
                            var $name = data.form.find('#Edit-name');
                            $name.attr('title', tip);
                            $name.closest('.jtable-input-field-container').find('.jtable-input-label').attr('title', tip);
                        },
                        actions: {
                            listAction: 'zones.php?action=listrecords&zoneid=' + zone.id,
                            createAction: 'zones.php?action=createrecord&zoneid=' + zone.id,
                            deleteAction: 'zones.php?action=deleterecord&zoneid=' + zone.id,
                            updateAction: 'zones.php?action=editrecord&zoneid=' + zone.id
                        },
                        fields: {
                            domid: {
                                create: true,
                                type: 'hidden',
                                defaultValue: zone.id
                            },
                            id: {
                                key: true,
                                type: 'hidden',
                                create: false,
                                edit: false,
                                list: false
                            },
                            domain: {
                                create: true,
                                type: 'hidden',
                                defaultValue: zone.name
                            },
                            name: {
                                title: 'Label',
                                width: '7%',
                                sorting: true,
                                create: true,
                                display: displayContent('name', zone.name),
                                inputClass: 'name',
                                listClass: 'name'
                            },
                            type: {
                                title: 'Type',
                                width: '2%',
                                options: function() {
                                    zonename = new String(zone.name);
                                    if (zonename.match(/(\.in-addr|\.ip6)\.arpa/)) {
                                        return {
                                            'PTR': 'PTR',
                                            'NS': 'NS',
                                            'MX': 'MX',
                                            'TXT': 'TXT',
                                            'SOA': 'SOA',
                                            'A': 'A',
                                            'AAAA': 'AAAA',
                                            'CERT': 'CERT',
                                            'CNAME': 'CNAME',
                                            'ALIAS': 'ALIAS',
                                            'LOC': 'LOC',
                                            'NAPTR': 'NAPTR',
                                            'SPF': 'SPF',
                                            'SRV': 'SRV',
                                            'SSHFP': 'SSHFP',
                                            'TLSA': 'TLSA',
                                            'CAA': 'CAA',
                                            'DNAME': 'DNAME',
                                            'DS': 'DS',
                                            'SMIMEA': 'SMIMEA'
                                        };
                                    }
                                    return {
                                        'A': 'A',
                                        'AAAA': 'AAAA',
                                        'CERT': 'CERT',
                                        'CNAME': 'CNAME',
                                        'DNAME': 'DNAME',
                                        'ALIAS': 'ALIAS',
                                        'DS': 'DS',
                                        'LOC': 'LOC',
                                        'MX': 'MX',
                                        'NAPTR': 'NAPTR',
                                        'NS': 'NS',
                                        'PTR': 'PTR',
                                        'SOA': 'SOA',
                                        'SPF': 'SPF',
                                        'SRV': 'SRV',
                                        'SSHFP': 'SSHFP',
                                        'TLSA': 'TLSA',
                                        'CAA': 'CAA',
                                        'TXT': 'TXT',
                                        'SMIMEA': 'SMIMEA'
                                    };
                                },
                                display: displayContent('type'),
                                create: true,
                                inputClass: 'type',
                                listClass: 'type'
                            },
                            content: {
                                title: 'Content',
                                width: '30%',
                                create: true,
                                sorting: true,
                                display: displayContent('content'),
                                inputClass: 'content',
                                listClass: 'content'
                            },
                            ttl: {
                                title: 'TTL',
                                width: '2%',
                                create: true,
                                sorting: false,
                                display: displayContent('ttl'),
                                defaultValue: '<?php echo $defaults['ttl']; ?>',
                                inputClass: 'ttl',
                                listClass: 'ttl'
                            },
                            setptr: {
                                title: 'Set PTR Record',
                                width: '2%',
                                list: false,
                                create: true,
                                defaultValue: 'false',
                                inputClass: 'setptr',
                                listClass: 'setptr',
                                options: function() {
                                    return {
                                        '0': 'No',
                                        '1': 'Yes',
                                    };
                                },
                            },
                            disabled: {
                                title: 'Disabled',
                                width: '2%',
                                create: true,
                                sorting: false,
                                display: displayContent('disabled'),
                                defaultValue: '<?php echo $defaults['disabled'] ? 'No' : 'Yes'; ?>',
                                inputClass: 'disabled',
                                listClass: 'disabled',
                                options: function() {
                                    return {
                                        '0': 'No',
                                        '1': 'Yes',
                                    };
                                },
                            },
                        }
                    }, function (data) {
                        opentable=data.childTable;
                        opentableTitle=opentable.find('.jtable-title-text').text();
                        data.childTable.jtable('load');
                    });
            });
        },
        openChildAsAccordion: true,
        actions: {
            listAction: 'zones.php?action=list',
            <?php if (is_adminuser() or $allowzoneadd === TRUE) { ?>
            createAction: 'zones.php?action=create',
            deleteAction: 'zones.php?action=delete',
            <?php } ?>
            <?php if (is_adminuser()) { ?>
            updateAction: 'zones.php?action=update'
            <?php } ?>
        },
        fields: {
            id: {
                key: true,
                type: 'hidden'
            },
            name: {
                title: 'Domain',
                width: '8%',
                display: displayContent('name'),
                edit: false,
                inputClass: 'domain',
                listClass: 'domain'
            },
            dnssec: {
                title: 'DNSSEC',
                width: '3%',
                create: false,
                edit: false,
                display: displayDnssecIcon,
                listClass: 'dnssec'
            },
            <?php if (is_adminuser()) { ?>
            account: {
                title: 'Account',
                width: '8%',
                display: displayContent('account'),
                options: function(data) {
                    return 'users.php?action=listoptions&e='+$epoch;
                },
                defaultValue: 'admin',
                inputClass: 'account',
                listClass: 'account'
            },
            <?php } ?>
            kind: {
                title: 'Type',
                width: '20%',
                display: displayContent('kind'),
                options: {'Native': 'Native', 'Master': 'Master'},
                defaultValue: '<?php echo $defaults['defaulttype']; ?>',
                edit: false,
                inputClass: 'kind',
                listClass: 'kind'
            },
            template: {
                title: 'Template',
                options: <?php echo json_encode(user_template_names()); ?>,
                list: false,
                create: true,
                edit: false,
                inputClass: 'template'
            },
            nameserver: {
                title: 'Nameservers',
                create: true,
                list: false,
                edit: false,
                input: function(data) {
                    var $template = data.form.find('#Edit-template');
                    var ns_form = '<?php foreach($defaults['ns'] as $ns) echo '<input type="text" name="nameserver[]" value="'.$ns.'" /><br />'; ?>';
                    var $elem = $('<div id="nameservers">' + ns_form + '</div>');
                    $template.change(function() {
                        $.get('zones.php?action=getformnameservers&template='+$template.val(), function(getdata) {
                            if (getdata != "") {
				$("#nameservers").html(getdata);
                            } else {
                                $("#nameservers").html(ns_form);
                            }
                        });
                    });
                    return $elem;
                },
                inputClass: 'nameserver nameserver1'
            },
            moverecords: {
                title: 'Move records from the parent zone',
                type: 'checkbox',
                values: {'0': 'No', '1': 'Yes'},
                defaultValue: 1,
                list: false,
                edit: false,
                inputClass: 'moverecords'
            },
            serial: {
                title: 'Serial',
                width: '10%',
                display: displayContent('serial'),
                create: false,
                edit: false,
                inputClass: 'serial',
                listClass: 'serial'
            },
            exportzone: {
                title: '',
                width: '1%',
                create: false,
                edit: false,
                display: displayExportIcon,
                listClass: 'exportzone'
            }
        }
    });
    $('#ImportZone').jtable({
        title: 'Import zone',
        actions: {
            createAction: 'zones.php?action=create'
        },
        fields: {
            id: {
                key: true,
                type: 'hidden'
            },
            name: {
                title: 'Domain',
                inputClass: 'domain'
            },
            <?php if (is_adminuser()) { ?>
            account: {
                title: 'Account',
                options: function(data) {
                    return 'users.php?action=listoptions&e='+$epoch;
                },
                defaultValue: 'admin',
                inputClass: 'account'
            },
            <?php } ?>
            kind: {
                title: 'Type',
                options: {'Native': 'Native', 'Master': 'Master'},
                defaultValue: '<?php echo $defaults['defaulttype']; ?>',
                edit: false,
                inputClass: 'type'
            },
            zone: {
                title: 'Zonedata',
                type: 'textarea',
                inputClass: 'zonedata'
            },
            owns: {
                title: 'Overwrite Nameservers',
                type: 'checkbox',
                values: {'0': 'No', '1': 'Yes'},
                defaultValue: 1,
                inputClass: 'overwrite_nameserver'
            },
            nameserver: {
                title: 'Nameservers',
                create: true,
                list: false,
                edit: false,
                input: function(data) {
                    var ns_form = '<?php foreach($defaults['ns'] as $ns) echo '<input type="text" name="nameserver[]" value="'.$ns.'" /><br />'; ?>';
                    var $elem = $('<div id="nameservers">' + ns_form + '</div>');
                    return $elem;
                },
                inputClass: 'nameserver nameserver1'
            },
        },
        recordAdded: function() {
            $("#MasterZones").jtable('load');
            $("#SlaveZones").jtable('load');
        }

    });
    $('#CloneZone').jtable({
        title: 'Clone zone',
        actions: {
            createAction: 'zones.php?action=clone'
        },
        fields: {
            id: {
                key: true,
                type: 'hidden'
            },
            sourcename: {
                title: 'Source domain',
                options: function(data) {
                    return 'zones.php?action=formzonelist&e='+$epoch;
                },
                inputClass: 'sourcename'
            },
            destname: {
                title: 'Domain',
                inputClass: 'destname'
            },
            account: {
                title: 'Account',
                options: function(data) {
                    return 'users.php?action=listoptions&e='+$epoch;
                },
                defaultValue: 'admin',
                inputClass: 'account'
            },
            kind: {
                title: 'Type',
                options: {'Native': 'Native', 'Master': 'Master'},
                defaultValue: '<?php echo $defaults['defaulttype']; ?>',
                edit: false,
                inputClass: 'type'
            },
        },
        recordAdded: function() {
            $("#MasterZones").jtable('load');
            $("#SlaveZones").jtable('load');
        }

    });

    <?php if (is_adminuser()) { ?>
    $('#ReverseZones').jtable({
        title: 'Add reverse zones',
        actions: {
            createAction: 'zones.php?action=createreverse'
        },
        fields: {
            id: {
                key: true,
                type: 'hidden'
            },
            prefixes: {
                title: 'Prefixes (one per line, e.g. 198.51.100.0/22 or 2001:db8::/29)',
                type: 'textarea',
                inputClass: 'prefixes'
            },
            account: {
                title: 'Account',
                options: function(data) {
                    return 'users.php?action=listoptions&e='+$epoch;
                },
                defaultValue: 'admin',
                inputClass: 'account'
            },
            kind: {
                title: 'Type',
                options: {'Native': 'Native', 'Master': 'Master'},
                defaultValue: '<?php echo $defaults['defaulttype']; ?>',
                inputClass: 'type'
            },
            nameserver: {
                title: 'Nameservers',
                create: true,
                list: false,
                edit: false,
                input: function(data) {
                    var ns_form = '<?php foreach($defaults['ns'] as $ns) echo '<input type="text" name="nameserver[]" value="'.$ns.'" /><br />'; ?>';
                    return $('<div class="nameservers">' + ns_form + '</div>');
                },
                inputClass: 'nameserver'
            },
            moverecords: {
                title: 'Move records from the parent zone',
                type: 'checkbox',
                values: {'0': 'No', '1': 'Yes'},
                defaultValue: 1,
                list: false,
                edit: false,
                inputClass: 'moverecords'
            }
        },
        recordAdded: function(event, data) {
            var r = data.record;
            var $out = $('#reverseresult').empty();
            [['Created', r.created], ['Already present, left alone', r.skipped], ['Records moved from the parent zone', r.moved], ['Failed', r.failed]].forEach(function(part) {
                if (!part[1] || !part[1].length) return;
                $out.append($('<p>').append($('<b>').text(part[0] + ' (' + part[1].length + ')')));
                var $ul = $('<ul>');
                part[1].forEach(function(z) { $ul.append($('<li>').text(z)); });
                $out.append($ul);
            });
            $out.dialog({
                modal: true,
                width: 500,
                maxHeight: 500,
                buttons: { Close: function() { $(this).dialog('close'); } }
            });
            $("#MasterZones").jtable('load');
            if ($('#ripe').is(':visible')) loadRipeResources();
        }
    });
    <?php } ?>

    $('#domsearch').addClear({
        onClear: function() { $('#MasterZones').jtable('load'); }
    });

    function searchDoms() {
        $('#MasterZones').jtable('load', {
            domsearch: $('#domsearch').val()
        });
        $('#SlaveZones').jtable('load', {
            domsearch: $('#domsearch').val()
        });
    }

    stimer = 0;

    $('#changepw1, #changepw2').on('input', function(e) {
        if ($('#changepw1').val() != $('#changepw2').val()) {
            $('#changepwsubmit').prop("disabled",true);
        } else {
            $('#changepwsubmit').prop("disabled",false);
        }
    });

    $('#domsearch').on('input', function (e) {
        e.preventDefault();
        clearTimeout(stimer);
        stimer = setTimeout(searchDoms, 400);
    });

    <?php if (is_adminuser()) { ?>
    // one panel at a time: Zones, Users, Logs, RIPE or About me
    function showPanel(panel) {
        $('#logs, #Users, #ripe, #AboutMe, #MasterZones, #SlaveZones').hide();
        if (panel == 'zones') {
            $('#MasterZones, #SlaveZones').show();
        } else {
            $(panel).show();
        }
    }
    showPanel('zones');
    $('#aboutme').click(function () {
        showPanel('#AboutMe');
    });
    $('#useradmin').click(function () {
        $('#Users').jtable('load');
        showPanel('#Users');
    });
    $('#zoneadmin').click(function () {
        showPanel('zones');
    });
    $('#logadmin').click(function () {
        $('#Logs').jtable('load', {
            logfile: $('#logfile').val()
        });
        showPanel('#logs');
    });
    $('#ripeadmin').click(function () {
        $('#RipeOrgs').jtable('load');
        loadRipeResources();
        showPanel('#ripe');
    });
    $('#Users').jtable({
        title: 'Users',
        paging: true,
        pageSize: 20,
        sorting: false,
        actions: {
            listAction: 'users.php?action=list',
            createAction: 'users.php?action=create',
            deleteAction: 'users.php?action=delete',
            updateAction: 'users.php?action=update'
        },
        messages: {
            addNewRecord: 'Add new user',
            deleteConfirmation: 'This user will be deleted. Are you sure?'
        },
        fields: {
            id: {
                key: true,
                type: 'hidden'
            },
            emailaddress: {
                title: 'User',
                display: displayContent('emailaddress'),
                inputClass: 'emailaddress',
                edit: false,
                listClass: 'emailaddress'
            },
            password: {
                title: 'Password',
                type: 'password',
                list: false,
                inputClass: 'password',
            },
            isadmin: {
                title: 'Admin',
                type: 'checkbox',
                values: {'0': 'No', '1': 'Yes'},
                inputClass: 'isadmin',
                listClass: 'isadmin'
            }
        },
        recordAdded: function() {
            $epoch = getEpoch();
            $("#MasterZones").jtable('reload');
            $("#SlaveZones").jtable('reload');
        }
    });

    $('#Logs').jtable({
        title: 'Logs',
        paging: true,
        pageSize: 20,
        sorting: false,
        actions: {
            listAction: 'logs.php?action=list'
        },
        messages: {
            deleteConfirmation: 'This entry will be deleted. Are you sure?'
        },
        toolbar: {
            hoverAnimation: true,
            hoverAnimationDuration: 60,
            hoverAnimationEasing: undefined,
            items: [
                {
                    text: 'Search logs',
                    click: function() {
                        $("#searchlogs").dialog({
                            modal: true,
                            title: "Search logs for ...",
                            width: 'auto',
                            buttons: {
                                Search: function() {
                                    $( this ).dialog( 'close' );
                                    $('#Logs').find('.jtable-title-text').text('Logs (filtered)');
                                    $('#Logs').jtable('load', {
                                        logfile: $('#logfile').val(),
                                        user: $('#searchlogs-user').val(),
                                        entry: $('#searchlogs-entry').val()
                                    });
                                },
                                Reset: function() {
                                    $('#searchlogs-user').val('');
                                    $('#searchlogs-entry').val('');
                                    $( this ).dialog( 'close' );
                                    $('#Logs').find('.jtable-title-text').text('Logs');
                                    $('#Logs').jtable('load', {
                                        logfile: $('#logfile').val()
                                    });
                                    return false;
                                }
                            }
                        });
                    }
                },
                <?php if($allowrotatelogs === TRUE) { ?>
                {
                    text: 'Rotate logs',
                    click: function() {
                        $("#rotatelogs").dialog({
                            modal: true,
                            title: "Rotate logs",
                            width: 'auto',
                            buttons: {
                                Ok: function() {
                                    $.get("logs.php?action=rotate");
                                    $( this ).dialog( "close" );
                                    $('#logfile').val('');
                                    $('#Logs').jtable('load');
                                },
                                Cancel: function() {
                                    $( this ).dialog( "close" );
                                    return false;
                                }
                            }
                        });
                    }
                },
                <?php } ?>
                <?php if($allowclearlogs === TRUE) { ?>
                {
                    icon: 'img/delete_inverted.png',
                    text: 'Clear logs',
                    click: function() {
                        $("#clearlogs").dialog({
                            modal: true,
                            title: "Clear all logs",
                            width: 'auto',
                            buttons: {
                                Ok: function() {
                                    $.get("logs.php?action=clear");
                                    $( this ).dialog( "close" );
                                    $('#logfile').val('');
                                    $('#Logs').jtable('load');
                                },
                                Cancel: function() {
                                    $( this ).dialog( "close" );
                                    return false;
                                }
                            }
                        });
                    }
                },
                <?php } ?>
                {
                    icon: 'img/export.png',
                    text: 'Download logs',
                    click: function () {
                        var $zexport = $.get("logs.php?action=export&logfile=" + $('#logfile').val(), function(data) {
                            console.log(data);
                            blob = new Blob([data], { type: 'text/plain' });
                            var dl = document.createElement('a');
                            dl.addEventListener('click', function(ev) {
                                dl.href = URL.createObjectURL(blob);
                                dl.download = $('#logfile').val() == "" ? 'nseditlogs.txt':$('#logfile').val() + ".txt";
                            }, false);

                            if (document.createEvent) {
                                var event = document.createEvent("MouseEvents");
                                event.initEvent("click", true, true);
                                dl.dispatchEvent(event);
                            }
                        });
                    }
                }
                ],
        },
        fields: {
            id: {
                title: 'key',
                key: true,
                type: 'hidden'
            },
            user: {
                title: 'User',
                width: '10%',
                display: displayContent('user'),
            },
            log: {
                title: 'Log',
                width: '80%',
                display: displayContent('log'),
            },
            timestamp: {
                title: 'Timestamp',
                width: '10%',
                display: displayContent('timestamp')
            }
        }
    });

    // RIPE: organisation handles (stored in the nsedit database) and the reverse zones of their prefixes
    $('#RipeOrgs').jtable({
        title: 'RIPE organisations',
        actions: {
            listAction: 'zones.php?action=ripeorgs',
            createAction: 'zones.php?action=ripeorgadd',
            deleteAction: 'zones.php?action=ripeorgdelete'
        },
        messages: {
            addNewRecord: 'Add organisation',
            noDataAvailable: 'No organisations yet. Add the handle of your organisation object, e.g. ORG-EXAMPLE1-RIPE.',
            deleteConfirmation: 'This organisation will be removed from the list. Are you sure?'
        },
        fields: {
            handle: {
                key: true,
                create: true,
                title: 'Organisation handle',
                inputClass: 'handle',
                listClass: 'handle',
                display: displayContent('handle')
            },
            name: {
                title: 'Name in the RIPE Database',
                create: false,
                listClass: 'name',
                display: displayContent('name')
            }
        },
        recordAdded: function() { loadRipeResources(); },
        recordDeleted: function() { loadRipeResources(); }
    });

    var ripeOnlyProblems = false;
    var ripeRecords = [];

    function loadRipeResources() {
        $('#RipeResources').jtable('load', ripeOnlyProblems ? {problems: 1} : {});
        $.post('zones.php?action=ripestatus', function(data) {
            var t = 'RIPE resources';
            if (data.Result == 'OK') {
                t += data.Record.fetched
                    ? ' (fetched from RIPE ' + formatDateTime(new Date(data.Record.fetched * 1000)) + ')'
                    : (data.Record.orgs ? ' (not fetched yet: press "Refresh from RIPE")' : '');
            }
            $('#RipeResources').find('.jtable-title-text').text(t);
        }, 'json');
    }

    // 28-11-2026 20:13 (day-month-year, 24-hour clock), the same in every browser
    function formatDateTime(d) {
        function two(n) { return (n < 10 ? '0' : '') + n; }
        return two(d.getDate()) + '-' + two(d.getMonth() + 1) + '-' + d.getFullYear()
            + ' ' + two(d.getHours()) + ':' + two(d.getMinutes());
    }

    function displayRipeState(data) {
        return $('<span>').addClass(data.record.problem ? 'ripeproblem' : 'ripeok').text(data.record.state);
    }

    // open the "Add reverse zones" form with these prefixes filled in
    function addReverseZones(prefixes) {
        $('#ReverseZones').jtable('showCreateForm');
        $('textarea.prefixes').val(prefixes.join('\n'));
    }

    $('#RipeResources').jtable({
        title: 'RIPE resources',
        actions: {
            listAction: 'zones.php?action=riperesources'
        },
        messages: {
            noDataAvailable: 'No RIPE data. Add an organisation above and press "Refresh from RIPE".'
        },
        toolbar: {
            items: [
                {
                    text: 'Refresh from RIPE',
                    cssClass: 'riperefresh',
                    click: function() {
                        var $title = $('#RipeResources').find('.jtable-title-text');
                        $title.text('RIPE resources (fetching from the RIPE Database...)');
                        $.post('zones.php?action=riperefresh', function(data) {
                            if (data.Result != 'OK') {
                                $title.text('RIPE resources');
                                $('<div>').text(data.Message).dialog({modal: true, title: 'Refresh from RIPE',
                                    buttons: { Close: function() { $(this).dialog('close'); } }});
                            }
                            loadRipeResources();
                        }, 'json');
                    }
                },
                {
                    text: 'Add missing zones',
                    cssClass: 'ripeaddmissing',
                    click: function() {
                        // one line per prefix: "Add reverse zones" skips the zones that already exist
                        var missing = ripeRecords.filter(function(r) { return r.missing.length; })
                            .map(function(r) { return r.prefix; });
                        if (missing.length) addReverseZones(missing);
                    }
                },
                {
                    text: 'Only problems',
                    cssClass: 'ripeproblems',
                    click: function() {
                        ripeOnlyProblems = !ripeOnlyProblems;
                        $('#RipeResources .ripeproblems .jtable-toolbar-item-text').text(ripeOnlyProblems ? 'Show all' : 'Only problems');
                        loadRipeResources();
                    }
                }
            ]
        },
        recordsLoaded: function(event, data) {
            ripeRecords = data.records;
        },
        // click a prefix to see its reverse zones
        selecting: true,
        selectOnRowClick: true,
        selectionChanged: function () {
            $('#RipeResources').jtable('selectedRows').each(function () {
                var res = $(this).data('record');
                if (!res.zones) return;  // no reverse zones (IPv4 longer than /24)
                $('#RipeResources').jtable('openChildTable', $(this).closest('tr'), {
                    title: 'Reverse zones of ' + res.prefix,
                    actions: {
                        listAction: 'zones.php?action=ripezones&prefix=' + encodeURIComponent(res.prefix)
                    },
                    fields: {
                        id: {
                            key: true,
                            type: 'hidden'
                        },
                        zone: {
                            title: 'Reverse zone',
                            listClass: 'zone',
                            display: displayContent('zone')
                        },
                        onserver: {
                            title: 'On this server',
                            listClass: 'onserver',
                            display: function(data) {
                                if (data.record.onserver) return 'Yes';
                                var $add = $('<a href="#" class="ripeaddzone">').text('Add').click(function(e) {
                                    e.preventDefault();
                                    e.stopPropagation();
                                    addReverseZones([data.record.zoneprefix]);
                                });
                                return $('<span>').text('No ').append($add);
                            }
                        },
                        ripens: {
                            title: 'Nameservers in RIPE',
                            listClass: 'ripens',
                            display: displayContent('ripens')
                        },
                        serverns: {
                            title: 'NS records on this server',
                            listClass: 'serverns',
                            display: displayContent('serverns')
                        },
                        state: {
                            title: 'Check',
                            listClass: 'state',
                            display: displayRipeState
                        }
                    }
                }, function(data) {
                    data.childTable.jtable('load');
                });
            });
        },
        fields: {
            id: {
                key: true,
                type: 'hidden'
            },
            prefix: {
                title: 'Prefix',
                listClass: 'prefix',
                display: function(data) {
                    return $('<span>').text(data.record.prefix).attr('title', data.record.org + ' ' + data.record.netname);
                }
            },
            status: {
                title: 'Status in RIPE',
                listClass: 'status',
                display: displayContent('status')
            },
            zones: {
                title: 'Reverse zones',
                listClass: 'zones',
                display: function(data) {
                    var n = data.record.zones;
                    return n ? $('<span class="clickme">').text(n + (n == 1 ? ' zone' : ' zones')) : '';
                }
            },
            onserver: {
                title: 'On this server',
                listClass: 'onserver',
                display: function(data) {
                    var r = data.record;
                    if (!r.zones) return '';
                    var $out = $('<span>').text(r.onserver + ' of ' + r.zones + ' ');
                    if (r.missing.length) {
                        // the prefix itself: "Add reverse zones" makes all its zones and skips the existing ones
                        $out.append($('<button type="button" class="ripeaddprefix">')
                            .text(r.missing.length == r.zones ? 'Add all zones' : 'Add ' + r.missing.length + ' missing')
                            .attr('title', 'Add the reverse zones of ' + r.prefix + ' that are not on this server')
                            .click(function(e) {
                                e.stopPropagation();  // do not open the zones as well
                                addReverseZones([r.prefix]);
                            }));
                    }
                    return $out;
                }
            },
            delegated: {
                title: 'Delegated in RIPE',
                listClass: 'delegated',
                display: function(data) {
                    return data.record.zones ? data.record.delegated + ' of ' + data.record.zones : '';
                }
            },
            state: {
                title: 'Check',
                listClass: 'state',
                display: displayRipeState
            }
        }
    });

    $('#logfile').change(function () {
        $('#Logs').jtable('load', {
            logfile: $('#logfile').val(),
            user: $('#searchlogs-user').val(),
            entry: $('#searchlogs-entry').val()
        });
    });
    <?php } else { ?>
    $('#AboutMe').hide();
    $('#aboutme').click(function () {
        $('#MasterZones').hide();
        $('#SlaveZones').hide();
        $('#AboutMe').show();
    });
    $('#zoneadmin').click(function () {
        $('#AboutMe').hide();
        $('#MasterZones').show();
        $('#SlaveZones').show();
    });

    <?php } ?>
    $('#MasterZones').jtable('load');
    $('#SlaveZones').jtable('load');
});
</script>
</body>
</html>

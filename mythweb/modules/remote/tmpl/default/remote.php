<?php
/**
 * The display code for the Remote module.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Remote
 *
 **/

// Set the desired page title
    $page_title = 'MythFrontend Remote Control';

// Custom headers
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.root_url.'skins/remote_common.css">';

// Print the page header
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';

// No frontend is selected when the page loads
    $_SESSION['remote']['frontends'] = array();
    $active_frontends = array();

// Available frontends
    $Frontends = isset($Frontends) && is_array($Frontends) ? $Frontends : array();

    $json_flags    = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $selected_type = isset($_REQUEST['type']) && is_string($_REQUEST['type']) ? $_REQUEST['type'] : '';
?>

<script type="text/javascript">
<!--
    var MythRemote = {
        csrf:          <?php echo json_encode((string)($_SESSION['csrf_token'] ?? ''), $json_flags) ?>,
        type:          <?php echo json_encode($selected_type, $json_flags) ?>,
        frontends:     <?php echo json_encode(array_values(array_map('strval', array_keys($active_frontends))), $json_flags) ?>,
        notResponding: <?php echo json_encode(t('$1 is not responding.', '%HOST%'), $json_flags) ?>
    };

// POST to the remote handler
    MythRemote.post = function(url, params) {
        return fetch(url, {
            method:      'POST',
            credentials: 'same-origin',
            headers:     { 'X-CSRF-Token': MythRemote.csrf,
                           'Content-Type': 'application/x-www-form-urlencoded' },
            body:        new URLSearchParams(params)
        }).then(function(r) { return r.text(); });
    };

    MythRemote.hostLink = function(host) {
        var links = document.querySelectorAll('#remote .remote-frontends a[data-host]');
        for (var i = 0; i < links.length; i++)
            if (links[i].getAttribute('data-host') === host)
                return links[i];
        return null;
    };

    MythRemote.setSelected = function(host, on) {
        var a = MythRemote.hostLink(host);
        if (a) {
            a.classList.toggle('x-selected', on);
            a.setAttribute('aria-pressed', on ? 'true' : 'false');
        }
    };

// Send a key to the active frontends
    MythRemote.sendKey = function(key) {
        if (navigator.vibrate) navigator.vibrate(10);
        return MythRemote.post('remote/' + (MythRemote.type || 'keys'), { command: key }).then(function(text) {
            var first = text.split("\n")[0];
            if (first.indexOf('err:') === 0)
                alert(first.substr(4));
        });
    };

// Remember the selection when switching tabs, but not on reload
    MythRemote.save = function() {
        try { sessionStorage.setItem('mythweb.remote.frontends', JSON.stringify(MythRemote.frontends)); } catch (e) {}
    };

    MythRemote.restore = function() {
        var hosts = [];
        try {
            var nav = performance.getEntriesByType('navigation')[0];
            if (nav && nav.type === 'reload') {
                sessionStorage.removeItem('mythweb.remote.frontends');
                return;
            }
            hosts = JSON.parse(sessionStorage.getItem('mythweb.remote.frontends') || '[]');
        } catch (e) {}
        if (Array.isArray(hosts))
            hosts.forEach(function(host) {
                if (typeof host === 'string' && MythRemote.hostLink(host))
                    MythRemote.toggle(host, true);
            });
    };

// Toggle a frontend
    MythRemote.toggle = function(host, quiet) {
        var i = MythRemote.frontends.indexOf(host);
        if (i == -1) {
            MythRemote.post('remote/', { ping: host }).then(function(text) {
                if (text === '0' || text.indexOf('err:') === 0) {
                    if (quiet) { MythRemote.save(); return; }
                    alert(text.indexOf('err:') === 0 ? text.substr(4) : MythRemote.notResponding.replace('%HOST%', host));
                    return;
                }
                MythRemote.setSelected(host, true);
                if (MythRemote.frontends.indexOf(host) == -1)
                    MythRemote.frontends.push(host);
                MythRemote.save();
            });
        }
        else {
            MythRemote.frontends.splice(i, 1);
            MythRemote.setSelected(host, false);
            MythRemote.save();
            MythRemote.post('remote/', { unping: host });
        }
    };

    document.addEventListener('DOMContentLoaded', function() {
        document.querySelectorAll('#remote .remote-frontends a[data-host]').forEach(function(a) {
            a.addEventListener('click', function(e) {
                e.preventDefault();
                MythRemote.toggle(a.getAttribute('data-host'));
            });
        });
        MythRemote.restore();
    });

// -->
</script>

<div id="remote" class="remote-layout">

    <aside class="remote-frontends">
        <div class="x-title"><?php echo t('Frontends') ?>:</div>
<?php
        if (empty($Frontends)) {
            echo '<div class="x-notice">', t('No Frontends allow remote control.'),
                 '<br><small>', html_entities(t('No frontends were listed by the backend API at $1.', RemoteFrontend::backend_url())),
                 '</small></div>';
        }
        else {
            echo '<ul>';
            foreach (array_keys($Frontends) as $host) {
                $on      = !empty($active_frontends[$host]);
                $offline = $Frontends[$host]->isOnline() === false;
                $classes = trim(($on ? 'x-selected ' : '').($offline ? 'x-offline' : ''));
                echo '<li><a href="#" role="button" data-host="', html_entities($host), '"',
                     ' aria-pressed="', $on ? 'true' : 'false', '"',
                     $offline ? ' title="'.html_entities(t('Offline')).'"' : '',
                     $classes !== '' ? ' class="'.$classes.'"' : '',
                     '>', html_entities($host), '</a></li>';
            }
            echo '</ul>';
        }
?>
    </aside>

    <div class="remote-main">
        <nav class="remote-sections">
            <ul><?php
                $links = Modules::getModuleProperty('remote', 'links');
                if (is_array($links)) {
                    foreach ($links as $link => $name) {
                        echo '<li><a href="', html_entities(Modules::getModuleProperty('remote', 'path').'/'.$link), '"';
                        if ($link == $selected_type)
                            echo ' class="x-selected"';
                        echo '>', html_entities($name), '</a></li>';
                    }
                }
            ?></ul>
        </nav>

        <div class="remote-content">
<?php
    if (!empty($selected_type) && is_array($links) && array_key_exists($selected_type, $links)
            && file_exists(tmpl_dir.'/'.$selected_type.'.php')) {
        require_once tmpl_dir.'/'.$selected_type.'.php';
    }
?>
        </div>

    </div>

</div>
<?php

// Print the page footer
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';

<?php
/**
 * Control a MythFrontend through the MythTV Services API.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Remote
 *
 **/

// Find the frontends
    require_once __DIR__.'/classes/RemoteFrontend.php';
    $Frontends = RemoteFrontend::findFrontends();
    if (!is_array($Frontends))
        $Frontends = array();

// Make sure this is an array
    if (!isset($_SESSION['remote']['frontends']) || !is_array($_SESSION['remote']['frontends']))
        $_SESSION['remote']['frontends'] = array();

/**
 * Send an error response and exit.
 **/
    function remote_fail($code, $message) {
        http_response_code($code);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        echo "err:$message\n";
        exit;
    }

/**
 * Require a POST request with a valid session token.
 **/
    function remote_require_post_csrf() {
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST')
            remote_fail(405, 'POST required.');
        $sent = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
        if (!is_string($sent) || empty($_SESSION['csrf_token'])
                || !hash_equals((string)$_SESSION['csrf_token'], $sent))
            remote_fail(403, 'Invalid security token. Reload the page.');
    }

/**
 * Validate a key name or single printable character.
 **/
    function remote_valid_key($key) {
        if (!is_string($key) || $key === '')
            return false;
        if (preg_match('/^(f([1-9]|1[0-9]|2[0-4])|backspace|backtab|tab|enter|escape|space|insert|delete|home|end|pageup|pagedown|up|down|left|right)$/', $key))
            return true;
        return strlen($key) === 1 && ord($key) >= 0x21 && ord($key) <= 0x7E;
    }

/**
 * Validate a jump point name.
 **/
    function remote_valid_jump($jump) {
        return is_string($jump) && preg_match('/^[a-z0-9 ]{1,40}$/i', $jump);
    }

/**
 * Validate a read-only query.
 **/
    function remote_valid_query($query) {
        return is_string($query)
            && preg_match('/^(location|load|memstats|time|uptime|version|volume|verbose)$/', $query);
    }

    function remote_valid_host($host) {
        global $Frontends;
        return is_string($host) && $host !== '' && isset($Frontends[$host]);
    }

// Ping a frontend and add it to the active list
    if (isset($_REQUEST['ping'])) {
        remote_require_post_csrf();
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');
        $host = $_POST['ping'] ?? '';
        if (remote_valid_host($host) && $Frontends[$host]->connect(2)) {
            $loc = $Frontends[$host]->query_location();
            $_SESSION['remote']['frontends'][$host] = $loc;
            echo $loc;
            exit;
        }
        if (is_string($host))
            unset($_SESSION['remote']['frontends'][$host]);
        echo 0;
        exit;
    }
// Remove a frontend from the active list
    if (isset($_REQUEST['unping'])) {
        remote_require_post_csrf();
        header('Content-Type: text/plain; charset=utf-8');
        header('Cache-Control: no-store');
        $host = $_POST['unping'] ?? '';
        if (is_string($host))
            unset($_SESSION['remote']['frontends'][$host]);
        echo 1;
        exit;
    }

// Determine the selected tab
    if (empty($_REQUEST['type'])) {
        $_REQUEST['type'] = !empty($Path[1]) ? $Path[1] : (isset($_SESSION['remote']['type']) ? $_SESSION['remote']['type'] : null);
    }

// Fall back to the first tab
    $remoteLinks = Modules::getModuleProperty('remote', 'links');
    if (!is_array($remoteLinks))
        $remoteLinks = array();
    if (empty($_REQUEST['type']) || !is_string($_REQUEST['type']) || !array_key_exists($_REQUEST['type'], $remoteLinks)) {
        $keys = array_keys($remoteLinks);
        $_REQUEST['type'] = reset($keys);
    }

// Send a key to the active frontends
    if (isset($_REQUEST['command'])) {
        remote_require_post_csrf();
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store');

        $command = $_POST['command'] ?? '';
        if (!remote_valid_key($command))
            remote_fail(400, 'Command not allowed.');

        if (count($_SESSION['remote']['frontends'])) {
            foreach (array_keys($_SESSION['remote']['frontends']) as $host) {
                if (!isset($Frontends[$host])) {
                    unset($_SESSION['remote']['frontends'][$host]);
                    continue;
                }
                $frontend = $Frontends[$host];
                echo $host, ':', ($frontend->send_key($command) ? 1 : 0), "\n";
            // Drop frontends that stopped responding
                if (!$frontend->connected)
                    unset($_SESSION['remote']['frontends'][$host]);
            }
        }
        else {
            echo "err:No frontends have been selected.\n";
        }
        exit;
    }

// Update the session
    $_SESSION['remote']['type'] = $_REQUEST['type'];

// Display the page
    $remote_pages = array('do', 'play_program_on_frontend');
    if (isset($Path[1]) && $Path[1] !== '' && array_key_exists($Path[1], $remoteLinks)) {
        require_once tmpl_dir.'remote.php';
    }
    elseif (isset($Path[1]) && $Path[1] !== '') {
        if (!in_array($Path[1], $remote_pages, true)) {
            http_response_code(404);
            die(t('Unknown action'));
        }
        require_once $Path[1].'.php';
    }
    else
        require_once tmpl_dir.'/'.$Path[0].'.php';

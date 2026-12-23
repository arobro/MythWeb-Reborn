<?php
/**
 * Check this server for common security problems.  Nothing is changed.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Security
 *
 **/

    require_permission('isAdmin');

/**
 * Add a result to the checklist
 *
 * @param string $status  good, check or fix
 **/
    function add_check($status, $name, $details) {
        global $Checks;
        $Checks[] = array('status' => $status, 'name' => $name, 'details' => $details);
    }

/**
 * End of security updates, from https://www.php.net/supported-versions.php
 **/
    function check_php_version() {
        $supported = array('8.2' => '2026-12-31',
                           '8.3' => '2027-12-31',
                           '8.4' => '2028-12-31',
                           '8.5' => '2029-12-31',
                           '8.6' => '2030-12-31');
        $branch = PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION;
        $until  = $supported[$branch] ?? null;
        if ($until && date('Y-m-d') <= $until)
            add_check('good', 'PHP version', 'PHP '.PHP_VERSION.' gets security updates until '.$until.'.');
        elseif (is_null($until) && version_compare($branch, '8.6', '>'))
            add_check('good', 'PHP version', 'PHP '.PHP_VERSION.' is newer than this checklist.');
        else
            add_check('check', 'PHP version', 'php.net no longer updates PHP '.PHP_VERSION.'. Upgrade it, unless your Linux distribution still sends security updates for it.');
    }

    function check_php_settings() {
        $unsafe = array();
        foreach (array('display_errors', 'expose_php', 'file_uploads', 'allow_url_include', 'enable_dl') as $setting) {
            if (in_array(strtolower(trim((string)ini_get($setting))), array('1', 'on', 'yes', 'true', 'stdout'), true))
                $unsafe[] = "$setting = Off";
        }
        if (extension_loaded('xdebug') && ini_get('xdebug.mode') !== 'off')
            $unsafe[] = 'xdebug.mode = off';
        if ($unsafe)
            add_check('check', 'PHP settings', 'MythWeb does not need these. Set them in php.ini, and in the MythWeb Apache settings if they are there too, then restart Apache: '.implode(', ', $unsafe));
        else
            add_check('good', 'PHP settings', 'No unsafe settings found.');
    }

/**
 * Ask this web server for a page of its own
 *
 * @return string the start of the answer, or an empty string if there was none
 **/
    function local_request($method, $path) {
        $tls    = ($_SERVER['SERVER_PORT'] ?? '') == 443 ? 'ssl://' : '';
        $ssl    = array('ssl' => array('verify_peer' => false, 'verify_peer_name' => false));
        $socket = @stream_socket_client($tls.'127.0.0.1:'.(int)($_SERVER['SERVER_PORT'] ?? 80), $errno, $error, 2,
                                        STREAM_CLIENT_CONNECT, stream_context_create($ssl));
        if (!$socket)
            return '';
        stream_set_timeout($socket, 2);
        fwrite($socket, "$method $path HTTP/1.1\r\nHost: ".($_SERVER['HTTP_HOST'] ?? 'localhost')."\r\nConnection: close\r\n\r\n");
        $answer = (string)stream_get_contents($socket, 4096);
        fclose($socket);
        return $answer;
    }

/**
 * @return array names of the Apache modules that are on, or null if PHP can't tell
 **/
    function apache_modules() {
        if (!function_exists('apache_get_modules'))
            return null;
        return array_map(function($module) { return preg_replace('/^mod_/', '', $module); }, apache_get_modules());
    }

    function check_apache() {
        $software = $_SERVER['SERVER_SOFTWARE'] ?? '';
        if (stripos($software, 'apache') === false)
            return;

        $loaded = apache_modules();
        if (is_array($loaded)) {
            $extra = array('asis', 'autoindex', 'cgi', 'cgid', 'dav', 'dav_fs', 'dav_lock', 'dav_svn', 'imagemap', 'include',
                           'info', 'lua', 'negotiation', 'perl', 'proxy', 'proxy_ajp', 'proxy_balancer', 'proxy_connect',
                           'proxy_express', 'proxy_ftp', 'proxy_html', 'proxy_http', 'proxy_scgi', 'proxy_uwsgi',
                           'proxy_wstunnel', 'python', 'speling', 'status', 'userdir', 'wsgi');
            $extra = array_intersect($extra, $loaded);
            if ($extra)
                add_check('check', 'Apache modules', 'MythWeb does not need '.implode(', ', $extra).'. Turn them off if no other website on this server uses them. On Ubuntu and Debian: <code>sudo a2dismod -f '.implode(' ', $extra).'</code>');
            else
                add_check('good', 'Apache modules', 'No modules that MythWeb does not need.');
        }
        else
            add_check('check', 'Apache modules', 'Apache does not tell PHP which modules are on. Run this to see them: <code>apache2ctl -M</code>');

        $settings = array();
        if (preg_match('/apache\/\d/i', $software))
            $settings[] = 'ServerTokens Prod';
        if (!empty($_SERVER['SERVER_SIGNATURE']))
            $settings[] = 'ServerSignature Off';
        if (preg_match('/^HTTP\/\S+ 200/', local_request('TRACE', root)))
            $settings[] = 'TraceEnable Off';
        if ($settings)
            add_check('check', 'Apache settings', 'Set these in the Apache settings (on Ubuntu and Debian, conf-available/security.conf), then restart Apache: '.implode(', ', $settings));
        else
            add_check('good', 'Apache settings', 'No unsafe settings found.');

        $listed = array();
        foreach (array('js/', 'data/') as $folder) {
            if (stripos(local_request('GET', root.$folder), '<title>Index of') !== false)
                $listed[] = $folder;
        }
        if ($listed)
            add_check('fix', 'Directory listing', 'Anyone can list the files in '.implode(', ', $listed).'. Add "Options -Indexes" to the MythWeb Apache settings.');
        else
            add_check('good', 'Directory listing', 'Visitors cannot list the files in a folder.');
    }

    function check_admins() {
        global $db;
        $admins = $db->query_list('SELECT username FROM mythweb_users WHERE isAdmin = 1 ORDER BY username');
        $total  = $db->query_col('SELECT COUNT(*) FROM mythweb_users');
        if (count($admins) > 1 && count($admins) == $total)
            add_check('check', 'Admins', 'Every account is an admin. Untick Admin for those who do not need it.');
        else
            add_check('good', 'Admins', html_entities(implode(', ', array_map('ucfirst', $admins))));
    }

    function check_lockouts() {
        global $db;
        $locked = $db->query_list('SELECT ip_address FROM mythweb_ip_limits WHERE failed_attempts >= ? AND last_failed > ?',
                                  MAX_LOGIN_ATTEMPTS, time() - LOCKOUT_TIME_SECONDS);
        if ($locked)
            add_check('check', 'Failed logins', 'Locked out right now for too many wrong passwords: '.html_entities(implode(', ', $locked)));
        else
            add_check('good', 'Failed logins', 'Nobody is locked out right now.');
    }

/**
 * MythTV only needs rights to its own database.  Nothing is created or changed to find out.
 **/
    function check_database() {
        global $db;
        $user       = (string)$db->query_col('SELECT CURRENT_USER()');
        $database   = (string)$db->query_col('SELECT DATABASE()');
        $extra      = array();
        $can_create = false;
        $process    = false;
        $public     = '';
        foreach ($db->query_list('SHOW GRANTS') as $grant) {
            if (!preg_match('/^GRANT (.+?) ON (?:(?:TABLE|FUNCTION|PROCEDURE) )?(\S+) TO /i', $grant, $m)) {
            // A role, or something else that this doesn't know about
                if (preg_match('/^GRANT (.+?) TO /i', $grant, $m) && stripos($m[1], 'PROXY') === false)
                    $extra[] = $m[1];
                continue;
            }
            $rights = array_map('trim', explode(',', strtoupper(preg_replace('/\([^)]*\)/', '', $m[1]))));
            $target = str_replace(array('`', '\\'), '', $m[2]);
            if (preg_match('/ WITH .*GRANT OPTION/i', $grant))
                $extra[] = "GRANT OPTION ($target)";
        // Its own database, and the time zone names that MythTV reads
            if ($target === "$database.*" || strpos($target, "$database.") === 0
                    || (stripos($target, 'mysql.time_zone') === 0 && $rights === array('SELECT')))
                continue;
        // PROCESS is needed for database backups
            if ($target === '*.*' && in_array('PROCESS', $rights, true))
                $process = true;
            $rights = array_diff($rights, array('USAGE', 'PROCESS'));
            if (!$rights)
                continue;
            if (count($rights) > 6)
                $rights = array_merge(array_slice(array_values($rights), 0, 6), array('...'));
        // Some MariaDB versions let every account use test databases
            if (preg_match('/ TO PUBLIC\b/i', $grant)) {
                $public  .= " REVOKE ALL PRIVILEGES ON $m[2] FROM PUBLIC;";
                $extra[]  = "PUBLIC: $target";
            }
            else
                $extra[] = implode(', ', $rights)." ($target)";
            if (preg_match('/^(\*|[^.]*%[^.]*)\.\*$/', $target) && preg_match('/\b(ALL PRIVILEGES|ALL|CREATE)(,|$)/i', preg_replace('/\([^)]*\)/', '', $m[1])))
                $can_create = true;
        }

        if (strpos($user, 'root@') === 0)
            add_check('fix', 'Database account', 'MythWeb connects as root. Give it an account that can only use the MythTV database.');
        elseif ($extra) {
            $account = "'".str_replace('@', "'@'", $user)."'";
            $sql     = "REVOKE ALL PRIVILEGES, GRANT OPTION FROM $account; GRANT ALL ON `$database`.* TO $account; GRANT SELECT ON mysql.time_zone_name TO $account;"
                      .($process ? " GRANT PROCESS ON *.* TO $account;" : '').$public;
            add_check('check', 'Database account', html_entities($user).' has more rights than MythTV needs: '.html_entities(implode('; ', $extra)).'. To limit it, run this as the database administrator while MythTV is stopped: <code>'.html_entities($sql).'</code>');
        }
        else
            add_check('good', 'Database account', html_entities($user).' can only use the '.html_entities($database).' database.');

        if ($can_create)
            add_check('check', 'Creating databases', html_entities($user).' can create new databases. MythTV does not need that.');
        else
            add_check('good', 'Creating databases', html_entities($user).' cannot create new databases.');

    // Only known when it's set in the Apache settings
        $password = getenv('db_password');
        if (is_string($password)) {
            if (in_array(strtolower($password), array('', 'mythtv', 'password', 'root', strtolower((string)getenv('db_login'))), true))
                add_check('check', 'Database password', 'It is the default or easy to guess. Change it in MySQL, MythTV and the MythWeb Apache settings.');
            else
                add_check('good', 'Database password', 'Not the default.');
        }
    }

/**
 * Perl itself is part of Linux, so check that Apache can't run it
 **/
    function check_perl() {
        if (stripos($_SERVER['SERVER_SOFTWARE'] ?? '', 'apache') === false)
            return;
        $loaded = apache_modules();
        $perl   = array_intersect(array('perl', 'cgi', 'cgid', 'fcgid'), $loaded ?? array());
        if (is_null($loaded))
            add_check('check', 'Perl', 'Apache does not tell PHP which modules are on. Run this to see them: <code>apache2ctl -M</code>');
        elseif ($perl)
            add_check('check', 'Perl', 'Perl is not disabled in Apache. Turn it off if no other website on this server uses it. On Ubuntu and Debian: <code>sudo a2dismod -f '.implode(' ', $perl).'</code>');
        else
            add_check('good', 'Perl', 'Perl is disabled in Apache.');
    }

    function check_files() {
        if (function_exists('posix_geteuid')) {
            $user = posix_getpwuid(posix_geteuid())['name'] ?? posix_geteuid();
            if (posix_geteuid() === 0)
                add_check('fix', 'Web server account', 'PHP runs as root. Run the web server under its own account.');
            else
                add_check('good', 'Web server account', 'PHP runs as '.html_entities($user).', not root.');
        }

        $writable = array_filter(array('mythweb.php', 'token.php', 'classes', 'includes', 'js', 'modules', 'skins'), 'is_writable');
        if ($writable)
            add_check('check', 'MythWeb files', 'The web server can change its own program files. Only the data folder needs that. Make these read only: '.implode(', ', $writable));
        else
            add_check('good', 'MythWeb files', 'Read only for the web server.');
    }

    global $Checks;
    $Checks = array();
    check_admins();
    check_lockouts();
    check_php_version();
    check_php_settings();
    check_apache();
    check_perl();
    check_database();
    check_files();

// These settings are limited to MythWeb itself
    $Settings_Hosts = 'MythWeb';

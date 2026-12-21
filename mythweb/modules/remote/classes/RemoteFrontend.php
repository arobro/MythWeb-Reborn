<?php
/**
 * MythTV frontend client using the Services API.
 *
 * The backend API address is read from the MythTV settings table, or from
 * the MYTHTV_BACKEND_API environment variable if set:
 *
 *     SetEnv MYTHTV_BACKEND_API http://backend-host:6544
 *
 * Frontends not reported by the backend may be added with:
 *
 *     SetEnv MYTHTV_FRONTENDS "name=frontend-host:6547,name2=frontend-host2"
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Remote
 **/

class RemoteFrontend {

    public  $connected = false;
    private $name;
    private $ip;
    private $port;
    private $online;

    const TIMEOUT = 3;

    public function __construct($name, $ip, $port = 6547, $online = null) {
        $this->name   = (string)$name;
        $this->ip     = (string)$ip;
        $this->port   = (int)$port ?: 6547;
        $this->online = $online;
    }

/**
 * Validate a host name or IP address.
 **/
    private static function valid_address($ip) {
        return is_string($ip) && (filter_var(trim($ip, '[]'), FILTER_VALIDATE_IP)
            || preg_match('/^[A-Za-z0-9]([A-Za-z0-9.\-]{0,252})$/', $ip));
    }

/**
 * HTTP request.  Returns array(status, body), or null on failure.
 **/
    private static function http($url, $post = null, $accept = 'application/json', $timeout = self::TIMEOUT) {
        $headers = array('Accept: '.$accept);
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, array(
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CONNECTTIMEOUT => $timeout,
                CURLOPT_TIMEOUT        => $timeout + 2,
                CURLOPT_FOLLOWLOCATION => false,
                CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
                CURLOPT_HTTPHEADER     => $headers,
            ));
            if ($post !== null) {
                curl_setopt($ch, CURLOPT_POST, true);
                curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($post));
            }
            $body   = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($body === false)
                return null;
            return array($status, $body);
        }
        $opts = array('http' => array(
            'method'          => $post === null ? 'GET' : 'POST',
            'header'          => implode("\r\n", array_merge($headers,
                                    $post === null ? array() : array('Content-Type: application/x-www-form-urlencoded'))),
            'content'         => $post === null ? '' : http_build_query($post),
            'timeout'         => $timeout,
            'ignore_errors'   => true,
            'follow_location' => 0,
        ));
        $body = @file_get_contents($url, false, stream_context_create($opts));
        if ($body === false)
            return null;
        $status = 0;
        if (isset($http_response_header[0]) && preg_match('#\s(\d{3})\s#', $http_response_header[0], $m))
            $status = (int)$m[1];
        return array($status, $body);
    }

    private function url($path) {
        $host = strpos($this->ip, ':') !== false && $this->ip[0] !== '[' ? '['.$this->ip.']' : $this->ip;
        return 'http://'.$host.':'.$this->port.'/'.$path;
    }

    private function call($path, $post = null) {
        $r = self::http($this->url($path), $post);
        if ($r === null || $r[0] < 200 || $r[0] >= 300) {
            $this->connected = false;
            return null;
        }
        $this->connected = true;
        $json = json_decode($r[1], true);
        return $json === null ? $r[1] : $json;
    }

/**
 * Parse a boolean API response.
 **/
    private static function is_true($res) {
        if (is_array($res))
            $res = $res['bool'] ?? reset($res);
        if (is_string($res))
            $res = trim(strip_tags($res));
        return $res === true || $res === 'true' || $res === 1 || $res === '1';
    }

/**
 * Base URL of the backend API.
 **/
    public static function backend_url() {
        global $db;
        $env = getenv('MYTHTV_BACKEND_API') ?: ($_SERVER['MYTHTV_BACKEND_API'] ?? '');
        if ($env && preg_match('#^https?://[A-Za-z0-9.\-\[\]:]+/?$#', $env))
            return rtrim($env, '/');

        $get = function($value, $host = null) use ($db) {
            if (!is_object($db)) return null;
            return $host === null
                ? $db->query_col('SELECT data FROM settings WHERE value = ? AND (hostname IS NULL OR hostname = "") LIMIT 1', $value)
                : $db->query_col('SELECT data FROM settings WHERE value = ? AND hostname = ? LIMIT 1', $value, $host);
        };

        $addr = null;
        $port = null;
        $master = $get('MasterServerName');
        if ($master) {
            $addr = $get('BackendServerAddr', $master) ?: $get('BackendServerIP', $master) ?: $master;
            $port = $get('BackendStatusPort', $master);
        }
        if (!$addr)
            $addr = $get('MasterServerIP');
        if (!$port)
            $port = $get('BackendStatusPort') ?: 6544;
        if (!$addr || !self::valid_address($addr))
            $addr = 'localhost';
        if (strpos($addr, ':') !== false)
            $addr = '['.$addr.']';
        return 'http://'.$addr.':'.(int)$port;
    }

/**
 * Return all known frontends, keyed by name.
 **/
    public static function findFrontends() {
        static $cache = null;
        if ($cache !== null)
            return $cache;
        $list = array();

        $r = self::http(self::backend_url().'/Myth/GetFrontends');
        if ($r !== null && $r[0] == 200) {
            $json  = json_decode($r[1], true);
            $items = $json['FrontendList']['Frontends'] ?? array();
            if (is_array($items)) {
                foreach ($items as $fe) {
                    $name = (string)($fe['Name'] ?? '');
                    $ip   = (string)($fe['IP'] ?? '');
                    if ($name === '' || !self::valid_address($ip))
                        continue;
                    $online = $fe['OnLine'] ?? null;
                    $list[$name] = new RemoteFrontend($name, $ip, (int)($fe['Port'] ?? 6547) ?: 6547,
                                                      $online === true || $online === 'true' || $online === 1 || $online === '1');
                }
            }
        }

    // Additional frontends from the environment
        $extra = getenv('MYTHTV_FRONTENDS') ?: ($_SERVER['MYTHTV_FRONTENDS'] ?? '');
        foreach (array_filter(array_map('trim', explode(',', (string)$extra))) as $entry) {
            if (!preg_match('/^([^=]+)=([^:]+|\[[^\]]+\])(?::(\d+))?$/', $entry, $m))
                continue;
            $ip = trim($m[2], '[]');
            if (self::valid_address($ip))
                $list[trim($m[1])] = new RemoteFrontend(trim($m[1]), $ip, isset($m[3]) ? (int)$m[3] : 6547);
        }

        ksort($list, SORT_NATURAL | SORT_FLAG_CASE);
        return $cache = $list;
    }

    public function getHost()   { return $this->name; }
    public function getIP()     { return $this->ip; }
    public function isOnline()  { return $this->online; }

/**
 * Check that the frontend is responding.
 **/
    public function connect($timeout = 2) {
        return $this->status() !== null;
    }

    public function status() {
        $res = $this->call('Frontend/GetStatus');
        return is_array($res) ? ($res['FrontendStatus'] ?? $res) : null;
    }

    public function query_location() {
        $st = $this->status();
        if ($st === null)
            return 0;
        $state = $st['State'] ?? array();
        return (string)($state['currentlocation'] ?? $state['state'] ?? 'online');
    }

    public function send_key($key) {
        return self::is_true($this->call('Frontend/SendKey', array('Key' => $key)));
    }

/**
 * Send a jump point or action.
 **/
    public function send_jump($jump) {
        return self::is_true($this->call('Frontend/SendAction', array('Action' => $jump)));
    }

    public function play_program($chanid, $starttime) {
    // StartTime is expected in UTC
        $ts = ctype_digit((string)$starttime) ? (int)$starttime : strtotime((string)$starttime);
        if (!$ts)
            return false;
        return self::is_true($this->call('Frontend/PlayRecording', array(
            'ChanId'    => (int)$chanid,
            'StartTime' => gmdate('Y-m-d\TH:i:s\Z', $ts),
        )));
    }

    public function get_jump_points() {
        $res = $this->call('Frontend/GetActionList?Context=JumpPoints');
        return $res['FrontendActionList']['ActionList'] ?? array();
    }

/**
 * Frontend state as "key: value" lines.
 **/
    public function query($what) {
        $st = $this->status();
        if ($st === null)
            return null;
        $rows = array();
        foreach (($st['State'] ?? array()) as $k => $v)
            if (!is_array($v))
                $rows[] = "$k: $v";
        return $rows;
    }

}

<?php
/**
 * This file handles all of the basic session-related information.
 *
 * It also uses the global variable $db, so it must be called from init.php
 * *after* the database connection has been established.
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 * @uses        $db
 *
 **/

// Start the session
    session_name('mythweb_id');
    session_set_cookie_params([
        'lifetime' => 60 * 60 * 24 * 30, // 30 day timeout on cookies
        'path'     => '/',
        'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on'),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    ini_set('session.gc_maxlifetime', 60 * 60 * 24 * 30);   // 30 day timeout on sessions
    class MythWebSessionHandler implements SessionHandlerInterface {
        public function open($path, $name): bool       { return true; }
        public function close(): bool                  { return true; }
        public function read($id): string|false        { return sess_read($id); }
        public function write($id, $data): bool        { return (bool)sess_write($id, $data); }
        public function destroy($id): bool             { return (bool)sess_destroy($id); }
        public function gc($max_lifetime): int|false   { return sess_gc($max_lifetime) ? 0 : false; }
    }
    session_set_save_handler(new MythWebSessionHandler(), false);
    session_start();
    if (PHP_VERSION_ID < 70300) {
        setcookie(session_name(), session_id(), [
            'expires'  => time() + 60 * 60 * 24 * 30,  // Update 30 day timeout
            'path'     => '/',
            'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on'),
            'httponly' => true,
            'samesite' => 'Strict',
        ]);
    } else {
        setcookie(session_name(), session_id(), [
            'expires'  => time() + 60*60*24*30,
            'path'     => '/',
            'secure'   => (($_SERVER['HTTPS'] ?? '') === 'on'),
            'httponly' => true,
            'samesite' => 'Strict'
        ]);
    }

// Register a destruction handler for the db object, since the guys who write
// PHP are smoking something and think objects should be destroyed before the
// sessions get written:  http://us2.php.net/session_set_save_handler
    global $db;
    if (is_object($db) && method_exists($db, 'register_destruct_handler')) {
        $db->register_destruct_handler('session_write_close');
    }

/*
 *  The functions defined below are referenced above in session_set_save_handler()
/*/

/**
 * We don't actually have to do anything for open and close, since we connected to the database in init.php
 **/
    function sess_do_nothing() {
        return true;
    }

/**
 * Read the session data from the database
 **/
    function sess_read($id) {
        global $db;
        $remote_user = $_SERVER['REMOTE_USER'] ?? '';
        if (!empty($remote_user))
            $id = 'user:'.$remote_user;
        $data = $db->query_col('SELECT data
                                  FROM mythweb_sessions
                                 WHERE id = ?',
                               $id
                               );
        if ($data)
            return (string)$data;

        return '';
    }

/**
 * Write the session data to the database
 **/
    function sess_write($id, $data) {
        global $db;
        if (empty($db))
            return false;
        $remote_user = $_SERVER['REMOTE_USER'] ?? '';
        if (!empty($remote_user))
            $id = 'user:'.$remote_user;
        $db->query('REPLACE INTO mythweb_sessions (id, modified, data) VALUES (?,CURRENT_TIMESTAMP,?)',
                   $id, $data);
        if (!$db->affected_rows())
            return false;
    // Return true
        return true;
    }

/**
 * Destroy the session
 **/
    function sess_destroy($id) {
        global $db;
        $remote_user = $_SERVER['REMOTE_USER'] ?? '';
        if (!empty($remote_user))
            $id = 'user:'.$remote_user;
        $db->query('DELETE FROM mythweb_sessions WHERE id=?', $id);
        return true;
    }

/**
 * Clear out any old sessions (we override $maxlifetime with our own variable)
 **/
    function sess_gc($maxlifetime) {
        global $db;
        $db->query('DELETE FROM mythweb_sessions WHERE NOW() > DATE_ADD(modified, INTERVAL ? SECOND) AND id != "default"',
                   $maxlifetime);
        return true;
    }
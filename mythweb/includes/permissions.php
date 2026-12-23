<?php
/**
 * Account permissions, stored in mythweb_users
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

/**
 * @return array translated permission names, by mythweb_users column
 **/
    function permission_names() {
        return array('isAdmin'     => t('Admin'),
                     'allowRemote' => t('Remote'),
                     'allowMusic'  => t('Music'),
                     'allowVideo'  => t('Video'),
                     'allowDelete' => t('Delete Recordings'));
    }

/**
 * @return array the mythweb_users row of the current session, or null
 **/
    function current_account() {
        global $db;
        static $account = null;
        if (is_null($account) && !empty($_SESSION['user_token']))
            $account = $db->query_assoc('SELECT username, isAdmin, allowRemote, allowMusic, allowVideo, allowDelete
                                           FROM mythweb_users
                                          WHERE token = ?',
                                        $_SESSION['user_token']);
        return $account;
    }

    function user_allowed($permission) {
        $account = current_account();
        return !empty($account[$permission]);
    }

/**
 * Stop with an error if the current account doesn't have a permission
 **/
    function require_permission($permission) {
        if (user_allowed($permission))
            return;
        http_response_code(403);
        header('Content-Type: text/plain; charset=UTF-8');
        exit(t('You do not have permission to do this.'));
    }

/**
 * Create an account.  Used by the login page (first admin) and the Security settings.
 * The caller checks who is allowed to, and makes sure only one request does this at a time.
 *
 * @param mixed $username     as typed in
 * @param mixed $key          stored key from js/account_keys.js
 * @param array $permissions  1 or 0, by mythweb_users column
 *
 * @return string an untranslated error, or null on success
 **/
    function add_account($username, $key, $permissions) {
        global $db;
        $username = is_string($username) ? strtolower(trim($username)) : '';
        if ($username !== sanitize_username($username) || strlen($username) < 4 || strlen($username) > 128)
            return 'Usernames need at least 4 letters, numbers, dots, dashes or underscores.';
        if (!is_string($key) || !is_valid_hex($key, 64))
            return 'JavaScript is needed to set a password.';
        if ($db->query_col('SELECT COUNT(*) FROM mythweb_users WHERE username = ?', $username))
            return 'That username is already taken.';
        $db->query('INSERT INTO mythweb_users (username, stored_key, token, isAdmin, allowRemote, allowMusic, allowVideo, allowDelete)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
                   $username, $key, bin2hex(random_bytes(32)),
                   $permissions['isAdmin'], $permissions['allowRemote'], $permissions['allowMusic'],
                   $permissions['allowVideo'], $permissions['allowDelete']);
        return null;
    }

/**
 * Change an account's password, and log it out everywhere
 *
 * @param mixed $key  stored key from js/account_keys.js
 *
 * @return string an untranslated error, or null on success
 **/
    function set_password($username, $key) {
        global $db;
        if (!is_string($key) || !is_valid_hex($key, 64))
            return 'JavaScript is needed to set a password.';
        $token = bin2hex(random_bytes(32));
        $db->query('UPDATE mythweb_users SET stored_key = ?, token = ? WHERE username = ?',
                   $key, $token, $username);
    // Stay logged in here when it's your own account
        if ($username === current_account()['username'])
            $_SESSION['user_token'] = $token;
        return null;
    }

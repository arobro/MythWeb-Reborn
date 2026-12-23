<?php
/**
 * Set the permissions of each account
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Security
 *
 **/

    require_permission('isAdmin');

    $columns = array_keys(permission_names());
    $myself  = current_account()['username'];

/**
 * Lock the accounts, so that two admins can't remove each other
 *
 * @return array the accounts by username, or null if you're no longer an admin
 **/
    function lock_accounts() {
        global $db;
        $db->query('START TRANSACTION');
        $accounts = $db->query_keyed_list_assoc('username', 'SELECT username, isAdmin FROM mythweb_users FOR UPDATE');
        if (!empty($accounts[current_account()['username']]['isAdmin']))
            return $accounts;
        $db->query('ROLLBACK');
        add_error(t('You do not have permission to do this.'));
        return null;
    }

/**
 * Undo the change and show the error, or keep it and reload the page with a message
 **/
    function finish_change($error, $message) {
        global $db;
        if (is_null($error)) {
            $db->query('COMMIT');
            redirect_browser(form_action.'?'.$message.'=1');
        }
        $db->query('ROLLBACK');
        add_error(t($error));
    }

// Save?
    if (!empty($_POST['save'])) {
        $posted = is_array($_POST['permissions'] ?? null) ? $_POST['permissions'] : array();
        $listed = is_array($_POST['accounts'] ?? null)    ? $_POST['accounts']    : array();

        $accounts = lock_accounts();
        if ($accounts) {
            foreach (array_map('strval', array_keys($accounts)) as $username) {
            // Accounts that weren't on the form keep their permissions
                if (!in_array($username, $listed, true))
                    continue;
                $values = array();
                foreach ($columns as $column)
                    $values[$column] = empty($posted[$username][$column]) ? 0 : 1;
            // You can't remove your own admin rights
                if ($username === $myself)
                    $values['isAdmin'] = 1;
                $db->query('UPDATE mythweb_users
                               SET isAdmin = ?, allowRemote = ?, allowMusic = ?, allowVideo = ?, allowDelete = ?
                             WHERE username = ?',
                           $values['isAdmin'], $values['allowRemote'], $values['allowMusic'],
                           $values['allowVideo'], $values['allowDelete'], $username);
            }
            finish_change(null, 'saved');
        }
    }

// Permissions of the new account, by default everything except admin
    $New_Account = array_merge(array_fill_keys($columns, 1), array('username' => '', 'isAdmin' => 0));

// Add an account?
    if (!empty($_POST['add'])) {
        $posted = is_array($_POST['new_permissions'] ?? null) ? $_POST['new_permissions'] : array();
        foreach ($columns as $column)
            $New_Account[$column] = empty($posted[$column]) ? 0 : 1;
        $New_Account['username'] = is_string($_POST['new_username'] ?? null) ? $_POST['new_username'] : '';

        if (lock_accounts()) {
            $error = add_account($New_Account['username'], $_POST['new_key'] ?? '', $New_Account);
            finish_change($error, 'added');
        }
    }

// Delete an account?  Not your own, so that there's always an admin.
    if (!empty($_POST['delete']) && is_string($_POST['delete'])) {
        $username = $_POST['delete'];
        $accounts = lock_accounts();
        if ($accounts) {
            $error = 'You do not have permission to do this.';
            if (isset($accounts[$username]) && $username !== $myself) {
                $db->query('DELETE FROM mythweb_users WHERE username = ?', $username);
                $error = null;
            }
            finish_change($error, 'deleted');
        }
    }

// Change a password?
    if (!empty($_POST['change_password'])) {
        $username = is_string($_POST['password_account'] ?? null) ? $_POST['password_account'] : '';
        $accounts = lock_accounts();
        if ($accounts) {
            $error = 'You do not have permission to do this.';
            if (isset($accounts[$username]))
                $error = set_password($username, $_POST['password_key'] ?? '');
            finish_change($error, 'password');
        }
    }

    $Accounts = $db->query_list_assoc('SELECT username, isAdmin, allowRemote, allowMusic, allowVideo, allowDelete
                                         FROM mythweb_users
                                     ORDER BY username');

// These settings are limited to MythWeb itself
    $Settings_Hosts = 'MythWeb';

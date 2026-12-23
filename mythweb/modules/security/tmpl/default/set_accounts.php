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

    $span     = count(permission_names()) + 2;
    $messages = array('saved'    => t('Permissions saved.'),
                      'added'    => t('Account added.'),
                      'deleted'  => t('Account deleted.'),
                      'password' => t('Password changed.'));
?>

<form class="form" method="post" action="<?php echo form_action ?>">

<table border="0" cellspacing="0" cellpadding="6">
<?php foreach (array_intersect_key($messages, $_GET) as $message) { ?>
<tr>
    <td colspan="<?php echo $span ?>"><b><?php echo $message ?></b></td>
</tr>
<?php } ?>
<tr class="x-sep">
    <th><?php echo t('Account') ?></th>
<?php foreach (permission_names() as $name) { ?>
    <th><?php echo html_entities($name) ?></th>
<?php } ?>
    <th></th>
</tr>
<?php
    foreach ($Accounts as $account) {
        $username = html_entities($account['username']);
?>
<tr class="x-sep">
    <th scope="row"><input type="hidden" name="accounts[]" value="<?php echo $username ?>"><?php
        echo ucfirst($username);
        if ($account['username'] === $myself)
            echo ' (', t('you'), ')';
    ?></th>
<?php   foreach (permission_names() as $column => $name) { ?>
    <td align="center"><input class="radio" type="checkbox" name="permissions[<?php echo $username ?>][<?php echo $column ?>]" value="1"
        aria-label="<?php echo ucfirst($username), ': ', html_entities($name) ?>"<?php
        if ($account[$column]) echo ' CHECKED';
        if ($column == 'isAdmin' && $account['username'] === $myself) echo ' DISABLED';
    ?>></td>
<?php   } ?>
    <td><?php if ($account['username'] !== $myself) { ?>
        <button type="submit" form="delete_account" class="submit" name="delete" value="<?php echo $username ?>"
            data-confirm="<?php echo html_entities(t('Delete the account "$1"?', ucfirst($account['username']))) ?>"><?php echo t('Delete') ?></button>
    <?php } ?></td>
</tr>
<?php
    }
?>
<tr>
    <td align="center" colspan="<?php echo $span ?>">
        <input type="reset"  class="submit" value="<?php echo t('Reset') ?>">
        <input type="submit" class="submit" name="save" value="<?php echo t('Save') ?>">
    </td>
</tr>
<tr class="x-sep">
    <td colspan="<?php echo $span ?>"><b><?php echo t('New account') ?></b></td>
</tr>
<tr>
    <td><input type="text" form="new_account" name="new_username" size="16" required minlength="4" maxlength="128" pattern="[a-zA-Z0-9_.\-]+"
        autocomplete="off" autocapitalize="none" value="<?php echo html_entities($New_Account['username']) ?>"
        placeholder="<?php echo html_entities(t('Username')) ?>" aria-label="<?php echo html_entities(t('Username')) ?>"
        title="<?php echo html_entities(t('Usernames need at least 4 letters, numbers, dots, dashes or underscores.')) ?>"></td>
<?php foreach (permission_names() as $column => $name) { ?>
    <td align="center"><input class="radio" type="checkbox" form="new_account" name="new_permissions[<?php echo $column ?>]" value="1"
        aria-label="<?php echo html_entities(t('New account').': '.$name) ?>"<?php if ($New_Account[$column]) echo ' CHECKED' ?>></td>
<?php } ?>
    <td></td>
</tr>
<tr class="x-sep">
    <td colspan="<?php echo $span ?>">
        <input type="password" form="new_account" id="new_password" size="16" required minlength="5" autocomplete="new-password"
            placeholder="<?php echo html_entities(t('Password')) ?>" aria-label="<?php echo html_entities(t('Password')) ?>">
        <input type="password" form="new_account" id="new_password2" size="16" required autocomplete="new-password"
            placeholder="<?php echo html_entities(t('Confirm password')) ?>" aria-label="<?php echo html_entities(t('Confirm password')) ?>">
        <input type="submit" form="new_account" class="submit" name="add" value="<?php echo t('Add') ?>">
    </td>
</tr>
<tr class="x-sep">
    <td colspan="<?php echo $span ?>"><b><?php echo t('Change password') ?></b></td>
</tr>
<tr class="x-sep">
    <td colspan="<?php echo $span ?>">
        <select form="change_password" name="password_account" aria-label="<?php echo html_entities(t('Account')) ?>">
<?php foreach ($Accounts as $account) { ?>
            <option value="<?php echo html_entities($account['username']) ?>"<?php if ($account['username'] === $myself) echo ' SELECTED' ?>><?php
                echo html_entities(ucfirst($account['username'])) ?></option>
<?php } ?>
        </select>
        <input type="password" form="change_password" id="password" size="16" required minlength="5" autocomplete="new-password"
            placeholder="<?php echo html_entities(t('New password')) ?>" aria-label="<?php echo html_entities(t('New password')) ?>">
        <input type="password" form="change_password" id="password2" size="16" required autocomplete="new-password"
            placeholder="<?php echo html_entities(t('Confirm password')) ?>" aria-label="<?php echo html_entities(t('Confirm password')) ?>">
        <input type="submit" form="change_password" class="submit" name="change_password" value="<?php echo t('Change') ?>">
    </td>
</tr>
</table>

</form>

<form method="post" action="<?php echo form_action ?>" id="new_account">
    <input type="hidden" name="new_key" id="new_key">
</form>
<form method="post" action="<?php echo form_action ?>" id="change_password">
    <input type="hidden" name="password_key" id="password_key">
</form>
<form method="post" action="<?php echo form_action ?>" id="delete_account"></form>

<script src="<?php echo root_url ?>js/crypto-js.min.js"></script>
<script src="<?php echo root_url ?>js/account_keys.js"></script>
<script>
// Send only the derived key, never the password (the password boxes have no name)
function password_form(form, password, confirm, key) {
    form     = document.getElementById(form);
    password = document.getElementById(password);
    confirm  = document.getElementById(confirm);

    function check() {
        confirm.setCustomValidity(confirm.value === password.value ? '' : <?php
            echo json_encode(t('The passwords do not match.'), JSON_HEX_TAG) ?>);
    }
    password.addEventListener('input', check);
    confirm.addEventListener('input', check);
    form.addEventListener('submit', function() {
        document.getElementById(key).value = deriveClientKeys(password.value, ACCOUNT_SALT).storedKeyHex;
    });
}
password_form('new_account', 'new_password', 'new_password2', 'new_key');
password_form('change_password', 'password', 'password2', 'password_key');

document.getElementById('delete_account').addEventListener('submit', function(e) {
    if (!confirm(e.submitter.dataset.confirm)) e.preventDefault();
});
</script>

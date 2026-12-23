<?php
/**
 * Shown when the database refuses the login
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

    $status = 503;
    $header = 'Database Access Denied';
    $text   = "MythWeb's database login is wrong or missing.\n\n"
             ."Check the db_* lines in the MythWeb Apache settings.";
    require 'modules/_shared/tmpl/_errors/page.php';

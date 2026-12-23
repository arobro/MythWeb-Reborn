<?php
/**
 * Shown when the database cannot be used. The details are only in the log.
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

    $status = 503;
    $header = 'Database Error';
    $text   = "MythWeb can't use the database.\n\n"
             ."The details are in the web server's error log. On Ubuntu and Debian that is /var/log/apache2/error.log";
    require 'modules/_shared/tmpl/_errors/page.php';

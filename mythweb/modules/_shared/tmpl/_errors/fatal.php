<?php
/**
 * Shown when MythWeb has to stop. The details are only in the log.
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

    $status = 500;
    $header = 'Fatal Error';
    $text   = "Something went wrong.\n\n"
             ."The details are in the web server's error log. On Ubuntu and Debian that is /var/log/apache2/error.log";
    require 'modules/_shared/tmpl/_errors/page.php';

<?php
/**
 * Display/save mythweb session settings
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Stream
 *
 **/

// Save?
    if (!empty($_POST['save']))
        setting('WebStreamHttp', null, !empty($_POST['force_http']) ? 1 : 0);

// These settings are limited to MythWeb itself
    $Settings_Hosts = 'MythWeb';

<?php
/**
 * Set the size and bitrates for video playback
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Settings
 *
 **/

// Save?
    if (!empty($_POST['save'])) {
        $width    = (int)($_POST['width'] ?? 0);
        $vbitrate = (int)($_POST['vbitrate'] ?? 0);
        $abitrate = (int)($_POST['abitrate'] ?? 0);

        setting('WebFLV_w',  null, $width > 0 ? max(160, $width) : 320);
        setting('WebFLV_vb', null, $vbitrate > 0 ? $vbitrate : 256);
        setting('WebFLV_ab', null, $abitrate > 0 ? $abitrate : 64);
    }

// These settings are limited to MythWeb itself
    $Settings_Hosts = 'MythWeb';
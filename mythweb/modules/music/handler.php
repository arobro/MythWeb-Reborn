<?php
/**
 * MythMusic browser
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Music
 *
 **/

// Streaming handler will exit on its own
    if (($Path[1] ?? '') == 'stream') {
        require_once 'modules/music/stream.php';
    }

// JSON API will exit on its own
    if (($Path[1] ?? '') == 'api') {
        require_once 'modules/music/api.php';
    }

// Load the player
    require_once tmpl_dir.'music.php';

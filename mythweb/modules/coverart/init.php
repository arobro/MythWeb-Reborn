<?php
/**
 * Initialization routines for the MythWeb Video Coverart module
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Video Coverart
 *
 **/

    if (!user_allowed('allowVideo'))
        return;

    $Modules['coverart'] = [
        'path'   => 'coverart',
        'hidden' => true,
    ];
?>

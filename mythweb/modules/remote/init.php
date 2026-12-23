<?php
/**
 * Initialization routines for the MythFrontend Remote Control
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Remote
 *
 **/

    if (!user_allowed('allowRemote'))
        return;

// Add the module
    $Modules['remote'] = array('path'        => 'remote',
                               'sort'        => 6,
                               'name'        => t('Remote'),
                               'links'       => array('buttons' => t('Remote'),
                                                      'keys'    => t('Keyboard'),
                                                     ),
                              );

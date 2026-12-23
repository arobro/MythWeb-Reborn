<?php
/**
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Settings
 **/

    if (!user_allowed('isAdmin'))
        return;

    $Settings['database'] = array('name'    => t('Database'),
                                  'choices' => array('settings' => t('Database Health'),
                                                    ),
                                  'default' => 'settings',
                                 );

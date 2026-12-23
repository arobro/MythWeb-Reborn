<?php
/**
 * Initialization routines for the MythWeb Security module
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Security
 *
 **/

    if (!user_allowed('isAdmin'))
        return;

    $Settings['security'] = array('name'    => t('Security'),
                                  'choices' => array('accounts'  => t('Account Permissions'),
                                                     'checklist' => 'Security Checklist',
                                                    ),
                                  'default' => 'accounts',
                                 );

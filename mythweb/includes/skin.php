<?php
/**
 * This file is part of MythWeb, a php-based interface for MythTV.
 * See http://www.mythtv.org/ for details.
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

/*  So the order we do things is the following:
   If the user is attempting to reset the template, use that value
   Else the cookie is set, use it's value
   Else try to auto-detect mobile or non-js/image browser
   If that fails, use the stored session default
*/

// Figure out the template
    $tmpl = $_SESSION['tmpl'] ?? 'default';
    $user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';

    if (isset($_REQUEST['RESET_TMPL']))
        $tmpl = _or($_REQUEST['RESET_TMPL'], 'default');
    elseif (isset($_REQUEST['RESET_TEMPLATE']))
        $tmpl = _or($_REQUEST['RESET_TEMPLATE'], 'default');

    if (!is_string($tmpl) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $tmpl)
            || !file_exists(modules_path.'/_shared/tmpl/'.$tmpl.'/welcome.php'))
        $tmpl = 'default';

// Figure out the skin
    $skin = $_SESSION['skin'] ?? 'default';

    if (isset($_REQUEST['RESET_SKIN']))
        $skin = _or($_REQUEST['RESET_SKIN'], 'default');

    if (!is_string($skin) || !preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]*$/', $skin)
            || !is_dir('skins/'.$skin.'/img/'))
        $skin = 'default';

    if (isset($_SESSION['tmpl']) && $_SESSION['tmpl'] !== $tmpl && !isset($_REQUEST['RESET_TMPL']) && !isset($_REQUEST['RESET_TEMPLATE']))
        $_SESSION['tmpl'] = $tmpl;
    if (isset($_SESSION['skin']) && $_SESSION['skin'] !== $skin && !isset($_REQUEST['RESET_SKIN']))
        $_SESSION['skin'] = $skin;

// We do want to over-ride the template for some paths.
// We do this after setting because certain templates
// Should never be stored as the normal end-user view
    if (isset($Path[0]) && ($Path[0] == 'rss' || $Path[0] == 'ical'))
        $tmpl = $Path[0];

// And now we define the paths
    define('skin',          $skin );
    define('skin_url',      root_url.'skins/'.skin.'/' );
    define('skin_img_url',  skin_url.'img/' );

    define('tmpl',          $tmpl );
    define('tmpl_dir',      'modules/'.module.'/tmpl/'.tmpl.'/' );
<?php
/**
 * This header file is shared by all MythWeb modules.
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

// UTF-8 content
    header("Content-Type: text/html; charset=utf-8");
    ob_end_flush();

// Globals
    global $headers, $page_title;

// Create the category legend popup and stick it at the end of the document for now.
    global $Categories;
    if (!empty($Categories)) {
        $legend = <<<EOF
<table width="400" style="background-color: #003060;" border="1" cellpadding="0" cellspacing="0">
<tr>
    <td><table width="400" style="background-color: #003060;" class="small" cellpadding="5" cellspacing="5">
        <tr>
EOF;
        $legend .= "\t\t\t<td colspan=\"3\">".t('Category Legend').':</td>';
        $count = 0;
        foreach ($Categories as $cat => $details) {
            if ($count++ % 3 == 0)
                $legend .= "\n\t\t</tr><tr>\n";
            $legend .= "\t\t\t<td class=\"cat_$cat\" align=\"center\"><b>".html_entities($details[0])."</b></td>\n";
        }
        $legend .= <<<EOF
        </tr>
        </table></td>
</tr>
</table>
EOF;
    }

?>
<!DOCTYPE html>
<html>
<head>
    <base href="<?php echo root_url; ?>">
    <title><?php echo html_entities($page_title) ?></title>

    <link rel="icon"          href="<?php echo skin_url ?>img/favicon.ico" type="image/x-icon">
    <link rel="shortcut icon" href="<?php echo skin_url ?>img/favicon.ico" type="image/x-icon">

    <link rel="apple-touch-icon" href="<?php echo skin_url ?>img/apple-touch-icons/apple-touch-icon.png" />
    <link rel="apple-touch-icon" sizes="72x72" href="<?php echo skin_url ?>img/apple-touch-icons/apple-touch-icon-72x72.png" />
    <link rel="apple-touch-icon" sizes="114x114" href="<?php echo skin_url ?>img/apple-touch-icons/apple-touch-icon-114x114.png" />

    <link type="application/opensearchdescription+xml" rel="search" href="tv/opensearch?type=xml" title="MythTV">

    <meta http-equiv="content-type" content="text/html; charset=utf-8">
    <meta name="robots" content="noindex, nofollow">
	<meta name="viewport" content="width=device-width, user-scalable=no, initial-scale=1.0">
    <meta name="csrf-token" content="<?php echo htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') ?>">
    <script src="<?php echo root_url ?>js/csrf.js"></script>

    <link rel="stylesheet" type="text/css" href="<?php echo skin_url ?>theme.css">
    <link rel="stylesheet" type="text/css" href="<?php echo skin_url ?>/style.css">
    <link rel="stylesheet" type="text/css" href="<?php echo skin_url ?>/header.css">
    <link rel="stylesheet" type="text/css" href="<?php echo root_url ?>skins/nav_common.css">
    <link rel="stylesheet" type="text/css" href="<?php echo root_url ?>skins/tooltip.css">
    <link rel="stylesheet" type="text/css" href="<?php echo root_url ?>skins/dialog.css">
    <link rel="stylesheet" type="text/css" href="<?php echo skin_url ?>/programming.css">

<?php
    if (!empty($headers) && is_array($headers))
        foreach ($headers as $header)
            if (strpos($header, 'text/css') !== false)
                echo $header."\n";
// Not on phones, held either way up
    if (!empty($_SESSION['tv_mode']) && is_file('skins/'.skin.'/tv_mode.css'))
        echo '    <link rel="stylesheet" type="text/css" media="(min-width: 601px) and (min-height: 481px)" href="'.skin_url.'tv_mode.css">'."\n";
?>

    <script type="text/javascript" src="js/utils.js"></script>
    <script type="text/javascript" src="js/table_sort.js"></script>
    <script src="<?php echo root_url ?>js/tooltip.js"></script>

	
<?php
    if (!empty($headers) && is_array($headers))
        foreach ($headers as $header)
            if (strpos($header, 'text/css') === false)
                echo $header."\n";
?>

</head>

<body>

<div id="page_header" class="clearfix">
    <div id="logo_box">
        <a id="mythtv_logo" href="<?php echo root_url; ?>">
        <img src="<?php echo skin_url ?>img/mythtv-logo.png" alt="MythTV" class="alpha_png">
        </a>
    </div>
    <div id="sections">
<?php
    if (Modules::getModule('tv')) {
?>
        <a id="tv_link"<?php if ($Path[0] == 'tv') echo ' class="current_section"' ?> href="tv" onmouseover="return help_text('<?php echo str_replace("'", "\\'", t('TV functions, including recorded programs.')) ?>')" onmouseout="return help_text()">
            <img src="<?php echo skin_url ?>img/tv.png" class="alpha_png" alt="MythTV">
            <span style="display: none;"><?php echo t('Television'); ?></span>
        </a>
<?php
    }
    if (Modules::getModule('music')) {
?>
        <a id="music_link"<?php if ($Path[0] == 'music') echo ' class="current_section"' ?> href="music" onmouseover="return help_text('<?php echo str_replace("'", "\\'", t('MythMusic on the web.')) ?>')" onmouseout="return help_text()">
            <img src="<?php echo skin_url ?>img/music.png" class="alpha_png" alt="MythMusic">
            <span style="display: none;"><?php echo t('Music'); ?></span>
        </a>
<?php
      }
      if (Modules::getModule('video')) {
?>
        <a id="video_link"<?php if ($Path[0] == 'video') echo ' class="current_section"' ?> href="video" onmouseover="return help_text('<?php echo str_replace("'", "\\'", t('MythVideo on the web.')) ?>')" onmouseout="return help_text()">
            <img src="<?php echo skin_url ?>img/video.png" class="alpha_png" alt="MythVideo">
            <span style="display: none;"><?php echo t('Videos'); ?></span>
        </a>
<?php
      }
      if (Modules::getModule('weather')) {
?>
        <a id="weather_link"<?php if ($Path[0] == 'weather') echo ' class="current_section"' ?> href="weather" onmouseover="return help_text('<?php echo str_replace("'", "\\'", t('MythWeb Weather.')) ?>')" onmouseout="return help_text()">
            <img src="<?php echo skin_url ?>img/weather.png" class="alpha_png" alt="MythWeather">
            <span style="display: none;"><?php echo t('Weather'); ?></span>
        </a>
<?php
      }
?>
        <a id="settings_link"<?php if ($Path[0] == 'settings') echo ' class="current_section"' ?> href="settings" onmouseover="return help_text('<?php echo str_replace("'", "\\'", t('Edit MythWeb and some MythTV settings.')) ?>')" onmouseout="return help_text()">
            <img src="<?php echo skin_url ?>img/settings.png" class="alpha_png" alt="<?php echo t('Settings') ?>">
            <span style="display: none;"><?php echo t('Settings'); ?></span>
        </a>
    </div>
    <div id="extra_header">
        <div id="help_wrapper">
            <div id="help_box">
                <div id="help_text_default" style="position:relative;">
                MythWeb: <?php echo date($_SESSION['date_statusbar2'], time()) ?>
                </div>
                <div id="help_text" style="display:none;">
                </div>
                <button type="button" id="user_menu_open" aria-controls="user_menu" aria-expanded="false"><span><?php
                    echo t('Welcome $1', html_entities(ucfirst(current_account()['username'])))
                ?></span></button>
            </div>
            <div id="user_menu" hidden>
<?php if (user_allowed('isAdmin')) { ?>
                <span><?php echo t('Type'), ': ', t('Admin') ?></span>
<?php } ?>
                <a href="<?php echo root_url ?>?logout=1"><?php echo t('Logout') ?></a>
            </div>
        </div>
        <?php if (Modules::getModule('tv')) { ?>
        <div id="search">
            <form action="tv/search" method="get">
                <div id="simple_search">
                    <input type="hidden" name="type" value="q">
                    <input id="search_text" type="text" name="s" size="15" value="">
                    <input id="search_submit" type="submit" class="submit" name="search" value="<?php echo t('Search') ?>">
                    <span class="search-advanced">(<a href="tv/search"><?php echo t('Advanced') ?></a>)</span>
                </div>
            </form>
        </div>
        <?php } ?>
    </div>
</div>

<div id="command_choices_container" class="menu menu_border_t menu_border_b">
    <div id="command_choices">
        <a href="" <?php
            if (!empty($Path[1]) && $Path[1] == 'list') {
                echo show_popup('category_legend', $legend);
            }
        ?>>MythTV:</a> &nbsp; &nbsp;

        <?php if (Modules::getModule('tv')) { ?>
            <a href="tv/list"><?php echo t('Listings') ?></a>
            <span class="sep">&nbsp; | &nbsp;</span>

            <a href="tv/searches"><?php echo t('Searches') ?></a>
            <span class="sep">&nbsp; | &nbsp;</span>

            <a href="tv/schedules"><?php echo t('Recording Schedules') ?></a>
            <span class="sub-links">(<a href="tv/schedules/manual"><?php echo t('Manual') ?></a>, <a href="tv/schedules/custom"><?php echo t('Custom') ?></a>)</span>
            <span class="sep">&nbsp; | &nbsp;</span>

            <a href="tv/upcoming"><?php echo t('Upcoming Recordings') ?></a>
            <span class="sep">&nbsp; | &nbsp;</span>

            <a href="tv/recorded"><?php echo t('Recorded Programs') ?></a>
            <span class="sep">&nbsp; | &nbsp;</span>
        <?php } ?>

        <a href="status"><?php echo t('Backend Status') ?></a>

        <?php if (Modules::getModule('backend_log')) { ?>
            <span class="sep">&nbsp; | &nbsp;</span>
            <a href="backend_log"><?php echo t('Backend Logs') ?></a>
        <?php } ?>
    </div>
<?php
// Compact navigation for small screens
    $nav_path    = isset($GLOBALS['Path']) && is_array($GLOBALS['Path']) ? $GLOBALS['Path'] : array();
    $nav_current = implode('/', array_slice(array_filter($nav_path, 'strlen'), 0, 3));
    $nav_link = function($href, $label) use ($nav_current) {
        $active = $href !== '' && ($nav_current === $href || strpos($nav_current.'/', $href.'/') === 0);
        return '<a href="'.html_entities($href).'"'.($active ? ' class="nav-current" aria-current="page"' : '').'>'
              .html_entities($label).'</a>';
    };
?>
    <div id="nav_compact">
        <button type="button" id="nav_all_open" aria-controls="nav_all" aria-expanded="false">
            <span class="nav-burger" aria-hidden="true"></span><?php echo t('All') ?>
        </button>
        <a href="<?php echo root_url ?>">MythTV</a>
        <?php if (Modules::getModule('tv')) echo $nav_link('tv/list', t('Listings')), $nav_link('tv/upcoming', t('Upcoming Recordings')), $nav_link('tv/recorded', t('Recorded Programs')); ?>
    </div>
</div>

<div id="nav_all" role="dialog" aria-modal="true" aria-label="<?php echo html_entities(t('All')) ?>" hidden>
    <div class="nav-all-head">
        <a href="<?php echo root_url ?>" class="nav-all-title">MythTV</a>
        <button type="button" id="nav_all_close" aria-label="<?php echo html_entities(t('Cancel')) ?>">&times;</button>
    </div>
    <div class="nav-all-body">
<?php if (Modules::getModule('tv')) { ?>
        <ul>
            <li><?php echo $nav_link('tv/list', t('Listings')) ?></li>
            <li><?php echo $nav_link('tv/searches', t('Searches')) ?></li>
            <li><?php echo $nav_link('tv/schedules', t('Recording Schedules')) ?></li>
            <li class="nav-sub"><?php echo $nav_link('tv/schedules/manual', t('Manual')) ?></li>
            <li class="nav-sub"><?php echo $nav_link('tv/schedules/custom', t('Custom')) ?></li>
            <li><?php echo $nav_link('tv/upcoming', t('Upcoming Recordings')) ?></li>
            <li><?php echo $nav_link('tv/recorded', t('Recorded Programs')) ?></li>
        </ul>
<?php } ?>
        <ul>
            <li><?php echo $nav_link('status', t('Backend Status')) ?></li>
<?php if (Modules::getModule('backend_log')) { ?>
            <li><?php echo $nav_link('backend_log', t('Backend Logs')) ?></li>
<?php } ?>
        </ul>
<?php
    $nav_modules = array();
    foreach (Modules::getModules() as $id => $module) {
        if (in_array($id, array('tv', 'status', 'backend_log'), true) || empty($module['path']))
            continue;
        $nav_modules[] = '            <li>'.$nav_link($module['path'], strip_tags($module['name'])).'</li>';
    }
    if (!array_key_exists('settings', Modules::getModules(true)))
        $nav_modules[] = '            <li>'.$nav_link('settings', t('Settings')).'</li>';
    if ($nav_modules) {
        echo "        <ul>\n", implode("\n", $nav_modules), "\n        </ul>\n";
    }
?>
    </div>
</div>

<script type="text/javascript">
(function() {
    var menu  = document.getElementById('nav_all');
    var open  = document.getElementById('nav_all_open');
    var close = document.getElementById('nav_all_close');
    if (!menu || !open || !close) return;

    function show(on) {
        menu.hidden = !on;
        open.setAttribute('aria-expanded', on ? 'true' : 'false');
        document.documentElement.classList.toggle('nav-all-open', on);
        (on ? close : open).focus();
    }

    open.addEventListener('click', function() { show(true); });
    close.addEventListener('click', function() { show(false); });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && !menu.hidden) show(false);
    });
    menu.addEventListener('click', function(e) {
        if (e.target.closest('a')) show(false);
    });
})();

(function() {
    var menu = document.getElementById('user_menu');
    var open = document.getElementById('user_menu_open');

    function show(on) {
        menu.hidden = !on;
        open.setAttribute('aria-expanded', on ? 'true' : 'false');
    }

    open.addEventListener('click', function() { show(menu.hidden); });
    document.addEventListener('click', function(e) {
        if (!open.contains(e.target) && !menu.contains(e.target)) show(false);
    });
    document.addEventListener('keydown', function(e) {
        if (e.key === 'Escape' && !menu.hidden) {
            show(false);
            open.focus();
        }
    });
})();
</script>

<?php
// Errors go here
    display_errors();
    flush();
<?php
/**
 * Edit MythVideo file information
 *
 * GET  video/edit?intid=N             full page (works without JavaScript)
 * GET  video/edit?intid=N&fragment=1  form only, for the edit dialog
 * POST video/edit                     save; JSON for the dialog, else redirect
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Video
 **/

    $is_fetch = ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '') === 'fetch';

    function video_edit_fail($code, $message) {
        global $is_fetch;
        http_response_code($code);
        if ($is_fetch) {
            header('Content-Type: application/json');
            echo json_encode(array('ok' => false, 'error' => $message));
        }
        else {
            header('Content-Type: text/plain; charset=utf-8');
            echo $message;
        }
        exit;
    }

// Which video?
    $intid = video_param('intid', '');
    if (!ctype_digit($intid))
        video_edit_fail(400, 'Invalid video.');
    $intid = (int)$intid;
    $Video = new Video($intid);

// Respect the parental lock
    if (!video_level_allowed($Video->showlevel))
        video_edit_fail(403, 'This video is locked by parental control.');

// Save
    if (isset($_POST['submit'])) {
        $sent = video_param('csrf_token', '', $_POST);
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST'
                || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $sent))
            video_edit_fail(403, 'Invalid security token. Reload the page and try again.');
    // Every field must be plain text; refuse rather than blank a field
        foreach ($_POST as $value) {
            if (!is_scalar($value))
                video_edit_fail(400, 'Invalid form data.');
        }

        $Video->title       = video_param('title', null, $_POST);
        $Video->subtitle    = video_param('subtitle', null, $_POST);
        $Video->season      = (int)(video_param('season', '0', $_POST));
        $Video->episode     = (int)(video_param('episode', '0', $_POST));
        $Video->director    = video_param('director', null, $_POST);
        $Video->plot        = video_param('plot', null, $_POST);
        $Video->category    = (int)(video_param('category', '0', $_POST));
        $Video->rating      = video_param('rating', null, $_POST);
        $Video->inetref     = video_param('inetref', null, $_POST);
        $Video->year        = (int)(video_param('year', '0', $_POST));
        $Video->userrating  = (float)(video_param('userrating', '0', $_POST));
        $Video->length      = (int)(video_param('length', '0', $_POST));
        $Video->showlevel   = max(1, min(4, (int)(video_param('showlevel', '1', $_POST))));
        $Video->browse      = video_param('browse', '0', $_POST) === '1' ? 1 : 0;
    // Without the admin key, don't allow raising a video above the default level
        if (!video_level_allowed($Video->showlevel))
            $Video->showlevel = (int)setting('VideoDefaultParentalLevel', hostname);
        $Video->save();

        if ($is_fetch) {
        // Category names, for the updated details
            global $Category_String;
            $Category_String = array(0 => t('Uncategorized'));
            $sh = $db->query('SELECT intid, category FROM videocategory');
            while ($row = $sh->fetch_assoc())
                $Category_String[$row['intid']] = $row['category'];
            $sh->finish();
            $saved = new Video($intid);
            header('Content-Type: application/json');
            echo json_encode(array('ok' => true, 'video' => $saved->metadata()));
            exit;
        }
        header('Location: '.root_url.'video#video-'.$intid);
        exit;
    }

/**
 * Print the edit form
 **/
    function video_edit_form($Video, $intid, $standalone) {
        global $db;
        $text = function($name, $label, $value, $size = null) {
            echo '<label class="ve-field"><span>', t($label), '</span>',
                 '<input name="', $name, '" type="text"', $size ? ' size="'.(int)$size.'" inputmode="numeric"' : '',
                 ' value="', htmlspecialchars((string)$value, ENT_QUOTES), '"></label>', "\n";
        };
        echo '<form class="video-edit-form" method="post" action="', root_url, 'video/edit">', "\n";
        $text('title',    'Title',    $Video->title ?? '');
        $text('subtitle', 'Subtitle', $Video->subtitle ?? '');
        echo '<div class="ve-row">';
        $text('season',  'Season',  (int)($Video->season ?? 0), 3);
        $text('episode', 'Episode', (int)($Video->episode ?? 0), 3);
        $text('year',    'Year',    is_numeric($Video->year) ? (int)$Video->year : '', 4);
        $text('length',  'Length in minutes', (int)($Video->length ?? 0), 4);
        echo "</div>\n";
        $text('director', 'Director', $Video->director ?? '');
        echo '<label class="ve-field"><span>', t('Plot'), '</span>',
             '<textarea name="plot" rows="5">', htmlspecialchars((string)($Video->plot ?? ''), ENT_QUOTES), "</textarea></label>\n";

        echo '<div class="ve-row">';
        echo '<label class="ve-field"><span>', t('Category'), '</span><select name="category">',
             '<option value="0"', (($Video->category ?? 0) == 0 ? ' selected' : ''), '>', t('Uncategorized'), '</option>';
        $sh = $db->query('SELECT intid, category FROM videocategory ORDER BY category');
        while ($cat = $sh->fetch_assoc()) {
            echo '<option value="', (int)$cat['intid'], '"', (($Video->category ?? null) == $cat['intid'] ? ' selected' : ''), '>',
                 html_entities($cat['category']), '</option>';
        }
        $sh->finish();
        echo "</select></label>\n";

        echo '<label class="ve-field"><span>', t('Parental Level'), '</span><select name="showlevel">';
        foreach (array(1 => t('1 - Lowest'), 2 => '2', 3 => '3', 4 => t('4 - Highest')) as $level => $label)
            echo '<option value="', $level, '"', (($Video->showlevel ?? null) == $level ? ' selected' : ''), '>', $label, '</option>';
        echo "</select></label>\n";

        echo '<label class="ve-field"><span>', t('Browsable'), '</span><select name="browse">',
             '<option value="1"', (($Video->browse ?? null) == 1 ? ' selected' : ''), '>', t('Yes'), '</option>',
             '<option value="0"', (($Video->browse ?? null) == 0 ? ' selected' : ''), '>', t('No'), '</option>',
             "</select></label>\n";
        echo "</div>\n";

        echo '<div class="ve-row">';
        $text('rating',     'Rating',      $Video->rating ?? '');
        $text('userrating', 'User Rating', is_numeric($Video->userrating) ? $Video->userrating : '', 3);
        $text('inetref',    'IMDB',        $Video->inetref ?? '');
        echo "</div>\n";

        echo '<input type="hidden" name="intid" value="', (int)$intid, '">',
             '<input type="hidden" name="csrf_token" value="', htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES), '">', "\n";

        echo '<div class="ve-buttons">';
        if ($standalone)
            echo '<a class="ve-cancel" href="', root_url, 'video">', t('Cancel'), '</a>';
        else
            echo '<button type="button" class="ve-cancel" data-close>', t('Cancel'), '</button>';
        echo '<input class="submit" type="submit" name="submit" value="', html_entities(t('Submit')), '">',
             "</div>\n</form>\n";
    }

// Form only, for the dialog
    if (video_param('fragment', '', $_GET) !== '') {
        header('Content-Type: text/html; charset=utf-8');
        video_edit_form($Video, $intid, false);
        exit;
    }

// Full page
    $page_title = 'MythWeb - '.t('Videos');
    $headers[]  = '<link rel="stylesheet" type="text/css" href="'.root_url.'skins/video_common.css">';
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';
    echo '<div id="video_edit_page"><h2>', html_entities(t('Editing ').' '.($Video->title ?? '')), "</h2>\n";
    video_edit_form($Video, $intid, true);
    echo "</div>\n";
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';

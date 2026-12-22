<?php
/**
 * Video settings
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Weather
 **/

// Load all of the known mythtv frontend hosts
    $Settings_Hosts = array();
    $sh = $db->query('SELECT DISTINCT hostname
                        FROM settings
                       WHERE LENGTH(hostname) > 0
                    ORDER BY hostname');
    while (list($host) = $sh->fetch_row())
        $Settings_Hosts[$host] = $host;
    $sh->finish();

// Make sure we have a valid host selected
    $current_host = $_SESSION['settings']['host'] ?? null;
    if (!isset($Settings_Hosts[$current_host])) {
        $keys = array_keys($Settings_Hosts);
        $_SESSION['settings']['host'] = reset($keys);
    }

// Posted values as strings (arrays such as name[]=... are ignored)
    $post = function($name) {
        $value = $_POST[$name] ?? null;
        return is_scalar($value) ? (string)$value : null;
    };

// Make sure the session host gets updated to the posted one.
    if ($post('host') !== null)
        $_SESSION['settings']['host'] = $post('host');

    if (isset($_POST['save']) && $_POST['save']) {
        if (!is_string($post('csrf_token')) || empty($_SESSION['csrf_token'])
                || !hash_equals((string)$_SESSION['csrf_token'], $_POST['csrf_token'])) {
            http_response_code(403);
            die('Invalid security token. Reload the page and try again.');
        }
        setting('web_video_imdb_type',          $_SESSION['settings']['host'], $post('web_video_imdb_type'));
        setting('VideoAggressivePC',            $_SESSION['settings']['host'], $post('VideoAggressivePC'));
        setting('VideoArtworkDir',              $_SESSION['settings']['host'], $post('VideoArtworkDir'));
        setting('VideoBrowserNoDB',             $_SESSION['settings']['host'], $post('VideoBrowserNoDB'));
        setting('VideoDefaultParentalLevel',    $_SESSION['settings']['host'], $post('VideoDefaultParentalLevel'));
        setting('VideoDefaultPlayer',           $_SESSION['settings']['host'], $post('VideoDefaultPlayer'));
        setting('VideoGalleryAspectRatio',      $_SESSION['settings']['host'], $post('VideoGalleryAspectRatio'));
        setting('VideoGalleryColsPerPage',      $_SESSION['settings']['host'], $post('VideoGalleryColsPerPage'));
        setting('VideoGalleryNoDB',             $_SESSION['settings']['host'], $post('VideoGalleryNoDB'));
        setting('VideoGalleryRowsPerPage',      $_SESSION['settings']['host'], $post('VideoGalleryRowsPerPage'));
        setting('VideoGallerySubtitle',         $_SESSION['settings']['host'], $post('VideoGallerySubtitle'));
        setting('VideoListUnknownFiletypes',    $_SESSION['settings']['host'], $post('VideoListUnknownFiletypes'));
        setting('VideoNewBrowsable',            $_SESSION['settings']['host'], $post('VideoNewBrowsable'));
        setting('VideoStartupDir',              $_SESSION['settings']['host'], $post('VideoStartupDir'));
        setting('VideoTreeLoadMetaData',        $_SESSION['settings']['host'], $post('VideoTreeLoadMetaData'));
        setting('VideoTreeNoDB',                $_SESSION['settings']['host'], $post('VideoTreeNoDB'));
        setting('Default MythVideo View',       $_SESSION['settings']['host'], $post('DefaultMythVideoView'));
        setting('mythvideo.sort_ignores_case',  $_SESSION['settings']['host'], $post('mythvideosort_ignores_case'));
        setting('mythvideo.db_folder_view',     $_SESSION['settings']['host'], $post('mythvideodb_folder_view'));
        setting('mythvideo.ImageCacheSize',     $_SESSION['settings']['host'], $post('mythvideoImageCacheSize'));
        setting('web_video_thumbnail_height',   $_SESSION['settings']['host'], $post('web_video_thumbnail_height'));
        setting('web_video_thumbnail_width',    $_SESSION['settings']['host'], $post('web_video_thumbnail_width'));
    }

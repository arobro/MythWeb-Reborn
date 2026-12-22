<?php
/**
 * View MythVideo files
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Video
 **/

// Load the video storage directories
    $video_dirs = $db->query_list('
        SELECT  dirname
        FROM    storagegroup
        WHERE   groupname="Videos"
        ');
    if (empty($video_dirs)) {
        custom_error('MythWeb now requires use of the Videos Storage Group.');
    }

// a extra function
    function makeImdbWebUrl($num) {
        $num = rawurlencode((string)$num);
        $imdbwebtype = setting('web_video_imdb_type', hostname);
        switch ($imdbwebtype) {
            case 'ALLOCINE':    return "http://www.allocine.fr/film/fichefilm_gen_cfilm=".$num.".html";
            default:            return "http://www.imdb.com/Title?".$num;
        }
    }

/**
 * A request value as a string, or $default if it is missing or not plain text
 * (for example an array sent as name[]=...).
 **/
    function video_param($name, $default = null, $source = null) {
        $source = $source ?? $_REQUEST;
        $value  = $source[$name] ?? null;
        return is_scalar($value) ? (string)$value : $default;
    }

/**
 * Has the parental-control admin key been entered for this session?
 * Always true when no admin key is configured.
 **/
    function video_admin_unlocked() {
        $key = (string)setting('VideoAdminPassword', hostname);
        return $key === '' || !empty($_SESSION['video']['admin_ok']);
    }

/**
 * May this session see a video with the given parental level?
 **/
    function video_level_allowed($showlevel) {
        if (video_admin_unlocked())
            return true;
        return (int)$showlevel <= (int)setting('VideoDefaultParentalLevel', hostname);
    }

/**
 * Require a POST request with a valid session token.
 **/
    function video_require_post_csrf() {
        $sent = $_POST['csrf_token'] ?? '';
        if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || !is_string($sent)
                || empty($_SESSION['csrf_token']) || !hash_equals((string)$_SESSION['csrf_token'], $sent)) {
            http_response_code(403);
            die('Invalid security token. Reload the page and try again.');
        }
    }


    define('video_img_height',  _or(setting('web_video_thumbnail_height', hostname), 140));
    define('video_img_width',   _or(setting('web_video_thumbnail_width', hostname),   94));

// Load a custom page
    $path_segment = $Path[1] ?? '';
    switch ($path_segment) {
        case 'edit':
            require_once 'modules/video/edit.php';
            exit;
    // Video details as JSON for the page
        case 'details':
            header('Content-Type: application/json');
            header('Cache-Control: no-store');
            $id = video_param('id', '');
            if (!ctype_digit($id)) {
                http_response_code(400);
                echo json_encode(array('error' => array('Not available')));
                exit;
            }
        // The listing page needs the category names for the details
            $Category_String = array(0 => t('Uncategorized'));
            $sh = $db->query('SELECT intid, category FROM videocategory');
            while ($row = $sh->fetch_assoc())
                $Category_String[$row['intid']] = $row['category'];
            $sh->finish();
            $video = new Video((int)$id);
            if (!video_level_allowed($video->showlevel)) {
                http_response_code(403);
                echo json_encode(array('error' => array('Locked')));
                exit;
            }
            echo json_encode(array('ok' => true, 'video' => $video->metadata()));
            exit;
        case 'stream':
            require_once 'modules/video/stream.php';
            exit;
    }

// Deal with the parental locks.  The key is only accepted by POST, is never
// stored, and repeated wrong guesses are slowed down.
    unset($_SESSION['video']['VideoAdminPassword']);
    $token_ok = !empty($_SESSION['csrf_token'])
             && hash_equals((string)$_SESSION['csrf_token'], video_param('csrf_token', '', $_POST));
    if ($token_ok && video_param('VideoAdminPassword', null, $_POST) !== null) {
        $entered = video_param('VideoAdminPassword', '', $_POST);
        $key     = (string)setting('VideoAdminPassword', hostname);
        $locked  = ($_SESSION['video']['admin_locked_until'] ?? 0) > time();
        if ($entered === '') {
            unset($_SESSION['video']['admin_ok']);
        }
        elseif (!$locked && $key !== '' && hash_equals($key, $entered)) {
            $_SESSION['video']['admin_ok']       = true;
            $_SESSION['video']['admin_failures'] = 0;
        }
        else {
            unset($_SESSION['video']['admin_ok']);
            if (!$locked) {
                $_SESSION['video']['admin_failures'] = ($_SESSION['video']['admin_failures'] ?? 0) + 1;
                if ($_SESSION['video']['admin_failures'] >= 5) {
                    $_SESSION['video']['admin_locked_until'] = time() + 60;
                    $_SESSION['video']['admin_failures']     = 0;
                }
            }
        }
    }

// Get the filesystem layout
    $PATH_TREE = array();
    $sh = $db->query('
        SELECT      DISTINCT IF(INSTR(filename,"/"), LEFT(filename, CHAR_LENGTH(filename) - LOCATE("/", REVERSE(filename))), "/") AS dirname
        FROM        videometadata
        '.(video_admin_unlocked() ? '' : 'WHERE showlevel <= '.(int)setting('VideoDefaultParentalLevel', hostname)).'
        ORDER BY    dirname');
    while ($dirname = $sh->fetch_col()) {
    // Skip the root path, which we already know exists
        if ($dirname == '/')
            continue;
    // Split up the path into individual directories
        $paths = explode('/', $dirname);
    // Process the basename
        $dir = array_shift($paths);
        if (empty($PATH_TREE[$dir])) {
            $PATH_TREE[$dir] = array(
                'display' => $dir,
                'path'    => "/$dir",
                'subs'    => array()
                );
        }
        $PATH = &$PATH_TREE[$dir];
    // And any subdirectories
        if (!empty($paths)) {
            foreach ($paths AS $key => $path) {
                if (empty($path))
                    continue;
                if (!isset($PATH['subs'][$path])) {
                    $p = '';
                    for ($i=0; $i<=$key;$i++) {
                        $p .= '/'.$paths[$i];
                    }
                    $PATH['subs'][$path] = array('display' => $path,
                                                 'path'    => "/$dir/$p",
                                                 'subs'    => array());
                }
                $PATH = &$PATH['subs'][$path];
            }
        }
        unset($PATH);
    }
    $sh->finish();

    function output_path_picker($path, $padding=0) {
        for ($i = 0; $i < $padding; $i++) {
            echo '&nbsp;&nbsp;&nbsp;&nbsp;';
        }
        $active_path = $_SESSION['video']['path'] ?? '';
        if (strlen($path['path']) > 0) {
            echo '<a class="'.($active_path == $path['path']?'active':'').'" href="'.root_url.'video?path='.urlencode($path['path']).'">'.html_entities($path['display'])."</a><br>\n";
        }
        if (count($path['subs'])) {
            foreach ($path['subs'] AS $p) {
                output_path_picker($p, $padding+1);
            }
        }
    }

// Load the sorting routines
    require_once 'includes/sorting.php';

// Get the video categories on the system
    $Category_String = array();
    $sh = $db->query('SELECT * FROM videocategory ORDER BY category');
    while ($row = $sh->fetch_assoc())
        $Category_String[$row['intid']] = $row['category'];
    $sh->finish();
    $Category_String[0] = t('Uncategorized');

// New:  Get the video genres on the system
    $Genre_String = array();
    $sh = $db->query('SELECT * FROM videogenre ORDER BY genre');
    while ($row = $sh->fetch_assoc())
        $Genre_String[$row['intid']] = $row['genre'];
    $sh->finish();
    $Genre_String[0] = t('No Genre');

// Parse the list
// Filter_Category of -1 means All, 0 mean uncategorized
    $All_Videos     = array();
    $where          = '';
    if (video_param('category') !== null) {
        $Filter_Category = video_param('category');
        if ($Filter_Category != -1) {
            $where = ' AND videometadata.category='.(int)$Filter_Category;
        }
    }
    else
        $Filter_Category = -1;

// New:  sort fields
    if (video_param('genre') !== null) {
        $Filter_Genre = video_param('genre');
        if ($Filter_Genre != -1) {
            $where .= ' AND EXISTS (SELECT 1 FROM videometadatagenre'
                     .' WHERE videometadatagenre.idvideo = videometadata.intid'
                     .' AND videometadatagenre.idgenre = '.(int)$Filter_Genre.')';
        }
    }
    else {
        $Filter_Genre = -1;
    }

    if (video_param('browse') !== null)
        $_SESSION['video']['browse'] = (int)video_param('browse');

    if (isset($_SESSION['video']['browse']) && is_int($_SESSION['video']['browse'])) {
        $Filter_Browse = $_SESSION['video']['browse'];
        if ($Filter_Browse != -1) {
            $where .= ' AND videometadata.browse='.(int)$Filter_Browse;
        }
    }
    else {
        $Filter_Browse = -1;
    }

    if (video_param('search') !== null) {
        $Filter_Search = video_param('search');
        if (strlen($Filter_Search) != 0)
            $where .= ' AND videometadata.title LIKE '.$db->escape("%".$Filter_Search."%");
    }
    else
        $Filter_Search = "";

    if (video_param('path') !== null) {
        $path = str_replace('//', '/', video_param('path'));
        $_SESSION['video']['path'] = preg_replace('#^/*#', '/', preg_replace('#/+$#', '', $path));
    }

    if (isset($_SESSION['video']['path']) && is_string($_SESSION['video']['path'])) {
        $where .= ' AND CONCAT("/", IF(INSTR(filename,"/"), LEFT(filename, CHAR_LENGTH(filename) - LOCATE("/", REVERSE(filename))), "")) = '.$db->escape($_SESSION['video']['path']);
    }
    if (!video_admin_unlocked())
        $where .= ' AND videometadata.showlevel <= '.(int)setting('VideoDefaultParentalLevel', hostname);

// Load the videos (a few queries for the whole list)
    $All_Videos = Video::load_list($where ? substr($where, 5) : '');

// Set sorting
    if (!isset($_SESSION['video_sortby']) || !is_array($_SESSION['video_sortby']))
        $_SESSION['video_sortby'] = array(array('field'   => 'title',
                                                'reverse' => false));

// Load the class for this page
    require_once tmpl_dir.'video.php';
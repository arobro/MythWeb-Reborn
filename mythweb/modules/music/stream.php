<?php
/**
 * Stream a music file via the MythTV services API
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Music
 **/

// Yes, a db connection
    global $db;

// No timeouts
    set_time_limit(0);

// Validate input parameter types
    $art_id  = filter_input(INPUT_GET, 'a', FILTER_VALIDATE_INT);
    $song_id = filter_input(INPUT_GET, 'i', FILTER_VALIDATE_INT);

    $fname       = null;
    $xml_command = null;
    $xml_id      = null;

// Album art?
    if ($art_id) {
        $fname = $db->query_col('SELECT filename
                                   FROM music_albumart
                                  WHERE albumart_id = ?',
                                $art_id);
        $xml_command = 'Content/GetAlbumArt';
        $xml_id      = $art_id;
    }
// Music?
    elseif ($song_id) {
        $fname = $db->query_col('SELECT filename
                                   FROM music_songs
                                  WHERE song_id = ?',
                                $song_id);

        $xml_command = 'Content/GetMusic';
        $xml_id      = $song_id;
    }

// Unknown request or empty file?
    if (empty($fname)) {
        exit;
    }

    $safe_fname = str_replace(array("\r", "\n", '"'), '', basename($fname));

// HTTP stream redirect restriction
    if (preg_match('#^\w+://#', $fname)) {
        // Ensure redirect is only permitted for allowed protocols/hosts
        if (preg_match('#^https?://#i', $fname)) {
            redirect_browser($fname);
        }
        exit;
    }

// Backend services API URL
    $Master_Host = setting('MasterServerIP');
    $port = _or(get_backend_setting('BackendStatusPort', $Master_Host),
                get_backend_setting('BackendStatusPort'));

    if (stripos($Master_Host, ':') !== false) {
        $Master_Host = '[' . $Master_Host . ']';
    }

    $backend_url = sprintf('http://%s:%d/%s?Id=%d',
                           $Master_Host, (int)$port, $xml_command, (int)$xml_id);

// Pass along range requests so players can seek
    $request_headers = '';
    if (!empty($_SERVER['HTTP_RANGE']) && preg_match('/^bytes=\d*-\d*$/', $_SERVER['HTTP_RANGE'])) {
        $request_headers = 'Range: ' . $_SERVER['HTTP_RANGE'] . "\r\n";
    }
    $context = stream_context_create(array('http' => array('header' => $request_headers)));

// Open the backend stream
    $fh = @fopen($backend_url, 'rb', false, $context);
    if (!$fh) {
        header('HTTP/1.1 502 Bad Gateway');
        exit;
    }

// Pass along the backend's content headers
    $mime    = 'application/octet-stream';
    $length  = null;
    $range   = null;
    $partial = false;
    foreach ($http_response_header ?? array() as $line) {
        if (preg_match('#^HTTP/\S+\s+206\b#', $line)) {
            $partial = true;
        }
        elseif (stripos($line, 'Content-Type:') === 0) {
            $mime = trim(substr($line, 13));
        }
        elseif (stripos($line, 'Content-Length:') === 0) {
            $length = (int)trim(substr($line, 15));
        }
        elseif (stripos($line, 'Content-Range:') === 0) {
            $range = trim(substr($line, 14));
        }
    }

// Only pass through audio and image types
    if (!preg_match('#^(audio|image)/[\w.+-]+(\s*;.*)?$#i', $mime)) {
        $mime = 'application/octet-stream';
    }

    if ($partial && $range) {
        header('HTTP/1.1 206 Partial Content');
        header('Content-Range: ' . $range);
    }
    header('Accept-Ranges: bytes');
    header('X-Content-Type-Options: nosniff');
    header('Content-Type: ' . $mime);
    header('Content-Disposition: inline; filename="' . $safe_fname . '"');
    if ($length) {
        header('Content-Length: ' . $length);
    }

    if (ob_get_level()) {
        ob_end_clean();
    }

    fpassthru($fh);
    fclose($fh);

    exit;

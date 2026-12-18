<?php
/**
 * JSON API for the music player
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Music
 **/

    global $db;

// Playlists used internally by MythTV and older MythWeb versions
    $hidden_playlists = array('default_playlist_storage',
                              'backup_playlist_storage',
                              'stream_playlist',
                              'MythWeb Temporary Playlist');

/**
 * Send a JSON response and exit
 **/
    function music_json($data, $status = 200) {
        while (ob_get_level()) {
            ob_end_clean();
        }
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        header('X-Content-Type-Options: nosniff');
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }

/**
 * Comma separated list of ? placeholders
 **/
    function music_placeholders($count) {
        return implode(',', array_fill(0, max(1, $count), '?'));
    }

/**
 * Positive integer ids from an array or comma separated string
 **/
    function music_ids($value) {
        if (!is_array($value)) {
            $value = explode(',', (string)$value);
        }
        $ids = array();
        foreach ($value as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int)$id > 0) {
                $ids[] = (int)$id;
            }
        }
        return $ids;
    }

/**
 * Song ids in a playlist, expanding nested playlists (stored as negative ids)
 **/
    function music_playlist_ids($playlist_id, $depth = 0, &$seen = array()) {
        global $db;
        if ($depth > 10 || isset($seen[$playlist_id])) {
            return array();
        }
        $seen[$playlist_id] = true;
        $list = $db->query_col('SELECT playlist_songs FROM music_playlists WHERE playlist_id = ?',
                               $playlist_id);
        $ids = array();
        foreach (explode(',', (string)$list) as $id) {
            $id = (int)$id;
            if ($id > 0) {
                $ids[] = $id;
            }
            elseif ($id < 0) {
                $ids = array_merge($ids, music_playlist_ids(-$id, $depth + 1, $seen));
            }
        }
        return $ids;
    }

/**
 * Saved playlist, or null if it doesn't exist or is internal
 **/
    function music_playlist_row($playlist_id) {
        global $db, $hidden_playlists;
        $row = $db->query_assoc('SELECT playlist_id, playlist_name
                                   FROM music_playlists
                                  WHERE playlist_id = ? AND hostname = ?',
                                $playlist_id, '');
        if (!$row || in_array($row['playlist_name'], $hidden_playlists)) {
            return null;
        }
        return $row;
    }

// Requested action
    $action = $_GET['action'] ?? '';

// Changes must be POSTed with the session's CSRF token
    $input = array();
    if (in_array($action, array('played', 'playlist_save', 'playlist_delete'))) {
        $token = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
        if ($_SERVER['REQUEST_METHOD'] !== 'POST'
                || empty($_SESSION['csrf_token'])
                || !hash_equals($_SESSION['csrf_token'], $token)) {
            music_json(array('error' => 'Invalid request token'), 403);
        }
        $input = json_decode(file_get_contents('php://input'), true);
        if (!is_array($input)) {
            $input = array();
        }
    }

    switch ($action) {

    // The whole library in compact form
        case 'library':
            $artists = array();
            $sh = $db->query('SELECT artist_id, artist_name FROM music_artists');
            while ($row = $sh->fetch_row()) {
                $artists[$row[0]] = $row[1];
            }
            $sh->finish();

            $genres = array();
            $sh = $db->query('SELECT genre_id, genre FROM music_genres');
            while ($row = $sh->fetch_row()) {
                $genres[$row[0]] = $row[1];
            }
            $sh->finish();

            $albums = array();
            $sh = $db->query('SELECT album_id, album_name, artist_id, year, compilation FROM music_albums');
            while ($row = $sh->fetch_row()) {
                $albums[$row[0]] = array($row[1], (int)$row[2], (int)$row[3], (bool)$row[4]);
            }
            $sh->finish();

            $songs = array();
            $sh = $db->query('SELECT song_id, name, track, disc_number, length, rating, numplays, year,
                                     UNIX_TIMESTAMP(lastplay), UNIX_TIMESTAMP(date_entered),
                                     artist_id, album_id, genre_id
                                FROM music_songs');
            while ($row = $sh->fetch_row()) {
                $songs[] = array((int)$row[0], $row[1], (int)$row[2], (int)$row[3], (int)$row[4],
                                 (int)$row[5], (int)$row[6], (int)$row[7],
                                 $row[8] ? (int)$row[8] : null, $row[9] ? (int)$row[9] : null,
                                 (int)$row[10], (int)$row[11], (int)$row[12]);
            }
            $sh->finish();

            music_json(array('artists' => (object)$artists,
                             'albums'  => (object)$albums,
                             'genres'  => (object)$genres,
                             'songs'   => $songs));

    // Saved playlists with their song ids
        case 'playlists':
            $playlists = array();
            $sh = $db->query('SELECT playlist_id, playlist_name
                                FROM music_playlists
                               WHERE hostname = ?
                                 AND playlist_name NOT IN ('.music_placeholders(count($hidden_playlists)).')
                            ORDER BY playlist_name',
                             '', $hidden_playlists);
            while ($row = $sh->fetch_assoc()) {
                $playlists[] = array('id'    => (int)$row['playlist_id'],
                                     'name'  => $row['playlist_name'],
                                     'songs' => music_playlist_ids((int)$row['playlist_id']));
            }
            $sh->finish();
            music_json(array('playlists' => $playlists));

    // Count a play
        case 'played':
            $song_id = is_int($input['id'] ?? null) ? $input['id'] : 0;
            $db->query('UPDATE music_songs
                           SET numplays = numplays + 1, lastplay = NOW()
                         WHERE song_id = ?',
                       $song_id);
            music_json(array('id' => $song_id, 'lastplay' => time()));

    // Create or update a saved playlist
        case 'playlist_save':
            $name  = is_string($input['name'] ?? null) ? $input['name'] : '';
            $name  = preg_replace('/[\x00-\x1F\x7F]|[\x{10000}-\x{10FFFF}]/u', '', $name) ?? '';
            $name  = trim(preg_replace('/\s+/u', ' ', $name) ?? '');
            $songs = $input['songs'] ?? array();
            $ids   = array_slice(music_ids(is_array($songs) ? $songs : array()), 0, 5000);
            $id    = $input['id'] ?? 0;
            if (!is_int($id) || $id < 0) {
                music_json(array('error' => 'Playlist not found'), 404);
            }
            if ($name === '' || mb_strlen($name) > 255
                    || in_array(mb_strtolower($name), array_map('strtolower', $hidden_playlists))) {
                music_json(array('error' => 'Invalid playlist name'), 400);
            }
        // Keep only songs that exist
            $length = 0;
            if ($ids) {
                $lengths = array();
                $sh = $db->query('SELECT song_id, length FROM music_songs
                                   WHERE song_id IN ('.music_placeholders(count(array_unique($ids))).')',
                                 array_values(array_unique($ids)));
                while ($row = $sh->fetch_row()) {
                    $lengths[$row[0]] = (int)$row[1];
                }
                $sh->finish();
                $ids = array_values(array_filter($ids, function ($song_id) use ($lengths) {
                    return isset($lengths[$song_id]);
                }));
                foreach ($ids as $song_id) {
                    $length += $lengths[$song_id];
                }
            }
            if ($id) {
                if (!music_playlist_row($id)) {
                    music_json(array('error' => 'Playlist not found'), 404);
                }
                $db->query('UPDATE music_playlists
                               SET playlist_name = ?, playlist_songs = ?, length = ?, songcount = ?
                             WHERE playlist_id = ? AND hostname = ?',
                           $name, implode(',', $ids), $length, count($ids), $id, '');
            }
            else {
                $sh = $db->query('INSERT INTO music_playlists
                                          (playlist_name, playlist_songs, length, songcount, hostname)
                                  VALUES (?, ?, ?, ?, ?)',
                                 $name, implode(',', $ids), $length, count($ids), '');
                if (!$sh || !($id = (int)$sh->insert_id())) {
                    music_json(array('error' => 'Could not save the playlist'), 500);
                }
            }
            music_json(array('id' => $id, 'name' => $name, 'songs' => $ids));

    // Delete a saved playlist
        case 'playlist_delete':
            $id = is_int($input['id'] ?? null) ? $input['id'] : 0;
            if (!music_playlist_row($id)) {
                music_json(array('error' => 'Playlist not found'), 404);
            }
            $db->query('DELETE FROM music_playlists WHERE playlist_id = ? AND hostname = ?', $id, '');
            music_json(array('deleted' => $id));

        default:
            music_json(array('error' => 'Unknown action'), 400);
    }

/**
 * MythWeb music player
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Music
 **/

(function () {
    'use strict';

    var config  = JSON.parse(document.getElementById('music_config').textContent);
    var strings = config.strings || {};
    var ROW     = 28;
    var HASH    = location.pathname + location.search + '#';   // MythWeb sets <base href>, so links need the page path

    function S(str) {
        return strings[str] || str;
    }

    function byId(id) {
        return document.getElementById(id);
    }

    function esc(value) {
        return String(value === null || value === undefined ? '' : value)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function duration(ms) {
        var s = Math.max(0, Math.round(ms / 1000));
        var h = Math.floor(s / 3600);
        var m = Math.floor(s / 60) % 60;
        s = s % 60;
        return (h ? h + ':' + (m < 10 ? '0' : '') : '') + m + ':' + (s < 10 ? '0' : '') + s;
    }

    var collator = new Intl.Collator(undefined, {numeric: true, sensitivity: 'base'});

/*
 * Icons
 */

    var ICONS = {
        songs:   '<path d="M9 18V5l12-2v13"/><circle cx="6" cy="18" r="3"/><circle cx="18" cy="16" r="3"/>',
        artist:  '<circle cx="12" cy="8" r="4"/><path d="M4 21c0-4 4-7 8-7s8 3 8 7"/>',
        album:   '<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="2.5"/>',
        genre:   '<path d="M4 6h16M4 12h10M4 18h6"/>',
        queue:   '<path d="M4 6h12M4 12h12M4 18h8"/><path d="M18 14v6l4-3z" fill="currentColor"/>',
        playlist:'<path d="M4 6h12M4 12h12M4 18h8"/><circle cx="18" cy="18" r="2"/><path d="M20 18V9"/>',
        shuffle: '<path d="M16 3h5v5M4 20 21 3M21 16v5h-5M15 15l6 6M4 4l5 5"/>',
        repeat:  '<path d="M17 2l4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/>',
        repeat1: '<path d="M17 2l4 4-4 4"/><path d="M3 11V9a3 3 0 0 1 3-3h15"/><path d="M7 22l-4-4 4-4"/><path d="M21 13v2a3 3 0 0 1-3 3H3"/><path d="M11 10h1v5"/>',
        stats:   '<path d="M4 20V10M10 20V4M16 20v-7M22 20H2"/>',
        clear:   '<path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13"/>',
        play:    '<path d="M7 4v16l13-8z" fill="currentColor"/>',
        pause:   '<path d="M7 4h4v16H7zM14 4h4v16h-4z" fill="currentColor"/>',
        prev:    '<path d="M19 20 9 12l10-8z" fill="currentColor"/><path d="M5 4v16"/>',
        next:    '<path d="M5 4l10 8-10 8z" fill="currentColor"/><path d="M19 4v16"/>',
        star:    '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
        nowplay: '<path d="M4 9v6h4l5 4V5L8 9z" fill="currentColor"/><path d="M16 8.5a5 5 0 0 1 0 7"/>'
    };

    function icon(name) {
        return '<svg viewBox="0 0 24 24" width="16" height="16" fill="none" stroke="currentColor" stroke-width="2"'
             + ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">' + (ICONS[name] || '') + '</svg>';
    }

    function drawIcons(root) {
        var spans = (root || document).querySelectorAll('.music-icon[data-icon]');
        for (var i = 0; i < spans.length; i++) {
            spans[i].innerHTML = icon(spans[i].getAttribute('data-icon'));
        }
    }

/*
 * Library data
 */

    var lib = {songs: [], byId: {}, artists: {}, albums: {}, genres: {}};
    var playlists = [];

    function loadLibrary(data) {
        var artistNames = data.artists || {};
        var genreNames  = data.genres || {};
        var albumRows   = data.albums || {};
        lib = {songs: [], byId: {}, artists: {}, albums: {}, genres: {}};

        data.songs.forEach(function (r) {
            var song = {
                id: r[0], title: r[1], track: r[2], disc: r[3], length: r[4], rating: r[5],
                plays: r[6], year: r[7], lastplay: r[8], added: r[9],
                artist_id: r[10], album_id: r[11], genre_id: r[12]
            };
            song.artist = artistNames[song.artist_id] || S('Unknown Artist');
            song.genre  = genreNames[song.genre_id] || '';
            var albumRow = albumRows[song.album_id];
            song.album  = albumRow ? albumRow[0] : S('Unknown Album');

            lib.songs.push(song);
            lib.byId[song.id] = song;

            var artist = lib.artists[song.artist_id];
            if (!artist) {
                artist = lib.artists[song.artist_id] = {id: song.artist_id, name: song.artist, songs: [], albums: {}};
            }
            artist.songs.push(song);
            artist.albums[song.album_id] = true;

            var album = lib.albums[song.album_id];
            if (!album) {
                album = lib.albums[song.album_id] = {
                    id: song.album_id, name: song.album, year: albumRow ? albumRow[2] : 0,
                    songs: [], artistIds: {},
                    albumArtist: albumRow && albumRow[1] && !albumRow[3] ? artistNames[albumRow[1]] : null,
                    albumArtistId: albumRow && !albumRow[3] ? albumRow[1] : 0,
                    compilation: albumRow ? albumRow[3] : false
                };
            }
            album.songs.push(song);
            album.artistIds[song.artist_id] = true;
            if (!album.year && song.year) {
                album.year = song.year;
            }

            if (song.genre_id && song.genre) {
                var genre = lib.genres[song.genre_id];
                if (!genre) {
                    genre = lib.genres[song.genre_id] = {id: song.genre_id, name: song.genre, songs: []};
                }
                genre.songs.push(song);
            }
        });

        Object.keys(lib.albums).forEach(function (id) {
            var album = lib.albums[id];
            var ids = Object.keys(album.artistIds);
            if (album.albumArtist) {
                album.artist   = album.albumArtist;
                album.artistId = album.albumArtistId;
            }
            else if (ids.length === 1) {
                album.artist   = lib.artists[ids[0]].name;
                album.artistId = +ids[0];
            }
            else {
                album.artist   = S('Various Artists');
                album.artistId = 0;
            }
            album.length = album.songs.reduce(function (t, s) { return t + s.length; }, 0);
            album.songs.sort(albumOrder);
        });

        lib.songs.sort(defaultOrder);
    }

    function albumOrder(a, b) {
        return (a.disc - b.disc) || (a.track - b.track) || collator.compare(a.title, b.title);
    }

    function defaultOrder(a, b) {
        return collator.compare(a.artist, b.artist) || collator.compare(a.album, b.album) || albumOrder(a, b);
    }

    function songsFor(ids) {
        var list = [];
        ids.forEach(function (id) {
            if (lib.byId[id]) {
                list.push(lib.byId[id]);
            }
        });
        return list;
    }

/*
 * Server requests
 */

    function api(action, params) {
        var query = '?action=' + encodeURIComponent(action);
        Object.keys(params || {}).forEach(function (key) {
            query += '&' + encodeURIComponent(key) + '=' + encodeURIComponent(params[key]);
        });
        return fetch(config.api + query, {credentials: 'same-origin'}).then(function (r) {
            if (!r.ok) {
                throw new Error(r.status);
            }
            return r.json();
        });
    }

    function apiPost(action, body) {
        return fetch(config.api + '?action=' + encodeURIComponent(action), {
            method:      'POST',
            credentials: 'same-origin',
            headers:     {'Content-Type': 'application/json', 'X-CSRF-Token': config.token},
            body:        JSON.stringify(body)
        }).then(function (r) {
            return r.json().then(function (data) {
                if (!r.ok) {
                    throw new Error(data && data.error ? data.error : r.status);
                }
                return data;
            });
        });
    }

    var toastTimer = null;
    function toast(message) {
        var el = byId('music_toast');
        el.textContent = message;
        el.hidden = false;
        clearTimeout(toastTimer);
        toastTimer = setTimeout(function () { el.hidden = true; }, 3000);
    }

/*
 * Saved settings and queue
 */

    var STORE = 'mythweb_music';

    function loadState() {
        try {
            return JSON.parse(localStorage.getItem(STORE)) || {};
        }
        catch (e) {
            return {};
        }
    }

    var saveTimer = null;
    function saveState() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(function () {
            try {
                localStorage.setItem(STORE, JSON.stringify({
                    queue:   player.queue,
                    index:   currentIndex(),
                    time:    audio.getAttribute('src') ? audio.currentTime || 0 : player.resumeAt,
                    repeat:  player.repeat
                }));
            }
            catch (e) {}
        }, 300);
    }

/*
 * Playback
 */

    var audio  = byId('music_audio');
    var player = {
        queue:   [],    // song ids
        order:   [],    // queue indexes in play order
        pos:     -1,    // position in order
        shuffle: false,
        repeat:  'off', // off, all, one
        counted: false,
        errors:  0,
        resumeAt: 0
    };

    function currentIndex() {
        return player.pos >= 0 && player.pos < player.order.length ? player.order[player.pos] : -1;
    }

    function currentSong() {
        var i = currentIndex();
        return i >= 0 ? lib.byId[player.queue[i]] : null;
    }

    function shuffled(list) {
        list = list.slice();
        for (var i = list.length - 1; i > 0; i--) {
            var j = Math.floor(Math.random() * (i + 1));
            var t = list[i];
            list[i] = list[j];
            list[j] = t;
        }
        return list;
    }

    function rebuildOrder(keepIndex) {
        var indexes = [];
        for (var i = 0; i < player.queue.length; i++) {
            indexes.push(i);
        }
        if (player.shuffle) {
            indexes = shuffled(indexes);
            if (keepIndex >= 0) {
                indexes.splice(indexes.indexOf(keepIndex), 1);
                indexes.unshift(keepIndex);
            }
        }
        player.order = indexes;
        player.pos   = keepIndex >= 0 ? indexes.indexOf(keepIndex) : -1;
    }

    function playIndex(index) {
        if (index < 0 || index >= player.queue.length) {
            return;
        }
        player.pos = player.order.indexOf(index);
        startCurrent(true);
    }

    function startCurrent(autoplay, startAt) {
        var song = currentSong();
        if (!song) {
            audio.removeAttribute('src');
            audio.load();
            updateNowPlaying();
            return;
        }
        player.counted = false;
        player.resumeAt = startAt || 0;
        if (!autoplay) {
            // Load the song when play is pressed, so nothing downloads in the background
            audio.removeAttribute('src');
            audio.load();
            updateNowPlaying();
            saveState();
            refreshRows();
            return;
        }
        audio.src = config.stream + '?i=' + encodeURIComponent(song.id);
        if (startAt) {
            audio.addEventListener('loadedmetadata', function seek() {
                audio.removeEventListener('loadedmetadata', seek);
                try {
                    audio.currentTime = startAt;
                }
                catch (e) {}
            });
        }
        var p = audio.play();
        if (p && p.catch) {
            p.catch(function () { updateButtons(); });
        }
        updateNowPlaying();
        saveState();
        refreshRows();
        drawQueue();
    }

    function playSongs(songs, start, shuffle) {
        if (!songs.length) {
            return;
        }
        if (shuffle) {
            songs = shuffled(songs);
            start = 0;
        }
        player.queue = songs.map(function (s) { return s.id; });
        rebuildOrder(start || 0);
        startCurrent(true);
        updateQueueCount();
    }

    function enqueue(songs, next) {
        if (!songs.length) {
            return;
        }
        var ids = songs.map(function (s) { return s.id; });
        var current = currentIndex();
        var at = next && current >= 0 ? current + 1 : player.queue.length;
        Array.prototype.splice.apply(player.queue, [at, 0].concat(ids));

        if (!player.shuffle) {
            rebuildOrder(current >= 0 ? current : at);
        }
        else {
            var order = player.order.map(function (i) { return i >= at ? i + ids.length : i; });
            var added = ids.map(function (id, n) { return at + n; });
            if (next) {
                Array.prototype.splice.apply(order, [player.pos + 1, 0].concat(added));
            }
            else {
                order = order.concat(shuffled(added));
            }
            player.order = order;
            if (player.pos < 0) {
                player.pos = order.indexOf(at);
            }
        }
        if (current < 0) {
            startCurrent(false);
        }
        updateQueueCount();
        saveState();
    }

    function removeFromQueue(indexes) {
        var current = currentIndex();
        var removing = {};
        indexes.forEach(function (i) { removing[i] = true; });
        var playingRemoved = removing[current];

        var map = [];
        var queue = [];
        player.queue.forEach(function (id, i) {
            if (removing[i]) {
                map[i] = -1;
            }
            else {
                map[i] = queue.length;
                queue.push(id);
            }
        });
        var order = [];
        var newPos = -1;
        player.order.forEach(function (i, p) {
            if (map[i] >= 0) {
                if (p === player.pos) {
                    newPos = order.length;
                }
                order.push(map[i]);
            }
            else if (p === player.pos) {
                newPos = order.length;
            }
        });
        player.queue = queue;
        player.order = order;
        player.pos   = queue.length ? Math.min(newPos, order.length - 1) : -1;

        if (playingRemoved) {
            var wasPlaying = !audio.paused;
            startCurrent(wasPlaying);
        }
        updateQueueCount();
        saveState();
    }

    function moveInQueue(indexes, to) {
        var current = player.queue.length ? currentIndex() : -1;
        var items = player.queue.map(function (id, i) { return {id: id, i: i}; });
        var moving = items.filter(function (it) { return indexes.indexOf(it.i) >= 0; });
        var rest = items.filter(function (it) { return indexes.indexOf(it.i) < 0; });
        var before = items.slice(0, to).filter(function (it) { return indexes.indexOf(it.i) < 0; }).length;
        Array.prototype.splice.apply(rest, [before, 0].concat(moving));
        var map = [];
        rest.forEach(function (it, n) { map[it.i] = n; });
        player.queue = rest.map(function (it) { return it.id; });
        if (player.shuffle) {
            player.order = player.order.map(function (i) { return map[i]; });
        }
        else {
            rebuildOrder(current >= 0 ? map[current] : -1);
        }
        saveState();
        return rest.map(function (it, n) { return indexes.indexOf(it.i) >= 0 ? n : -1; })
                   .filter(function (n) { return n >= 0; });
    }

    function next(auto) {
        if (!player.order.length) {
            return;
        }
        if (auto && player.repeat === 'one') {
            audio.currentTime = 0;
            audio.play().catch(function () {});
            return;
        }
        if (player.pos + 1 < player.order.length) {
            player.pos++;
            startCurrent(true);
            return;
        }
        // End of the queue
        var playing = !audio.paused;
        if (player.shuffle) {
            rebuildOrder(-1);
        }
        player.pos = 0;
        if (player.repeat === 'all') {
            startCurrent(true);
        }
        else {
            startCurrent(!auto && playing);
        }
    }

    function prev() {
        if (!player.order.length) {
            return;
        }
        if (audio.currentTime > 3 || player.pos <= 0) {
            audio.currentTime = 0;
            return;
        }
        player.pos--;
        startCurrent(true);
    }

    function togglePlay() {
        if (!currentSong()) {
            var songs = currentList();
            if (songs.length) {
                playSongs(songs, 0);
            }
            return;
        }
        if (!audio.getAttribute('src')) {
            startCurrent(true, player.resumeAt);
        }
        else if (audio.paused) {
            audio.play().catch(function () {});
        }
        else {
            audio.pause();
        }
    }

    function ratingHtml(rating, songId) {
        var html = '<span class="music-stars" data-song="' + songId + '">';
        for (var i = 1; i <= 5; i++) {
            var cls = rating >= i * 2 ? 'on' : (rating === i * 2 - 1 ? 'half' : '');
            html += '<span class="music-star ' + cls + '" data-value="' + (i * 2) + '">' + icon('star') + '</span>';
        }
        return html + '</span>';
    }

/*
 * Now playing bar
 */

    function updateNowPlaying() {
        var song = currentSong();
        if (!song) {
            document.title = config.title;
            updateButtons();
            return;
        }
        document.title = song.title + ' \u2013 ' + song.artist;

        if ('mediaSession' in navigator && window.MediaMetadata) {
            navigator.mediaSession.metadata = new MediaMetadata({
                title:  song.title,
                artist: song.artist,
                album:  song.album
            });
        }
        updateButtons();
    }

    function updateButtons() {
        var playing = !audio.paused && !!currentSong();
        var play = byId('music_play');
        play.innerHTML = icon(playing ? 'pause' : 'play');
        play.title = playing ? S('Pause') : S('Play');


        var repeat = byId('music_repeat');
        repeat.setAttribute('aria-pressed', player.repeat !== 'off' ? 'true' : 'false');
        repeat.innerHTML = icon(player.repeat === 'one' ? 'repeat1' : 'repeat');
        repeat.title = player.repeat === 'one' ? S('Repeat song')
                     : player.repeat === 'all' ? S('Repeat queue') : S('Repeat off');
    }

    function updateQueueCount() {
        byId('music_queue_count').textContent = player.queue.length ? player.queue.length : '';
        drawQueue();
    }

/*
 * Play queue panel
 */

    var queueEl  = byId('music_queue');
    var queueSel = {};
    var queueAnchor = -1;

    function drawQueue() {
        var current = currentIndex();
        var html = '';
        player.queue.forEach(function (id, i) {
            var s = lib.byId[id];
            if (!s) {
                return;
            }
            html += '<li draggable="true" data-q="' + i + '" class="' + (i === current ? 'playing' : '') + (queueSel[i] ? ' selected' : '') + '">'
                  + '<span class="music-queue-state">' + (i === current ? icon(audio.paused ? 'pause' : 'nowplay') : '') + '</span>'
                  + '<span class="music-queue-text"><span class="music-queue-title">' + esc(s.title) + '</span>'
                  + '<span class="music-queue-artist">' + esc(s.artist) + '</span></span>'
                  + '<span class="music-queue-time">' + duration(s.length) + '</span></li>';
        });
        queueEl.innerHTML = html;
        byId('music_queue_empty').hidden = player.queue.length > 0;
    }

    function queueIndexes() {
        return Object.keys(queueSel).map(Number).sort(function (a, b) { return a - b; });
    }

    function markQueue() {
        var items = queueEl.children;
        for (var n = 0; n < items.length; n++) {
            items[n].classList.toggle('selected', !!queueSel[items[n].getAttribute('data-q')]);
        }
    }

    function queueItem(e) {
        var li = e.target.closest('li[data-q]');
        return li ? parseInt(li.getAttribute('data-q'), 10) : -1;
    }

    function selectQueue(i, e) {
        if (e && e.shiftKey && queueAnchor >= 0) {
            queueSel = {};
            for (var n = Math.min(queueAnchor, i); n <= Math.max(queueAnchor, i); n++) {
                queueSel[n] = true;
            }
        }
        else if (e && (e.ctrlKey || e.metaKey)) {
            if (queueSel[i]) {
                delete queueSel[i];
            }
            else {
                queueSel[i] = true;
            }
            queueAnchor = i;
        }
        else {
            queueSel = {};
            queueSel[i] = true;
            queueAnchor = i;
        }
        markQueue();
    }

    function removeQueueSelection() {
        var sel = queueIndexes();
        if (sel.length) {
            removeFromQueue(sel);
            queueSel = {};
            queueAnchor = -1;
            drawQueue();
        }
    }

    var seeking = false;
    function updateTime() {
        var d = audio.duration;
        var song = currentSong();
        if (!isFinite(d) || !d) {
            d = song ? song.length / 1000 : 0;
        }
        byId('music_time').textContent = duration(audio.currentTime * 1000);
        byId('music_duration').textContent = duration(d * 1000);
        if (!seeking) {
            byId('music_seek').value = d ? Math.round(audio.currentTime / d * 1000) : 0;
        }

        // Count the play once half the song (or four minutes) has been heard
        if (song && !player.counted && d && (audio.currentTime >= d / 2 || audio.currentTime >= 240)) {
            player.counted = true;
            apiPost('played', {id: song.id}).then(function (r) {
                song.plays++;
                song.lastplay = r.lastplay;
                refreshRows();
            }).catch(function () {});
        }
    }

/*
 * Views
 */

    var view = {type: 'songs', id: 0, songs: [], sort: null, selected: {}, anchor: -1, cursor: -1, mix: null};
    var content = byId('music_content');
    var search  = byId('music_search');

    var COLUMNS = {
        track:  {label: '#',      cls: 'num',    sort: function (a, b) { return albumOrder(a, b); }},
        title:  {label: 'Title',  cls: 'title',  sort: function (a, b) { return collator.compare(a.title, b.title); }},
        artist: {label: 'Artist', cls: 'artist', sort: function (a, b) { return collator.compare(a.artist, b.artist) || collator.compare(a.album, b.album) || albumOrder(a, b); }},
        album:  {label: 'Album',  cls: 'album',  sort: function (a, b) { return collator.compare(a.album, b.album) || albumOrder(a, b); }},
        genre:  {label: 'Genre',  cls: 'genre',  sort: function (a, b) { return collator.compare(a.genre, b.genre) || defaultOrder(a, b); }},
        year:   {label: 'Year',   cls: 'year',   sort: function (a, b) { return (a.year - b.year) || defaultOrder(a, b); }},
        length: {label: 'Time',   cls: 'time',   sort: function (a, b) { return a.length - b.length; }},
        rating: {label: 'Rating', cls: 'rating', sort: function (a, b) { return a.rating - b.rating; }}
    };
    var TRACK_COLUMNS = ['track', 'title', 'artist', 'album', 'genre', 'year', 'length', 'rating'];
    var WIDTHS = {track: '42px', title: 'minmax(120px, 3fr)', artist: 'minmax(70px, 2fr)',
                  album: 'minmax(70px, 2fr)', genre: 'minmax(70px, 1fr)', year: '50px', length: '56px',
                  rating: '90px'};
    var MIN_WIDTHS = {track: 42, title: 120, artist: 70, album: 70, genre: 70, year: 50, length: 56, rating: 90};
    var DROP_ORDER = ['year', 'genre', 'rating', 'length'];

    // Leave out the least important columns when the list is too narrow for them all
    function fitColumns(columns) {
        var space = content.clientWidth - 4;
        var cols = columns.slice();
        function needed() {
            return cols.reduce(function (t, key) { return t + MIN_WIDTHS[key]; }, 0);
        }
        for (var i = 0; i < DROP_ORDER.length && needed() > space; i++) {
            var at = cols.indexOf(DROP_ORDER[i]);
            if (at >= 0) {
                cols.splice(at, 1);
            }
        }
        return cols;
    }

    function playlistById(id) {
        for (var i = 0; i < playlists.length; i++) {
            if (playlists[i].id === id) {
                return playlists[i];
            }
        }
        return null;
    }

    function matches(song, terms) {
        if (!terms.length) {
            return true;
        }
        var text = (song.title + ' ' + song.artist + ' ' + song.album + ' ' + song.genre).toLowerCase();
        for (var i = 0; i < terms.length; i++) {
            if (text.indexOf(terms[i]) < 0) {
                return false;
            }
        }
        return true;
    }

    function searchTerms() {
        return search.value.toLowerCase().split(/\s+/).filter(function (t) { return t; });
    }

    // Songs shown in a track view; queue and playlists keep their index so duplicates work
    function currentList() {
        return view.songs.map(function (row) { return row.song; });
    }

    function setView(type, id) {
        view.type     = type;
        view.id       = id || 0;
        view.sort     = null;
        view.selected = {};
        view.anchor   = -1;
        view.cursor   = -1;
        var links = document.querySelectorAll('.music-sidebar a');
        for (var i = 0; i < links.length; i++) {
            var target = links[i].getAttribute('data-view');
            var active = target === type || (target === 'artists' && type === 'artist')
                      || (target === 'albums' && type === 'album') || (target === 'genres' && type === 'genre')
                      || (target === 'playlists' && type === 'playlist');
            links[i].classList.toggle('current', active);
        }
        content.scrollTop = 0;
        render();
    }

    function route() {
        var hash = location.hash.replace(/^#/, '') || 'songs';
        var parts = hash.split('/');
        var id = parseInt(parts[1], 10) || 0;
        var known = ['songs', 'artists', 'artist', 'albums', 'album', 'genres', 'genre', 'playlists',
                     'playlist', 'random', 'stats'];
        setView(known.indexOf(parts[0]) >= 0 ? parts[0] : 'songs', id);
    }

    function setHeading(title) {
        byId('music_title').textContent = title;
    }

    function actionButtons(buttons) {
        var box = byId('music_actions');
        box.innerHTML = '';
        buttons.forEach(function (b) {
            var a = document.createElement('a');
            a.href = '#';
            a.textContent = S(b[0]);
            if (b[2]) {
                a.className = b[2];
            }
            a.addEventListener('click', function (e) {
                e.preventDefault();
                b[1]();
            });
            box.appendChild(a);
        });
    }

    function render() {
        hideMenu();
        switch (view.type) {
            case 'artists':  return renderArtists();
            case 'albums':   return renderAlbums(null);
            case 'genres':   return renderGenres();
            case 'playlists': return renderPlaylists();
            case 'artist':   return renderArtist();
            case 'album':    return renderAlbum();
            case 'genre':    return renderGenre();
            case 'playlist': return renderPlaylist();
            case 'random':   return renderRandom();
            case 'stats':    return renderStats();
            default:         return renderSongs();
        }
    }

    function standardActions(getSongs, extra) {
        var buttons = [
            ['Play All',     function () { playSongs(getSongs(), 0, false); }],
            ['Add to Queue', function () { enqueue(getSongs()); }]
        ];
        actionButtons(buttons.concat(extra || []));
    }

    function renderSongs() {
        var terms = searchTerms();
        var songs = lib.songs.filter(function (s) { return matches(s, terms); });
        setHeading(S('Songs'));
        standardActions(currentList);
        trackView(songs, {empty: 'No songs match your search', columns: ['track', 'title', 'artist', 'album', 'year', 'length', 'rating']});
    }

    function renderArtist() {
        var artist = lib.artists[view.id];
        if (!artist) {
            return renderArtists();
        }
        var terms = searchTerms();
        var albums = Object.keys(artist.albums).map(function (id) { return lib.albums[id]; })
            .sort(function (a, b) { return (a.year - b.year) || collator.compare(a.name, b.name); });
        var songs = artist.songs.filter(function (s) { return matches(s, terms); });
        songs.sort(function (a, b) {
            return (lib.albums[a.album_id].year - lib.albums[b.album_id].year)
                || collator.compare(a.album, b.album) || albumOrder(a, b);
        });
        setHeading(artist.name);
        standardActions(currentList);

        var header = '<ul class="music-list music-list-compact">';
        albums.forEach(function (album) {
            header += albumItem(album, album.year || '');
        });
        header += '</ul>';
        trackView(songs, {header: header, columns: ['track', 'title', 'album', 'year', 'length', 'rating']});
    }

    function renderAlbum() {
        var album = lib.albums[view.id];
        if (!album) {
            return renderAlbums(null);
        }
        var terms = searchTerms();
        var songs = album.songs.filter(function (s) { return matches(s, terms); });
        setHeading(album.name);
        standardActions(currentList);
        var multiArtist = Object.keys(album.artistIds).length > 1;
        var header = '<div class="music-album-header">'
                   + '<div><h2>' + esc(album.name) + '</h2>'
                   + '<p>' + (album.artistId ? '<a href="' + HASH + 'artist/' + album.artistId + '">' + esc(album.artist) + '</a>' : esc(album.artist)) + '</p>'
                   + (album.year ? '<p class="music-dim">' + esc(album.year) + '</p>' : '') + '</div></div>';
        trackView(songs, {header: header,
                          columns: multiArtist ? ['track', 'title', 'artist', 'length', 'rating']
                                               : ['track', 'title', 'length', 'rating']});
    }

    function renderGenre() {
        var genre = lib.genres[view.id];
        if (!genre) {
            return renderGenres();
        }
        var terms = searchTerms();
        var songs = genre.songs.filter(function (s) { return matches(s, terms); }).sort(defaultOrder);
        setHeading(genre.name);
        standardActions(currentList);
        trackView(songs, {columns: ['track', 'title', 'artist', 'album', 'year', 'length', 'rating']});
    }

    function renderPlaylist() {
        var pl = playlistById(view.id);
        if (!pl) {
            location.hash = '#playlists';
            return;
        }
        var terms = searchTerms();
        var rows = [];
        pl.songs.forEach(function (id, i) {
            var song = lib.byId[id];
            if (song && matches(song, terms)) {
                rows.push({song: song, index: i});
            }
        });
        setHeading(pl.name);
        standardActions(currentList, [
            ['Rename',     function () { renamePlaylist(pl); }],
            ['Delete',     function () { deletePlaylist(pl); }, 'music-danger']
        ]);
        trackView(rows, {rows: true, ordered: 'playlist', empty: 'This playlist is empty'});
    }

    function gridSearch(items) {
        var terms = searchTerms();
        return items.filter(function (item) {
            var text = (item.name + ' ' + (item.artist || '')).toLowerCase();
            return terms.every(function (t) { return text.indexOf(t) >= 0; });
        });
    }

    function renderArtists() {
        var artists = gridSearch(Object.keys(lib.artists).map(function (id) { return lib.artists[id]; }))
            .sort(function (a, b) { return collator.compare(a.name, b.name); });
        setHeading(S('Artists'));
        actionButtons([]);
        var html = '<ul class="music-list">';
        artists.forEach(function (artist) {
            html += '<li><a href="' + HASH + 'artist/' + artist.id + '">' + icon('artist')
                  + '<span class="music-list-name">' + esc(artist.name) + '</span></a></li>';
        });
        content.innerHTML = html + '</ul>' + (artists.length ? '' : emptyHtml('No songs match your search'));
        view.songs = [];
    }

    function renderAlbums() {
        var albums = gridSearch(Object.keys(lib.albums).map(function (id) { return lib.albums[id]; }))
            .sort(function (a, b) { return collator.compare(a.name, b.name); });
        setHeading(S('Albums'));
        actionButtons([]);
        var html = '<ul class="music-list">';
        albums.forEach(function (album) {
            html += albumItem(album, album.artist + (album.year ? ' \u00b7 ' + album.year : ''));
        });
        content.innerHTML = html + '</ul>' + (albums.length ? '' : emptyHtml('No songs match your search'));
        view.songs = [];
    }

    function albumItem(album, sub) {
        return '<li><a href="' + HASH + 'album/' + album.id + '">' + icon('album')
             + '<span class="music-list-name">' + esc(album.name) + '</span>'
             + '<span class="music-dim">' + esc(sub) + '</span>'
             + '<button type="button" class="music-icon-button" data-play-album="' + album.id + '" title="' + esc(S('Play')) + '">' + icon('play') + '</button></a></li>';
    }

    function renderGenres() {
        var genres = gridSearch(Object.keys(lib.genres).map(function (id) { return lib.genres[id]; }))
            .sort(function (a, b) { return collator.compare(a.name, b.name); });
        setHeading(S('Genres'));
        actionButtons([]);
        var html = '<ul class="music-list">';
        genres.forEach(function (genre) {
            html += '<li><a href="' + HASH + 'genre/' + genre.id + '">' + icon('genre')
                  + '<span class="music-list-name">' + esc(genre.name) + '</span></a></li>';
        });
        content.innerHTML = html + '</ul>' + (genres.length ? '' : emptyHtml('No songs match your search'));
        view.songs = [];
    }

    function emptyHtml(message) {
        return '<p class="music-message">' + esc(S(message)) + '</p>';
    }

/*
 * Track list (virtualized so large libraries stay fast)
 */

    var track = null;

    function trackView(items, options) {
        options = options || {};
        var rows = options.rows ? items : items.map(function (s) { return {song: s, index: -1}; });
        view.songs   = rows;
        view.ordered = options.ordered || null;
        if (view.sort && !view.ordered) {
            var cmp = COLUMNS[view.sort.key].sort;
            var dir = view.sort.dir;
            rows.sort(function (a, b) {
                var r = cmp(a.song, b.song);
                return dir === 'asc' ? r : -r;
            });
        }
        view.allColumns = options.columns || TRACK_COLUMNS;
        view.columns = fitColumns(view.allColumns);

        var widths = view.columns.map(function (key) { return WIDTHS[key]; }).join(' ');
        var html = (options.header || '') + '<div class="music-tracks" role="grid" style="--music-cols: ' + widths + '">'
                 + '<div class="music-row music-head" role="row">';
        view.columns.forEach(function (key) {
            var col = COLUMNS[key];
            var sorted = view.sort && view.sort.key === key;
            html += '<span class="music-cell ' + col.cls + (view.ordered ? '' : ' sortable') + (sorted ? ' sorted ' + view.sort.dir : '')
                  + '" data-sort="' + key + '" role="columnheader">' + esc(S(col.label)) + '</span>';
        });
        html += '</div><div class="music-body" style="height:' + (rows.length * ROW) + 'px"></div></div>';
        if (!rows.length) {
            html += emptyHtml(options.empty || 'No songs match your search');
        }
        content.innerHTML = html;
        track = {body: content.querySelector('.music-body'), first: -1, last: -1};
        drawRows(true);
    }

    function sortBy(key) {
        if (view.ordered) {
            return;
        }
        var dir = view.sort && view.sort.key === key && view.sort.dir === 'asc' ? 'desc' : 'asc';
        view.sort = {key: key, dir: dir};
        var cmp = COLUMNS[key].sort;
        view.songs.sort(function (a, b) {
            var r = cmp(a.song, b.song);
            return dir === 'asc' ? r : -r;
        });
        view.selected = {};
        view.anchor = view.cursor = -1;
        var heads = content.querySelectorAll('.music-head .music-cell');
        for (var i = 0; i < heads.length; i++) {
            var sorted = heads[i].getAttribute('data-sort') === key;
            heads[i].classList.toggle('sorted', sorted);
            heads[i].classList.toggle('asc', sorted && dir === 'asc');
            heads[i].classList.toggle('desc', sorted && dir === 'desc');
        }
        drawRows(true);
    }

    function drawRows(force) {
        if (!track || !track.body.isConnected) {
            return;
        }
        var top = content.scrollTop - track.body.offsetTop;
        var first = Math.max(0, Math.floor(top / ROW) - 10);
        var last = Math.min(view.songs.length, Math.ceil((top + content.clientHeight) / ROW) + 10);
        if (!force && first === track.first && last === track.last) {
            return;
        }
        track.first = first;
        track.last = last;

        var current = currentSong();
        var html = '';
        for (var i = first; i < last; i++) {
            var row = view.songs[i];
            var s = row.song;
            var playing = current && s.id === current.id;
            html += '<div class="music-row' + (view.selected[i] ? ' selected' : '') + (playing ? ' playing' : '')
                  + '" role="row" draggable="true" data-i="' + i + '" style="top:' + (i * ROW) + 'px">';
            for (var c = 0; c < view.columns.length; c++) {
                var key = view.columns[c];
                var value;
                switch (key) {
                    case 'track':  value = playing ? icon('nowplay') : (s.track || ''); break;
                    case 'title':  value = esc(s.title); break;
                    case 'artist': value = '<a href="' + HASH + 'artist/' + s.artist_id + '">' + esc(s.artist) + '</a>'; break;
                    case 'album':  value = '<a href="' + HASH + 'album/' + s.album_id + '">' + esc(s.album) + '</a>'; break;
                    case 'genre':  value = s.genre_id ? '<a href="' + HASH + 'genre/' + s.genre_id + '">' + esc(s.genre) + '</a>' : ''; break;
                    case 'year':   value = s.year || ''; break;
                    case 'length': value = duration(s.length); break;
                    case 'rating': value = ratingHtml(s.rating, s.id); break;
                }
                html += '<span class="music-cell ' + COLUMNS[key].cls + '"' + (key === 'title' ? ' title="' + esc(s.title) + '"' : '') + '>' + value + '</span>';
            }
            html += '</div>';
        }
        track.body.innerHTML = html;
    }

    function refreshRows() {
        if (track) {
            drawRows(true);
        }
    }

    function selectedIndexes() {
        return Object.keys(view.selected).map(Number).sort(function (a, b) { return a - b; });
    }

    function selectedSongs() {
        return selectedIndexes().map(function (i) { return view.songs[i].song; });
    }

    function selectRow(i, e) {
        if (e && e.shiftKey && view.anchor >= 0) {
            if (!e.ctrlKey && !e.metaKey) {
                view.selected = {};
            }
            var a = Math.min(view.anchor, i);
            var b = Math.max(view.anchor, i);
            for (var n = a; n <= b; n++) {
                view.selected[n] = true;
            }
        }
        else if (e && (e.ctrlKey || e.metaKey)) {
            if (view.selected[i]) {
                delete view.selected[i];
            }
            else {
                view.selected[i] = true;
            }
            view.anchor = i;
        }
        else {
            view.selected = {};
            view.selected[i] = true;
            view.anchor = i;
        }
        view.cursor = i;
        markSelected();
    }

    function markSelected() {
        if (!track) {
            return;
        }
        var rows = track.body.children;
        for (var n = 0; n < rows.length; n++) {
            rows[n].classList.toggle('selected', !!view.selected[rows[n].getAttribute('data-i')]);
        }
    }

    function ensureVisible(i) {
        if (!track) {
            return;
        }
        var top = track.body.offsetTop + i * ROW;
        var head = ROW;
        if (top - head < content.scrollTop) {
            content.scrollTop = top - head;
        }
        else if (top + ROW > content.scrollTop + content.clientHeight) {
            content.scrollTop = top + ROW - content.clientHeight;
        }
    }

    function playRow(i) {
        var row = view.songs[i];
        if (!row) {
            return;
        }
        playSongs(currentList(), i);
    }

    function removeRows(indexes) {
        if (view.ordered === 'playlist') {
            var pl = playlistById(view.id);
            var remove = {};
            indexes.forEach(function (i) { remove[view.songs[i].index] = true; });
            pl.songs = pl.songs.filter(function (id, i) { return !remove[i]; });
            savePlaylist(pl);
            render();
        }
    }

/*
 * Playlists
 */

    function drawPlaylists() {
        playlists.sort(function (a, b) { return collator.compare(a.name, b.name); });
        if (view.type === 'playlists') {
            renderPlaylists();
        }
    }

    function renderPlaylists() {
        var list = gridSearch(playlists);
        setHeading(S('Playlists'));
        actionButtons([]);
        var html = '<ul class="music-list">';
        list.forEach(function (pl) {
            html += '<li><a href="' + HASH + 'playlist/' + pl.id + '">' + icon('playlist')
                  + '<span class="music-list-name">' + esc(pl.name) + '</span></a></li>';
        });
        content.innerHTML = html + '</ul>' + (list.length ? '' : emptyHtml('No songs match your search'));
        view.songs = [];
        track = null;
    }

    var playlistTimers = {};
    function savePlaylist(pl) {
        drawPlaylists();
        clearTimeout(playlistTimers[pl.id]);
        playlistTimers[pl.id] = setTimeout(function () {
            apiPost('playlist_save', {id: pl.id, name: pl.name, songs: pl.songs})
                .catch(function () { toast(S('Could not save the playlist.')); });
        }, 500);
    }

    function newPlaylist(songs) {
        ask(S('New Playlist'), S('Playlist name'), '', function (name) {
            apiPost('playlist_save', {name: name, songs: (songs || []).map(function (s) { return s.id; })})
                .then(function (r) {
                    playlists.push({id: r.id, name: r.name, songs: r.songs});
                    drawPlaylists();
                    location.hash = '#playlist/' + r.id;
                })
                .catch(function (e) { toast(S('Could not save the playlist.') + ' ' + e.message); });
        });
    }

    function renamePlaylist(pl) {
        ask(S('Rename'), S('Playlist name'), pl.name, function (name) {
            var old = pl.name;
            pl.name = name;
            apiPost('playlist_save', {id: pl.id, name: name, songs: pl.songs})
                .then(function () {
                    drawPlaylists();
                    render();
                })
                .catch(function (e) {
                    pl.name = old;
                    toast(S('Could not save the playlist.') + ' ' + e.message);
                });
        });
    }

    function deletePlaylist(pl) {
        confirmDialog(S('Delete the playlist "$1"?').replace('$1', pl.name), function () {
            apiPost('playlist_delete', {id: pl.id}).then(function () {
                playlists = playlists.filter(function (p) { return p.id !== pl.id; });
                drawPlaylists();
                location.hash = '#playlists';
            }).catch(function () { toast(S('Could not save the playlist.')); });
        });
    }


/*
 * Dialogs
 */

    function dialog(title, bodyHtml, onOk, focusSel) {
        var dlg = document.createElement('dialog');
        dlg.className = 'music-dialog';
        dlg.innerHTML = '<form method="dialog"><h3 class="menu">' + esc(title) + '</h3><div class="music-dialog-body">' + bodyHtml + '</div>'
                      + '<div class="music-dialog-buttons commands"><button type="button" value="cancel">' + esc(S('Cancel')) + '</button>'
                      + '<button type="submit" value="ok" class="music-primary">' + esc(S('OK')) + '</button></div></form>';
        document.body.appendChild(dlg);
        var form = dlg.querySelector('form');
        dlg.querySelector('button[value=cancel]').addEventListener('click', function () { dlg.close(); });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            if (onOk(dlg) !== false) {
                dlg.close();
            }
        });
        dlg.addEventListener('close', function () { dlg.parentNode.removeChild(dlg); });
        dlg.showModal();
        if (focusSel) {
            var f = dlg.querySelector(focusSel);
            f.focus();
            if (f.setSelectionRange) {
                f.setSelectionRange(0, f.value.length);
            }
        }
    }

    function ask(title, label, value, onOk) {
        dialog(title, '<label>' + esc(label) + '<input type="text" maxlength="255" required value="' + esc(value) + '"></label>', function (dlg) {
            var name = dlg.querySelector('input').value.trim();
            if (!name) {
                return false;
            }
            onOk(name);
        }, 'input');
    }

    function confirmDialog(message, onOk) {
        dialog(S('Delete'), '<p>' + esc(message) + '</p>', function () { onOk(); });
    }

/*
 * Context menu
 */

    var menu = byId('music_menu');

    function hideMenu() {
        menu.hidden = true;
        menu.innerHTML = '';
    }

    function showMenu(x, y, items) {
        menu.innerHTML = '';
        items.forEach(function (item) {
            var li = document.createElement('li');
            if (item === '-') {
                li.className = 'sep';
            }
            else {
                li.textContent = item.label;
                li.tabIndex = -1;
                li.addEventListener('click', function () {
                    hideMenu();
                    item.action();
                });
            }
            menu.appendChild(li);
        });
        menu.hidden = false;
        var w = menu.offsetWidth;
        var h = menu.offsetHeight;
        menu.style.left = Math.min(x, window.innerWidth - w - 4) + 'px';
        menu.style.top = Math.min(y, window.innerHeight - h - 4) + 'px';
    }

    function songMenu(x, y) {
        var songs = selectedSongs();
        if (!songs.length) {
            return;
        }
        var items = [
            {label: S('Play'),         action: function () { playSongs(songs, 0); }},
            {label: S('Play Next'),    action: function () { enqueue(songs, true); }},
            {label: S('Add to Queue'), action: function () { enqueue(songs); }}
        ];
        if (songs.length === 1) {
            items.push('-');
            items.push({label: S('Go to Artist'), action: function () { location.hash = '#artist/' + songs[0].artist_id; }});
            items.push({label: S('Go to Album'),  action: function () { location.hash = '#album/' + songs[0].album_id; }});
        }
        if (view.ordered) {
            items.push('-');
            items.push({label: S('Remove'), action: function () { removeRows(selectedIndexes()); }});
        }
        showMenu(x, y, items);
    }

/*
 * Random mix
 */

    function renderRandom() {
        var mix = view.mix || (view.mix = {type: 'all', ids: {}, count: 25, rating: 0, songs: null});
        setHeading(S('Random Mix'));
        if (mix.songs && mix.songs.length) {
            standardActions(function () { return mix.songs; });
        }
        else {
            actionButtons([]);
        }

        var sources = {artist: lib.artists, album: lib.albums, genre: lib.genres};
        var html = '<form class="music-mix commandbox" id="music_mix_form"><div class="music-mix-row">';
        [['all', 'All songs'], ['artist', 'From artists'], ['album', 'From albums'], ['genre', 'From genres']].forEach(function (o) {
            html += '<label><input type="radio" class="radio" name="type" value="' + o[0] + '"' + (mix.type === o[0] ? ' checked' : '') + '> ' + esc(S(o[1])) + '</label>';
        });
        html += '</div>';
        if (mix.type !== 'all') {
            var items = Object.keys(sources[mix.type]).map(function (id) { return sources[mix.type][id]; })
                .sort(function (a, b) { return collator.compare(a.name, b.name); });
            html += '<div class="music-mix-pick">';
            items.forEach(function (item) {
                html += '<label><input type="checkbox" value="' + item.id + '"' + (mix.ids[item.id] ? ' checked' : '') + '> '
                      + esc(item.name) + (mix.type === 'album' ? ' <span class="music-dim">' + esc(item.artist) + '</span>' : '') + '</label>';
            });
            html += '</div>';
        }
        html += '<div class="music-mix-row"><label>' + esc(S('Number of songs'))
              + ' <input type="number" name="count" min="1" max="500" value="' + mix.count + '"></label>'
              + '<label>' + esc(S('Minimum rating')) + ' <select name="rating"><option value="0">' + esc(S('Any')) + '</option>';
        for (var r = 1; r <= 5; r++) {
            html += '<option value="' + (r * 2) + '"' + (mix.rating === r * 2 ? ' selected' : '') + '>' + new Array(r + 1).join('\u2605') + '</option>';
        }
        html += '</select></label><span class="commands"><input type="submit" class="x-submit" value="' + esc(S('Create Mix')) + '"></span></div></form>';

        if (mix.songs) {
            trackView(mix.songs, {header: html, empty: 'No songs match your search'});
        }
        else {
            content.innerHTML = html;
            view.songs = [];
            track = null;
        }

        var form = byId('music_mix_form');
        form.addEventListener('change', function (e) {
            if (e.target.name === 'type') {
                mix.type = e.target.value;
                mix.ids = {};
                renderRandom();
            }
            else if (e.target.type === 'checkbox') {
                if (e.target.checked) {
                    mix.ids[e.target.value] = true;
                }
                else {
                    delete mix.ids[e.target.value];
                }
            }
        });
        form.addEventListener('submit', function (e) {
            e.preventDefault();
            mix.count  = Math.min(500, Math.max(1, parseInt(form.count.value, 10) || 25));
            mix.rating = parseInt(form.rating.value, 10) || 0;
            var pool = lib.songs;
            if (mix.type !== 'all') {
                var ids = Object.keys(mix.ids);
                if (!ids.length) {
                    toast(S('Select some items above, or choose All songs.'));
                    return;
                }
                var key = mix.type + '_id';
                pool = pool.filter(function (s) { return mix.ids[s[key]]; });
            }
            pool = pool.filter(function (s) { return s.rating >= mix.rating; });
            mix.songs = shuffled(pool).slice(0, mix.count);
            view.selected = {};
            renderRandom();
        });
    }

/*
 * Stats
 */

    function renderStats() {
        setHeading(S('Stats'));
        actionButtons([]);
        var songs = lib.songs;
        var html = '';

        function top(list, cmp, n) {
            return list.slice().sort(cmp).slice(0, n || 10);
        }
        function songTable(title, list, extra) {
            if (!list.length) {
                return '';
            }
            var h = '<section class="music-stat-section"><h3 class="menu">' + esc(S(title)) + '</h3><ol class="music-stat-list">';
            list.forEach(function (s) {
                h += '<li><a href="#" data-play-song="' + s.id + '">' + esc(s.title) + '</a> <span class="music-dim">'
                   + esc(s.artist) + '</span><span class="music-stat-extra">' + extra(s) + '</span></li>';
            });
            return h + '</ol></section>';
        }

        var artistPlays = Object.keys(lib.artists).map(function (id) {
            var a = lib.artists[id];
            return {artist: a, plays: a.songs.reduce(function (t, s) { return t + s.plays; }, 0)};
        }).filter(function (a) { return a.plays; }).sort(function (a, b) { return b.plays - a.plays; }).slice(0, 10);

        var albumList = Object.keys(lib.albums).map(function (id) { return lib.albums[id]; });
        var albumPlays = albumList.map(function (a) {
            return {album: a, plays: a.songs.reduce(function (t, s) { return t + s.plays; }, 0),
                    added: a.songs.reduce(function (t, s) { return Math.max(t, s.added || 0); }, 0)};
        });

        html += '<div class="music-stat-columns">';
        html += songTable('Most Played Songs', top(songs.filter(function (s) { return s.plays; }), function (a, b) { return b.plays - a.plays; }),
                          function (s) { return esc(s.plays); });
        html += songTable('Top Rated Songs', top(songs.filter(function (s) { return s.rating; }), function (a, b) { return (b.rating - a.rating) || (b.plays - a.plays); }),
                          function (s) { return ratingHtml(s.rating, s.id); });
        html += songTable('Recently Played', top(songs.filter(function (s) { return s.lastplay; }), function (a, b) { return b.lastplay - a.lastplay; }),
                          function (s) { return esc(new Date(s.lastplay * 1000).toLocaleDateString()); });
        if (artistPlays.length) {
            html += '<section class="music-stat-section"><h3 class="menu">' + esc(S('Most Played Artists')) + '</h3><ol class="music-stat-list">';
            artistPlays.forEach(function (a) {
                html += '<li><a href="' + HASH + 'artist/' + a.artist.id + '">' + esc(a.artist.name) + '</a><span class="music-stat-extra">' + esc(a.plays) + '</span></li>';
            });
            html += '</ol></section>';
        }

        [['Most Played Albums', albumPlays.filter(function (a) { return a.plays; }).sort(function (a, b) { return b.plays - a.plays; })],
         ['Recently Added Albums', albumPlays.filter(function (a) { return a.added; }).sort(function (a, b) { return b.added - a.added; })]].forEach(function (group) {
            if (!group[1].length) {
                return;
            }
            html += '<section class="music-stat-section"><h3 class="menu">' + esc(S(group[0])) + '</h3><ol class="music-stat-list">';
            group[1].slice(0, 10).forEach(function (a) {
                html += '<li><a href="' + HASH + 'album/' + a.album.id + '">' + esc(a.album.name) + '</a> <span class="music-dim">'
                      + esc(a.album.artist) + '</span>' + (group[0] === 'Most Played Albums' ? '<span class="music-stat-extra">' + esc(a.plays) + '</span>' : '') + '</li>';
            });
            html += '</ol></section>';
        });
        html += '</div>';

        content.innerHTML = html;
        view.songs = [];
        track = null;
    }

/*
 * Events
 */

    function rowFromEvent(e) {
        var row = e.target.closest ? e.target.closest('.music-body .music-row') : null;
        return row ? parseInt(row.getAttribute('data-i'), 10) : -1;
    }

    content.addEventListener('scroll', function () {
        if (track) {
            window.requestAnimationFrame(function () { drawRows(false); });
        }
    });

    content.addEventListener('click', function (e) {
        var head = e.target.closest('.music-head .sortable');
        if (head) {
            sortBy(head.getAttribute('data-sort'));
            return;
        }
        var playAlbum = e.target.closest('[data-play-album]');
        if (playAlbum) {
            e.preventDefault();
            e.stopPropagation();
            var album = lib.albums[playAlbum.getAttribute('data-play-album')];
            playSongs(album.songs, 0, false);
            return;
        }
        var playSong = e.target.closest('[data-play-song]');
        if (playSong) {
            e.preventDefault();
            playSongs([lib.byId[playSong.getAttribute('data-play-song')]], 0);
            return;
        }
        if (e.target.closest('a')) {
            return;
        }
        var i = rowFromEvent(e);
        if (i >= 0) {
            selectRow(i, e);
        }
    });

    content.addEventListener('dblclick', function (e) {
        if (e.target.closest('a')) {
            return;
        }
        var i = rowFromEvent(e);
        if (i >= 0) {
            playRow(i);
        }
    });

    content.addEventListener('contextmenu', function (e) {
        var i = rowFromEvent(e);
        if (i < 0) {
            return;
        }
        e.preventDefault();
        if (!view.selected[i]) {
            selectRow(i, null);
        }
        songMenu(e.clientX, e.clientY);
    });

    // Drag rows to reorder the queue or a playlist, or onto a playlist in the sidebar
    var drag = null;
    var queueDrag = null;
    content.addEventListener('dragstart', function (e) {
        var i = rowFromEvent(e);
        if (i < 0) {
            return;
        }
        if (!view.selected[i]) {
            selectRow(i, null);
        }
        queueDrag = null;
        drag = {indexes: selectedIndexes(), songs: selectedSongs()};
        e.dataTransfer.effectAllowed = 'copyMove';
        e.dataTransfer.setData('text/plain', drag.songs.map(function (s) { return s.title; }).join('\n'));
    });

    function clearDropMarks() {
        var marks = document.querySelectorAll('.drop-before, .drop-after, .drop-target');
        for (var i = 0; i < marks.length; i++) {
            marks[i].classList.remove('drop-before', 'drop-after', 'drop-target');
        }
    }

    content.addEventListener('dragover', function (e) {
        if (!drag || !view.ordered || searchTerms().length) {
            return;
        }
        var row = e.target.closest('.music-body .music-row');
        if (!row) {
            return;
        }
        e.preventDefault();
        e.dataTransfer.dropEffect = 'move';
        clearDropMarks();
        var after = e.offsetY > ROW / 2;
        row.classList.add(after ? 'drop-after' : 'drop-before');
    });

    content.addEventListener('drop', function (e) {
        if (!drag || !view.ordered) {
            return;
        }
        var row = e.target.closest('.music-body .music-row');
        clearDropMarks();
        if (!row) {
            return;
        }
        e.preventDefault();
        var i = parseInt(row.getAttribute('data-i'), 10) + (e.offsetY > ROW / 2 ? 1 : 0);
        var pl = playlistById(view.id);
        var items = pl.songs.map(function (id, n) { return {id: id, n: n}; });
        var from = drag.indexes.map(function (n) { return view.songs[n].index; });
        var to = i < view.songs.length ? view.songs[i].index : pl.songs.length;
        var moving = items.filter(function (it) { return from.indexOf(it.n) >= 0; });
        var rest = items.filter(function (it) { return from.indexOf(it.n) < 0; });
        var before = items.slice(0, to).filter(function (it) { return from.indexOf(it.n) < 0; }).length;
        Array.prototype.splice.apply(rest, [before, 0].concat(moving));
        pl.songs = rest.map(function (it) { return it.id; });
        var moved = [];
        rest.forEach(function (it, n) { if (from.indexOf(it.n) >= 0) { moved.push(n); } });
        savePlaylist(pl);
        var scroll = content.scrollTop;
        render();
        content.scrollTop = scroll;
        view.selected = {};
        moved.forEach(function (n) { view.selected[n] = true; });
        drawRows(true);
        drag = null;
    });

    content.addEventListener('dragend', function () {
        drag = null;
        clearDropMarks();
    });

    // Queue panel: select, play, reorder, remove, and accept songs dragged from the list
    queueEl.addEventListener('click', function (e) {
        var i = queueItem(e);
        if (i >= 0) {
            selectQueue(i, e);
        }
    });
    queueEl.addEventListener('dblclick', function (e) {
        var i = queueItem(e);
        if (i >= 0) {
            playIndex(i);
        }
    });
    queueEl.addEventListener('contextmenu', function (e) {
        var i = queueItem(e);
        if (i < 0) {
            return;
        }
        e.preventDefault();
        if (!queueSel[i]) {
            selectQueue(i, null);
        }
        var songs = queueIndexes().map(function (n) { return lib.byId[player.queue[n]]; });
        var items = [{label: S('Play'), action: function () { playIndex(queueIndexes()[0]); }}];
        if (songs.length === 1) {
            items.push({label: S('Go to Artist'), action: function () { location.hash = '#artist/' + songs[0].artist_id; }});
            items.push({label: S('Go to Album'),  action: function () { location.hash = '#album/' + songs[0].album_id; }});
        }
        items.push('-');
        items.push({label: S('Remove'), action: removeQueueSelection});
        showMenu(e.clientX, e.clientY, items);
    });
    queueEl.addEventListener('keydown', function (e) {
        if (e.key === 'Delete' || e.key === 'Backspace') {
            e.preventDefault();
            removeQueueSelection();
        }
    });
    queueEl.tabIndex = 0;
    queueEl.addEventListener('dragstart', function (e) {
        var i = queueItem(e);
        if (i < 0) {
            return;
        }
        if (!queueSel[i]) {
            selectQueue(i, null);
        }
        drag = null;
        queueDrag = queueIndexes();
        e.dataTransfer.effectAllowed = 'move';
        e.dataTransfer.setData('text/plain', 'queue');
    });
    var queuePanel = document.querySelector('.music-queue');
    queuePanel.addEventListener('dragover', function (e) {
        if (!queueDrag && !drag) {
            return;
        }
        e.preventDefault();
        e.dataTransfer.dropEffect = queueDrag ? 'move' : 'copy';
        clearDropMarks();
        var li = e.target.closest('li[data-q]');
        if (li) {
            li.classList.add(e.offsetY > li.offsetHeight / 2 ? 'drop-after' : 'drop-before');
        }
        else {
            queuePanel.classList.add('drop-target');
        }
    });
    queuePanel.addEventListener('drop', function (e) {
        var li = e.target.closest('li[data-q]');
        var to = li ? parseInt(li.getAttribute('data-q'), 10) + (e.offsetY > li.offsetHeight / 2 ? 1 : 0) : player.queue.length;
        clearDropMarks();
        if (queueDrag) {
            e.preventDefault();
            var moved = moveInQueue(queueDrag, to);
            queueSel = {};
            moved.forEach(function (n) { queueSel[n] = true; });
            drawQueue();
        }
        else if (drag) {
            e.preventDefault();
            var ids = drag.songs.map(function (s) { return s.id; });
            var current = currentIndex();
            Array.prototype.splice.apply(player.queue, [to, 0].concat(ids));
            rebuildOrder(current >= 0 ? (current >= to ? current + ids.length : current) : to);
            if (current < 0) {
                startCurrent(false);
            }
            updateQueueCount();
            saveState();
        }
        drag = null;
        queueDrag = null;
    });
    queuePanel.addEventListener('dragleave', function (e) {
        if (e.target === queuePanel) {
            queuePanel.classList.remove('drop-target');
        }
    });
    queueEl.addEventListener('dragend', function () {
        queueDrag = null;
        clearDropMarks();
    });
    byId('music_queue_clear').addEventListener('click', function () {
        audio.pause();
        player.queue = [];
        queueSel = {};
        rebuildOrder(-1);
        startCurrent(false);
        updateQueueCount();
        saveState();
    });
    byId('music_queue_save').addEventListener('click', function () {
        if (player.queue.length) {
            newPlaylist(songsFor(player.queue));
        }
    });


    document.addEventListener('click', function (e) {
        if (!menu.hidden && !menu.contains(e.target)) {
            hideMenu();
        }
    });

    var searchTimer = null;
    search.addEventListener('input', function () {
        clearTimeout(searchTimer);
        searchTimer = setTimeout(function () {
            if (['random', 'stats'].indexOf(view.type) >= 0) {
                if (searchTerms().length) {
                    location.hash = '#songs';
                }
                return;
            }
            view.selected = {};
            render();
        }, 150);
    });

    document.addEventListener('keydown', function (e) {
        var inField = /^(INPUT|SELECT|TEXTAREA)$/.test(e.target.tagName) || e.target.isContentEditable;
        if ((e.ctrlKey || e.metaKey) && e.key === 'f') {
            e.preventDefault();
            search.focus();
            return;
        }
        if (e.key === 'Escape') {
            if (!menu.hidden) {
                hideMenu();
            }
            else if (e.target === search && search.value) {
                search.value = '';
                render();
            }
            return;
        }
        if (inField || document.querySelector('dialog[open]') || e.target.closest('.music-queue')) {
            return;
        }
        var sel = selectedIndexes();
        switch (e.key) {
            case ' ':
                e.preventDefault();
                togglePlay();
                break;
            case 'Enter':
                if (sel.length) {
                    e.preventDefault();
                    playRow(sel[0]);
                }
                break;
            case 'Delete':
            case 'Backspace':
                if (sel.length && view.ordered) {
                    e.preventDefault();
                    removeRows(sel);
                }
                break;
            case 'ArrowDown':
            case 'ArrowUp':
                if (view.songs.length) {
                    e.preventDefault();
                    var to = Math.max(0, Math.min(view.songs.length - 1, view.cursor + (e.key === 'ArrowDown' ? 1 : -1)));
                    selectRow(to, e.shiftKey ? {shiftKey: true} : null);
                    ensureVisible(to);
                }
                break;
            case 'a':
                if ((e.ctrlKey || e.metaKey) && view.songs.length) {
                    e.preventDefault();
                    view.selected = {};
                    for (var i = 0; i < view.songs.length; i++) {
                        view.selected[i] = true;
                    }
                    markSelected();
                }
                break;
        }
    });

    // Transport controls
    byId('music_play').addEventListener('click', togglePlay);
    byId('music_next').addEventListener('click', function () { next(false); });
    byId('music_prev').addEventListener('click', prev);
    byId('music_repeat').addEventListener('click', function () {
        player.repeat = player.repeat === 'off' ? 'all' : (player.repeat === 'all' ? 'one' : 'off');
        updateButtons();
        saveState();
    });
    var seek = byId('music_seek');
    seek.addEventListener('input', function () {
        seeking = true;
        var d = isFinite(audio.duration) ? audio.duration : 0;
        byId('music_time').textContent = duration(seek.value / 1000 * d * 1000);
    });
    seek.addEventListener('change', function () {
        var d = isFinite(audio.duration) ? audio.duration : 0;
        if (d) {
            audio.currentTime = seek.value / 1000 * d;
        }
        seeking = false;
    });

    audio.addEventListener('play', function () { updateButtons(); refreshRows(); drawQueue(); });
    audio.addEventListener('pause', function () { updateButtons(); refreshRows(); drawQueue(); saveState(); });
    audio.addEventListener('timeupdate', updateTime);
    audio.addEventListener('durationchange', updateTime);
    audio.addEventListener('playing', function () { player.errors = 0; });
    audio.addEventListener('ended', function () { next(true); });
    audio.addEventListener('error', function () {
        if (!audio.getAttribute('src')) {
            return;
        }
        toast(S('Could not play this song.'));
        player.errors++;
        if (player.errors < 3 && player.pos + 1 < player.order.length) {
            next(true);
        }
        else {
            updateButtons();
        }
    });

    if ('mediaSession' in navigator) {
        try {
            navigator.mediaSession.setActionHandler('play', togglePlay);
            navigator.mediaSession.setActionHandler('pause', togglePlay);
            navigator.mediaSession.setActionHandler('previoustrack', prev);
            navigator.mediaSession.setActionHandler('nexttrack', function () { next(false); });
        }
        catch (e) {}
    }

    // Fill the window below the MythWeb header
    var root = byId('music_player');
    function fit() {
        var top = root.getBoundingClientRect().top + window.pageYOffset;
        root.style.height = Math.max(520, window.innerHeight - top) + 'px';
        if (track && view.allColumns && fitColumns(view.allColumns).join() !== view.columns.join()) {
            var scroll = content.scrollTop;
            render();
            content.scrollTop = scroll;
        }
        drawRows(false);
    }
    window.addEventListener('resize', fit);
    window.addEventListener('hashchange', route);
    window.addEventListener('beforeunload', function () {
        clearTimeout(saveTimer);
        try {
            var state = loadState();
            state.time = audio.getAttribute('src') ? audio.currentTime || 0 : player.resumeAt;
            localStorage.setItem(STORE, JSON.stringify(state));
        }
        catch (e) {}
    });

/*
 * Start up
 */

    config.title = document.title;
    drawIcons();
    var navLinks = document.querySelectorAll('.music-sidebar a[data-view]');
    for (var n = 0; n < navLinks.length; n++) {
        navLinks[n].href = HASH + navLinks[n].getAttribute('data-view');
    }
    fit();

    var saved = loadState();
    player.repeat = saved.repeat || 'off';
    updateButtons();

    Promise.all([api('library'), api('playlists')]).then(function (results) {
        loadLibrary(results[0]);
        playlists = results[1].playlists || [];
        drawPlaylists();

        if (saved.queue && saved.queue.length) {
            player.queue = saved.queue.filter(function (id) { return lib.byId[id]; });
            var index = Math.min(saved.index >= 0 ? saved.index : 0, player.queue.length - 1);
            if (player.queue.length) {
                rebuildOrder(index);
                startCurrent(false, saved.time || 0);
            }
        }
        updateQueueCount();
        route();
    }).catch(function () {
        content.innerHTML = emptyHtml('Could not load the music library.');
    });
})();

<?php
/**
 * Rudimentary interface to MythVideo data
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Video
 **/

// Set the desired page title
    $page_title = 'MythWeb - '.t('Videos');

// Custom headers
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.root_url.'skins/video_common.css">';

// Print the page header
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';

    $json_flags  = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
    $video_count = is_array($All_Videos ?? null) ? count($All_Videos) : 0;
?>

<script type="text/javascript">
(function() {
    var root    = <?php echo json_encode(root_url, $json_flags) ?>;
    var strings = <?php echo json_encode(array(
                        'editing'  => trim(t('Editing ')),
                        'error'    => t('Error'),
                        'plot'     => t('Plot:'),
                        'rating'   => t('Rating:'),
                        'director' => t('Director:'),
                        'year'     => t('Year:'),
                    ), $json_flags) ?>;

    function escapeHtml(value) {
        var div = document.createElement('div');
        div.textContent = value == null ? '' : String(value);
        return div.innerHTML;
    }

    function card(id) {
        return document.querySelector('#videos .video[data-intid="' + Number(id) + '"]');
    }

// Read a response as JSON, or show the start of what the server sent instead
    function readJson(response) {
        return response.text().then(function(text) {
            try { return JSON.parse(text); }
            catch (e) {
                var doc = new DOMParser().parseFromString(text, 'text/html');
                throw new Error((doc.body.textContent || text).trim().slice(0, 300) || strings.error);
            }
        });
    }

/* ---- Details tooltip ---- */

    function details(element) {
        var id = element.getAttribute('data-intid');
        if (!id) return null;
        return fetch(root + 'video/details?id=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(readJson)
            .then(function(data) {
                var v = data.video || {};
                var rows = [['plot', v.plot], ['rating', v.rating], ['director', v.director], ['year', v.year]];
                return '<dl class="details_list">' + rows.map(function(r) {
                    return '<dt>' + escapeHtml(strings[r[0]]) + '</dt><dd>' + (r[1] ? escapeHtml(r[1]) : '&nbsp;') + '</dd>';
                }).join('') + '</dl>';
            })
            .catch(function(err) {
                console.error('Error fetching video details:', err);
                return '';
            });
    }

/* ---- Edit dialog ---- */

    function openEditor(id) {
        var dialog = document.getElementById('video_edit_dialog');
        var body   = dialog.querySelector('.ve-body');
        var c      = card(id);
        dialog.querySelector('.ve-title').textContent = strings.editing + ' ' + (c ? c.querySelector('.title a').textContent : '');
        body.textContent = '';
        dialog.showModal();
        fetch(root + 'video/edit?fragment=1&intid=' + encodeURIComponent(id), { credentials: 'same-origin' })
            .then(function(r) {
                return r.text().then(function(text) {
                    if (!r.ok) throw new Error(text);
                    return text;
                });
            })
            .then(function(html) {
                body.innerHTML = html;
                var first = body.querySelector('input[type="text"]');
                if (first) first.focus();
            })
            .catch(function(err) {
                body.textContent = err.message || strings.error;
            });
    }

    function saveEditor(form) {
        var data   = new FormData(form);
        var fields = form.querySelectorAll('input, select, textarea, button');
        data.append('submit', '1');
        fields.forEach(function(el) { el.disabled = true; });
        fetch(form.action, {
            method:      'POST',
            credentials: 'same-origin',
            headers:     { 'X-Requested-With': 'fetch' },
            body:        data
        })
            .then(readJson)
            .then(function(result) {
                if (!result.ok) throw new Error(result.error || strings.error);
                updateCard(result.video);
                document.getElementById('video_edit_dialog').close();
                applyFilter();
            })
            .catch(function(err) {
                alert(err.message || strings.error);
                fields.forEach(function(el) { el.disabled = false; });
            });
    }

// Show the saved details on the video's card
    function updateCard(v) {
        var c = card(v.intid);
        if (!c) return;
        c.querySelector('.title a').textContent = v.title;
        var episode = c.querySelector('.episode');
        episode.textContent = v.season > 0 && v.episode >= 0
            ? '(S' + String(v.season).padStart(2, '0') + ' E' + String(v.episode).padStart(2, '0') + ')' : '';
        c.querySelector('.subtitle').textContent = v.subtitle;
        c.querySelector('.category').textContent = v.category;
        c.querySelector('.playtime').textContent = v.playtime;
        var imdb = c.querySelector('.imdb');
        imdb.textContent = '';
        if (v.inetref) {
            var a = document.createElement('a');
            a.href = v.imdb_url;
            a.textContent = v.inetref;
            imdb.appendChild(a);
        }
        c.dataset.title    = String(v.title).toLowerCase();
        c.dataset.category = v.category_id;
        c.dataset.genres   = v.genres.join(' ');
        c.dataset.browse   = v.browse;
    }

/* ---- Instant filtering ---- */

    var filterTimer = null;

    function applyFilter() {
        var title    = document.getElementById('filter_box').value.trim().toLowerCase();
        var category = document.getElementById('category').value;
        var genre    = document.getElementById('genre').value;
        var browse   = document.getElementById('browse').value;
        document.querySelectorAll('#videos .video').forEach(function(c) {
            var genres = (c.dataset.genres || '').split(' ');
            var show = (category === '-1' || c.dataset.category === category)
                    && (genre    === '-1' || genres.indexOf(genre) !== -1)
                    && (browse   === '-1' || c.dataset.browse === browse)
                    && (title    === ''   || (c.dataset.title || '').indexOf(title) !== -1);
            c.hidden = !show;
        });
    }

    function scheduleFilter() {
        clearTimeout(filterTimer);
        filterTimer = setTimeout(applyFilter, 250);
    }

    document.addEventListener('DOMContentLoaded', function() {
        if (window.mythTooltip)
            window.mythTooltip.options.fetchData = details;

        ['category', 'genre', 'browse'].forEach(function(id) {
            document.getElementById(id).addEventListener('change', applyFilter);
        });
        document.getElementById('filter_box').addEventListener('input', scheduleFilter);

        var dialog = document.getElementById('video_edit_dialog');
        if (!dialog || typeof dialog.showModal !== 'function') return;  // old browser: Edit opens the edit page
        document.addEventListener('click', function(e) {
            var a = e.target.closest('a[data-video-edit]');
            if (!a) return;
            e.preventDefault();
            openEditor(a.getAttribute('data-video-edit'));
        });
        dialog.addEventListener('click', function(e) {
            if (e.target.closest('[data-close]') || e.target === dialog) dialog.close();
        });
        dialog.addEventListener('submit', function(e) {
            var form = e.target.closest('form.video-edit-form');
            if (!form) return;
            e.preventDefault();
            saveEditor(form);
        });
    });
})();
</script>

<dialog id="video_edit_dialog" aria-labelledby="video_edit_title">
 <div class="ve-head">
  <span class="ve-title" id="video_edit_title"></span>
  <button type="button" class="ve-close" data-close aria-label="<?php echo html_entities(t('Cancel')); ?>">&times;</button>
 </div>
 <div class="ve-body"></div>
</dialog>

<form id="video_filters" class="video-toolbar" action="<?php echo root_url ?>video" method="POST">
    <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars((string)($_SESSION['csrf_token'] ?? ''), ENT_QUOTES); ?>">
    <span class="vt-label"><?php echo t('Display'); ?>:</span>
    <select name="category" id="category">
        <option value="-1"<?php if ($Filter_Category == -1) echo ' selected'; ?>><?php echo t('All Categories'); ?></option>
<?php
    foreach ($Category_String as $i => $name) {
        echo '        <option value="', (int)$i, '"', ($i == $Filter_Category && $Filter_Category != -1 ? ' selected' : ''), '>',
             html_entities($name), "</option>\n";
    }
?>
    </select>
    <select name="genre" id="genre">
        <option value="-1"<?php if ($Filter_Genre == -1) echo ' selected'; ?>><?php echo t('All Genres'); ?></option>
<?php
    foreach ($Genre_String as $i => $name) {
        echo '        <option value="', (int)$i, '"', ($i == $Filter_Genre && $Filter_Genre != -1 ? ' selected' : ''), '>',
             html_entities($name), "</option>\n";
    }
?>
    </select>
    <select name="browse" id="browse">
        <option value="-1"<?php if ($Filter_Browse == -1) echo ' selected'; ?>><?php echo t('Browse all'); ?></option>
        <option value="1"<?php  if ($Filter_Browse ==  1) echo ' selected'; ?>><?php echo t('Browse = yes'); ?></option>
        <option value="0"<?php  if ((string)$Filter_Browse === '0') echo ' selected'; ?>><?php echo t('Browse = no'); ?></option>
    </select>
    <label class="vt-field"><?php echo t('Title search'); ?>:
        <input id="filter_box" type="search" name="search" value="<?php echo html_entities($Filter_Search); ?>"></label>
    <label class="vt-field"><?php echo t('Admin Key'); ?>:
        <input type="password" name="VideoAdminPassword" value="" autocomplete="off" size="5"<?php if (!empty($_SESSION['video']['admin_ok'])) echo ' placeholder="'.html_entities(t('Unlocked')).'"'; ?>></label>
    <input type="submit" class="submit" value="<?php echo t('Save') ?>">
    <span class="vt-count"><?php echo $video_count ? tn('$1 video', '$1 videos', $video_count) : t('No videos'); ?></span>
</form>

<div id="videos" style="--video-card-width: <?php echo (int)video_img_width + 106; ?>px; --video-card-height: <?php echo (int)video_img_height + 28; ?>px;">

<div id="path">
    <b><?php echo t('Directory Structure'); ?></b><hr>
    <a class="<?php if (empty($_SESSION['video']['path']) || $_SESSION['video']['path'] == '/') echo 'active'; ?>" href="<?php echo root_url ?>video?path=/"><?php echo t('Root Directory'); ?></a><br><br>
<?php foreach ($PATH_TREE as $path) output_path_picker($path); ?>
</div>

<?php
    $show_covers = !empty($_SESSION['show_video_covers']);
    foreach ($All_Videos as $video) {
        $id = (int)$video->intid;
?>
    <div class="video" id="video-<?php echo $id; ?>" data-tooltip="true" data-intid="<?php echo $id; ?>"
         data-title="<?php echo html_entities(function_exists('mb_strtolower') ? mb_strtolower((string)$video->title) : strtolower((string)$video->title)); ?>"
         data-category="<?php echo (int)$video->category; ?>"
         data-genres="<?php echo implode(' ', array_map('intval', $video->genres)); ?>"
         data-browse="<?php echo (int)$video->browse; ?>">
        <div class="title">
            <a href="<?php echo html_entities($video->url); ?>"><?php echo html_entities($video->title); ?></a>
            <span class="episode"><?php if ($video->season > 0 && $video->episode >= 0) printf('(S%02d E%02d)', $video->season, $video->episode); ?></span>
            <div class="subtitle"><?php echo html_entities($video->subtitle); ?></div>
        </div>
        <div class="cover"><img<?php if ($show_covers && $video->cover_url !== '') echo ' src="'.html_entities($video->cover_url).'"'; ?> width="<?php echo (int)$video->cover_scaled_width; ?>" height="<?php echo (int)$video->cover_scaled_height; ?>" alt="<?php echo html_entities(t('Missing Cover')); ?>"></div>
        <div class="category"><?php echo html_entities($Category_String[$video->category] ?? ''); ?></div>
        <div class="playtime"><?php echo nice_length($video->length * 60); ?></div>
        <div class="imdb"><?php if (strlen((string)$video->inetref) && $video->inetref != '00000000') { ?><a href="<?php echo html_entities(makeImdbWebUrl($video->inetref)); ?>"><?php echo html_entities($video->inetref); ?></a><?php } ?></div>
        <div class="command">
            <span class="commands"><a href="<?php echo root_url ?>video/edit?intid=<?php echo $id; ?>" data-video-edit="<?php echo $id; ?>"><?php echo t('Edit') ?></a></span>
        </div>
    </div>
<?php
    }
?>
</div>
<?php

// Print the page footer
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';

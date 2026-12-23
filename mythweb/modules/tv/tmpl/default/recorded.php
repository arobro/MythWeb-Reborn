<?php
/**
 * Show recorded programs.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  TV
 *
 **/

// Set the desired page title
    $page_title = 'MythWeb - '.t('Recorded Programs');

// Custom headers
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.skin_url.'/tv_recorded.css">';
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.root_url.'skins/recorded_common.css">';

// Rss links
    $headers[] = '<link rel="alternate" type="application/rss+xml" href="'.str_replace(root_url, root_url.'rss/', $_SERVER['REQUEST_URI'] ?? '').'">';

// Print the page header
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';

// Global variables used here
    global $All_Shows, $Total_Programs, $Total_Time, $Total_Used, $Groups, $Program_Titles;

// Show the recgroup?
    if (is_countable($Groups) && count($Groups) > 1)
        $recgroup_cols = 1;
    else
        $recgroup_cols = 0;

// Setup for grouping by various sort orders
    $group_field = $_SESSION['recorded_sortby'][0]['field'] ?? '';
    if ($group_field == "")
        $group_field = "airdate";
    elseif ( ! (($group_field == "title") || ($group_field == "channum") || ($group_field == "airdate") || ($group_field == "recgroup")) )
        $group_field = "";

?>

<form id="change_title" action="<?php echo root_url ?>tv/recorded" method="get">
<table id="title_choices" class="commandbox commands" border="0" cellspacing="0" cellpadding="4">
<tr>
<?php if (is_countable($Groups) && count($Groups) > 1) { ?>
    <td class="x-group"><?php echo t('Show group') ?>:</td>
    <td><select name="recgroup" onchange="document.getElementById('change_title').submit()">
        <option value=""><?php echo t('All groups') ?></option><?php
        if (is_array($Groups)) {
            foreach($Groups as $recgroup => $count) {
                echo '<option id="Group '.htmlspecialchars($recgroup).'" value="'.htmlspecialchars($recgroup).'"';
                if (isset($_REQUEST['recgroup']) && $_REQUEST['recgroup'] == $recgroup)
                    echo ' SELECTED';
                echo '>'.html_entities($recgroup)
                    .' ('.tn('$1 recording', '$1 recordings', $count)
                    .')</option>';
            }
        }
        ?>
    </select></td>
<?php
    }
?>
    <td class="x-recordings"><?php echo t('Show recordings') ?>:</td>
    <td><select name="title" onchange="document.getElementById('change_title').submit()">
        <option id="All recordings" value=""><?php echo t('All recordings') ?></option>
<?php
        if (is_array($Program_Titles)) {
            foreach($Program_Titles as $title => $count) {
                echo '<option id="Title '.htmlspecialchars($title).'" value="'.htmlspecialchars($title).'"';
                if (isset($_REQUEST['title']) && $_REQUEST['title'] == $title)
                    echo ' SELECTED';
                echo '>'.html_entities($title)
                    .($count > 1 ? ' ('.tn('$1 episode', '$1 episodes', $count).')' : "")
                    ."</option>\n";
            }
        }
?>
    </select></td>
</tr>
</table>
</form>
<table id="recorded_list" border="0" cellpadding="0" cellspacing="0" class="list small">
<tr class="menu">
    <td class="list"<?php if ($group_field) echo ' colspan="2"' ?>>&nbsp;</td>
    <th class="x-title"><?php             echo get_sort_link('title',           t('Title'))            ?></th>
    <th class="x-subtitle"><?php          echo get_sort_link('subtitle',        t('Subtitle'))         ?></th>
    <th class="x-seasep"><?php            echo get_sort_link('season',          t('Seas/Ep'))          ?></th>
    <th class="x-programid"><?php         echo get_sort_link('programid',       t('Program ID'))       ?></th>
    <th class="x-originalairdate"><?php   echo get_sort_link('originalairdate', t('Original Airdate')) ?></th>
    <th class="x-airdate"><?php           echo get_sort_link('airdate',         t('Airdate'))          ?></th>
    <th class="x-channum"><?php           echo get_sort_link('channum',         t('Channel'))          ?></th>
<?php
    if ($recgroup_cols)
        echo '    <th class="x-recgroup">', get_sort_link('recgroup', t('Recording Group')), "</td>\n";
?>
    <th class="x-length"><?php   echo get_sort_link('length',    t('Length'));    ?></th>
    <th class="x-filesize"><?php echo get_sort_link('file_size', t('File Size')); ?></th>
</tr><?php
    $row     = 0;
    $section = -1;
    $row_count = array();
    $row_section = array();

    $prev_group = '';
    $cur_group  = '';

    $offset = (int) ($_REQUEST['offset'] ?? 0);
    $paging = (int) ($_SESSION['recorded_paging'] ?? 0);
    $rows = $offset;

    if (is_array($All_Shows)) {
        foreach ($All_Shows as $show) {
            flush();

            if (is_null($show))
                continue;

            if ($paging > 0 && $rows > 0) {
                $rows--;
                continue;
            }

        // Print a dividing row if grouping changes
            switch ($group_field) {
                case 'airdate':
                    $cur_group = isset($_SESSION['date_listing_jump2']) ? date($_SESSION['date_listing_jump2'], $show->starttime) : date('Y-m-d', $show->starttime);
                    break;
                case 'recgroup':
                    $cur_group = $show->recgroup;
                    break;
                case 'channum':
                    $cur_group = $show->channel->channum.' - '.$show->channel->name;
                    break;
                case 'title':
                    $cur_group = $show->title;
                    break;
            }

            if ( $cur_group != $prev_group && $group_field != '' ) {
                $section++;
                $cur_group_html = html_entities($cur_group);
                $colspan = 11 + $recgroup_cols;
                print <<<EOM
<tr id="breakrow_$section" class="list_separator">
    <td colspan="$colspan" class="list_separator">{$cur_group_html}</td>
</tr>
EOM;
            }

            echo "<tr id=\"inforow_$row\" class=\"recorded inforow\">\n";
            if ($group_field != "")
                echo "    <td class=\"list\" rowspan=\"2\">&nbsp;</td>\n";
?>
    <td rowspan="2" class="x-pixmap<?php
        if (!empty($_SESSION['recorded_pixmaps'])) { ?>"><?php
        $padding = 39 - (50 / $show->getAspect());
        if ($padding > 0) { ?>
        <div style="height: <?php echo $padding; ?>px; width: 100px; float: left;">
        </div><?php } ?>
        <a class="x-pixmap" href="<?php echo root_url ?>tv/detail/<?php echo $show->chanid, '/', $show->recstartts ?>" title="<?php echo t('Recording Details') ?>"
            ><img src="<?php echo $show->thumb_url(100,0) ?>" width="100" height="<?php echo floor(100 / $show->getAspect()); ?>"></a>
<?php   }
        else
            echo ' -noimg">';
?>
        <a class="x-download"
            href="<?php echo video_url($show, true) ?>" title="<?php echo t('ASX Stream'); ?>"
            ><img height="24" width="24" src="<?php echo skin_url ?>/img/play_sm.png" alt="<?php echo t('ASX Stream'); ?>"></a>
        <a class="x-download"
            href="<?php echo $show->url ?>" title="<?php echo t('Direct Download'); ?>"
            ><img height="24" width="24" src="<?php echo skin_url ?>/img/video_sm.png" alt="<?php echo t('Direct Download'); ?>"></a>
        </td>
    <td class="x-title"><?php echo '<a href="', root_url, 'tv/detail/', $show->chanid, '/', $show->recstartts, '"'
                    .(!empty($_SESSION['recorded_pixmaps']) ? '' : " name=\"$row\"")
                    .' title="', t('Recording Details'), '"'
                    .'>'.html_entities($show->title).'</a>' ?></td>
    <td class="x-subtitle"><?php echo '<a href="', root_url, 'tv/detail/', $show->chanid, '/', $show->recstartts, '"'
                    .' title="', t('Recording Details'), '"'
                    .'>'.html_entities($show->subtitle).'</a>' ?></td>
    <td class="x-seasep"><?php if ($show->episode > 0) {echo $show->season,'x',str_pad($show->episode,2,"0",STR_PAD_LEFT);} ?></td>
    <td class="x-programid"><?php echo html_entities($show->programid) ?></td>
    <td class="x-originalairdate"><?php echo html_entities($show->airdate) ?></td>
    <td class="x-airdate"><?php echo isset($_SESSION['date_recorded2']) ? date($_SESSION['date_recorded2'], $show->starttime) : date('Y-m-d', $show->starttime) ?></td><?php
        if (isset($_SESSION["show_channel_icons"]) && $_SESSION["show_channel_icons"] == true && !empty($show->channel->icon)) {
    ?><td class="x-chanicon" rowspan="2"><a href="<?php echo root_url ?>tv/channel/<?php echo $show->channel->chanid, '/', $list_starttime ?? time() ?>"
                    title="<?php echo t('Details for: $1', html_entities($show->channel->name)) ?>">
                    <img class="channelicon" src="<?php echo html_entities($show->channel->icon) ?>"></a></td><?php
        } else { ?>
    <td class="x-channum" rowspan="2"><?php echo html_entities($show->channel->channum.' - '.$show->channel->name) ?></td><?php
        }
    if ($recgroup_cols)
        echo '    <td class="x-recgroup">', html_entities($show->recgroup), "</td>\n";
?>
    <td class="x-length"><?php echo nice_length($show->length) ?></td>
    <td class="x-filesize"><?php echo nice_filesize($show->filesize) ?></td>
    <td class="x-commands commands" rowspan="2"><?php
        if ($show->endtime > time()) {
            echo '<a href="', root_url, 'tv/detail/', $show->chanid, '/', $show->recstartts, '">',
                 t('Still Recording: Edit'),
                 "</a>\n        ";
        }
        if ($show->can_delete && user_allowed('allowDelete')) {
        ?><a onclick="javascript:confirm_delete(<?php echo $row+$offset ?>, false)"
            title="<?php echo html_entities(t('Delete $1', preg_replace('/: $/', '', $show->title.': '.$show->subtitle))) ?>"
            ><?php if (get_backend_setting('AutoExpireInsteadOfDelete') > 0 &&
                       $show->recgroup == 'Deleted')
                        echo t('Delete Forever');
                    else
                        echo t('Delete');
              ?></a>
        <a onclick="javascript:confirm_delete(<?php echo $row+$offset ?>, true)"
            title="<?php echo html_entities(t('Delete and allow rerecord: $1', preg_replace('/: $/', '', $show->title.': '.$show->subtitle))) ?>"
            ><?php echo t('Delete + Rerecord') ?></a>

<?php       if ($show->recgroup == 'Deleted') {
                echo '<a href="', root_url, 'tv/recorded?undelete=yes&chanid=', $show->chanid,
                    '&amp;starttime=', $show->recstartts, '&amp;', csrf_query(), '" ' ?>
                title="<?php echo html_entities(t('Undelete: $1', preg_replace('/: $/', '', $show->title.': '.$show->subtitle))) ?>"
                <?php echo '>' , t('Undelete') ?></a>
<?php       } ?>
<?php   } ?>
        </td>
</tr><tr id="statusrow_<?php echo $row ?>" class="recorded statusrow">
    <td colspan="6" valign="top"><?php echo html_entities($show->description) ?></td>
    <td colspan="<?php echo 2 + $recgroup_cols ?>" class="x-progflags"><?php
        // Auto expire is interactive
            $can_expire = user_allowed('allowDelete');
            echo $can_expire ? '<a onclick="set_autoexpire('.$row.')" class="_autoexpire">' : '',
                 '<img id="autoexpire_', $row, '" src="', skin_url, '/img/flags/';
            if ($show->auto_expire)
                echo 'autoexpire.png" title="', $can_expire ? t('Click to disable Auto Expire') : t('Auto Expire'), '"';
            else
                echo 'no_autoexpire.png" title="', $can_expire ? t('Click to enable Auto Expire') : '', '"';
            echo ' alt="">', $can_expire ? '</a>' : '';
        // The rest of the flags are just for display
            if ($show->closecaptioned)
                echo '<img src="'.skin_url.'/img/flags/cc.png"          title="'.t('Closed Captioning').'"   alt="">';
            if ($show->stereo)
                echo '<img src="'.skin_url.'/img/flags/stereo.png"      title="'.t('Stereo').'"              alt="">';
            if ($show->hdtv)
                echo '<img src="'.skin_url.'/img/flags/hd.png"         height=18 title="'.t('HD').'"                  alt="">';
            if ($show->hd_ready)
                echo '<img src="'.skin_url.'/img/flags/hd720.png"      height=18    title="'.t('720').'"                  alt="">';
            if ($show->fullhd)
                echo '<img src="'.skin_url.'/img/flags/hd1080.png"     height=18     title="'.t('1080').'"                  alt="">';
            if ($show->damaged)
                echo '<img src="'.skin_url.'/img/flags/damaged.png"    height=22      title="'.t('Damaged').'"                  alt="">';
            if ($show->has_commflag)
                echo '<img src="'.skin_url.'/img/flags/commflagged.png" title="'.t('Commercials Flagged').'" alt="">';
            if ($show->has_cutlist)
                echo '<img src="'.skin_url.'/img/flags/cutlist.png"     title="'.t('Has Cutlist').'"         alt="">';
            if ($show->bookmark)
                echo '<img src="'.skin_url.'/img/flags/bookmark.png"    title="'.t('has Bookmark').'"        alt="">';
            if ($show->is_watched)
                echo '<img src="'.skin_url.'/img/flags/watched.png"     title="'.t('Watched').'"             alt="">';
            if ($show->is_transcoded)
                echo '<img src="'.skin_url.'/img/flags/transcoded.png"     title="'.t('Transcoded').'"             alt="">';
        ?></td>
</tr><?php
            $prev_group = $cur_group;
        // Keep track of how many shows are visible in each section
            $row_count[$section] = ($row_count[$section] ?? 0) + 1;
        // Keep track of which shows are in which section
            $row_section[$row] = $section;
        // Increment row last
            $row++;
        // Only display as many as requested
            if ($paging > 0 && $row >= $paging)
                break;
        }
    }
?>

</table>

<div id="recorded_pager">
<?php
    if ($paging > 0 && is_array($All_Shows)) {
        echo 'Pages - ';
        $total_pages = ceil(count($All_Shows) / $paging);
        $current_page = $offset / $paging;
        for ($i = 1; $i <= $total_pages; $i++) {
            $query = '';
            foreach($_GET as $key => $value) {
                if ($key == 'offset')
                    continue;
                $query .= urlencode($key).'='.urlencode($value).'&';
            }
            $query .= 'offset='.(($i-1) * $paging);
            if ($i != 1)
                echo ' | ';
            echo '<a href="'.root_url.'tv/recorded?'.$query.'">'.$i.'</a>';
        }
    }
?>
</div>

<script type="text/javascript">
<!--

// Some initial values for global counters
    var diskused       = parseInt('<?php echo addslashes(disk_used) ?>');
    var programcount   = parseInt('<?php echo addslashes($Total_Programs ?? 0) ?>');
    var programs_shown = parseInt('<?php echo is_array($All_Shows) ? count($All_Shows) : 0 ?>');
    var totaltime      = parseInt('<?php echo addslashes($Total_Time ?? 0) ?>');

// Initialize some variables that will get set after the page table is printed
    var rowcount     = new Array();
    var rowsection   = new Array();
    var titles       = new Object;
    var groups       = new Object;

// Load the known shows
    var file  = null;
    var files = new Array();

<?php
    if (is_array($All_Shows)) {
        foreach ($All_Shows as $show) {
?>
    file = new Object();
    file.title      = <?php echo json_encode((string)$show->title, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    file.subtitle   = <?php echo json_encode(str_replace(array("\r", "\n"), ' ', (string)$show->subtitle), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    file.chanid     = '<?php echo addslashes($show->chanid)                 ?>';
    file.starttime  = '<?php echo addslashes($show->recstartts)             ?>';
    file.recgroup   = '<?php echo addslashes(str_replace('%2F', '/', rawurlencode($show->recgroup)))    ?>';
    file.filename   = '<?php echo addslashes(str_replace('%2F', '/', rawurlencode($show->filename)))    ?>';
    file.size       = '<?php echo addslashes($show->filesize)               ?>';
    file.length     = '<?php echo addslashes($show->recendts - $show->recstartts) ?>';
    file.autoexpire = <?php echo $show->auto_expire ? 1 : 0                 ?>;
    files.push(file);

<?php
        }
    }
?>

// Set the autoexpire flag
    function set_autoexpire(id) {
        var file = files[id];
        fetch('<?php echo root_url ?>tv/detail/' + file.chanid + '/' + file.starttime, {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    'toggle_autoexpire=' + (1 - file.autoexpire)
        })
        .then(function (res) { return res.text(); })
        .then(function (text) {
            if (text == 'success') {
            // Update to the new value
                file.autoexpire = 1 - file.autoexpire;
            // Fix the images
                var img = document.getElementById('autoexpire_' + id);
                img.src = '<?php echo skin_url, '/img/flags/' ?>'
                          + (file.autoexpire
                             ? ''
                             : 'no_')
                          + 'autoexpire.png';
                if (file.autoexpire)
                    img.title = '<?php echo addslashes(t('Click to disable Auto Expire')) ?>';
                else
                    img.title = '<?php echo addslashes(t('Click to enable Auto Expire')) ?>';
            }
            else if (text) {
                alert('Error: ' + text);
            }
        })
        .catch(function (err) { alert('Error: ' + err.message); });
    }

// Ways to make the table narrower, in order
    var fit_steps  = ['programid', 'filesize', 'length', 'recgroup', 'originalairdate', 'download',
                      'wrap', 'seasep', 'subtitle', 'channel', 'pixmap'];
    var fit_widths = [];
    var fit_level  = -1;

    function set_fit_level(level) {
        if (level === fit_level)
            return;
        fit_level = level;
        var table = document.getElementById('recorded_list');
        fit_steps.forEach(function (step, i) {
            table.classList.toggle('fit-' + step, i < level);
        });
    // Match the column spans to the visible columns
        var shown = function (selector) {
            return Array.prototype.filter.call(table.querySelectorAll(selector), function (cell) {
                return getComputedStyle(cell).display !== 'none';
            }).length;
        };
        var headings = shown('tr.menu th');
        var flags    = shown('tr.menu th.x-recgroup, tr.menu th.x-length, tr.menu th.x-filesize');
        var channel  = shown('tr.menu th.x-channum');
        table.querySelectorAll('tr.statusrow').forEach(function (row) {
            row.cells[0].colSpan       = headings - flags - channel;
            row.cells[1].colSpan       = flags || 1;
            row.cells[1].style.display = flags ? '' : 'none';
        });
        table.querySelectorAll('td.list_separator').forEach(function (cell) {
            cell.colSpan = headings + 2;
        });
    }

    function fit_columns() {
        var table  = document.getElementById('recorded_list');
        var style  = getComputedStyle(table);
        var margin = parseFloat(style.marginLeft) + parseFloat(style.marginRight);
        var space  = Infinity;
    // The second pass allows for a scrollbar that the first one caused
        for (var pass = 0; pass < 2; pass++) {
            space = Math.min(space, table.parentNode.clientWidth - margin);
            for (var level = 0; level < fit_steps.length; level++) {
                if (!fit_widths[level]) {
                    set_fit_level(level);
                    table.style.setProperty('width', '1px', 'important');
                    fit_widths[level] = table.offsetWidth;
                    table.style.width = '';
                }
                if (fit_widths[level] <= space)
                    break;
            }
            set_fit_level(level);
        }
    }
    fit_columns();
    window.addEventListener('resize', fit_columns);
// Measure again once the images have loaded
    window.addEventListener('load', function () {
        fit_widths = [];
        fit_columns();
    });

    function hide_element(id) {
        var e = document.getElementById(id);
        if (e)
            e.style.display = 'none';
        return e;
    }

    function set_text(id, text) {
        var e = document.getElementById(id);
        if (e)
            e.textContent = text;
    }

    function confirm_delete(id, forget_old) {
        var file = files[id];
        if (confirm("<?php echo t('Are you sure you want to delete the following show?')
                    ?>\n\n     "+file.title + ((file.subtitle == '') ? "" : ": " +file.subtitle))) {
        // Do the actual deletion
            if (programs_shown == 1)
                location.href = '<?php echo root_url ?>tv/recorded?delete=yes&chanid='+file.chanid
                                +'&starttime='+file.starttime
                                +'&<?php echo csrf_query() ?>'
                                +(forget_old
                                    ? '&forget_old=yes'
                                    : ''
                                 );
            else {
                ajax_add_request();
                fetch('<?php echo root_url; ?>tv/recorded', {
                    method:  'POST',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body:    new URLSearchParams({ ajax:       'yes',
                                                   'delete':   'yes',
                                                   chanid:     file.chanid,
                                                   starttime:  file.starttime,
                                                   forget_old: (forget_old ? 'yes' : ''),
                                                   id:         id
                                                 }).toString()
                })
                .then(function (res) {
                    if (!res.ok)
                        throw new Error(res.status + ' ' + res.statusText);
                    return res.json();
                })
                .then(function () { delete_success(id, file); })
                .catch(function (err) { delete_failure(file, err.message); });
            }
        }
    }

    function delete_success(id, file) {
    // Hide the row from view
        hide_element('inforow_' + id);
        hide_element('statusrow_' + id);
    // decrement the number of rows in a section
        var section   = rowsection[id];
        rowcount[section]--;
    // Decrement the number of episodes for this title
        titles[file.title]--;
        var episode_count = titles[file.title]
    // If we just hid the only row in a section, then hide the section break above it as well
        if (rowcount[section] == 0) {
            hide_element('breakrow_' + section);
        }
// UGLY! but works well enough...
    <?php if (is_countable($Groups) && count($Groups) > 1) { ?>
    // Change the recording groups dropdown on the fly.
        if (file.recgroup) {
        // Decrement the number of episodes for this group
            groups[file.recgroup]--;
            var group_count = groups[file.recgroup]
        // Change the groups dropdown menu on the fly
            if (group_count == 0) {
                hide_element('Group ' + file.recgroup);
            }
            else {
                var group_text;
                group_text = (group_count > 1) ? ' (' + group_count + ' episodes)' : '';
                set_text('Group ' + file.recgroup, file.recgroup + group_text);
            }
        }
    <?php } ?>
    // Change the recordings dropdown menu on the fly
        if (episode_count == 0) {
            hide_element('Title ' + file.title);
        }
        else {
            var count_text;
            count_text = (episode_count > 1) ? ' (' + episode_count + ' episodes)' : '';
            set_text('Title ' + file.title, file.title + count_text);
        }
    // Decrement the total number of shows and update the page
        programs_shown--;
        programcount--;
        set_text('programcount', programcount);
    // Decrease the total amount of time by the amount of the show
        totaltime -= file.length;
        set_text('totaltime', nice_length(totaltime, <?php
                                                   echo "'", addslashes(t('$1 hr')),   "', ",
                                                        "'", addslashes(t('$1 hrs')),  "', ",
                                                        "'", addslashes(t('$1 min')),  "', ",
                                                        "'", addslashes(t('$1 mins')), "'";
                                                   ?>));
    // Decrease the disk usage indicator by the amount of the show
        diskused -= file.size;
        set_text('diskused', nice_filesize(diskused));
    // Adjust the freespace shown
        set_text('diskfree', nice_filesize(<?php echo disk_size; ?> - diskused));
        ajax_remove_request();
    }

    function delete_failure(file, errstr) {
        alert("Can't delete " + file.title + ': ' + file.subtitle + ".\nHTTP Error:  " + errstr);
        ajax_remove_request();
    }

// -->
</script>

<script type="text/javascript">
<?php
    if (is_array($row_count)) {
        foreach ($row_count as $count)
            echo 'rowcount.push(['.escape($count)."]);\n";
    }

    if (is_array($row_section)) {
        foreach ($row_section as $section)
            echo 'rowsection.push(['.escape($section)."]);\n";
    }

    if (is_array($Program_Titles)) {
        foreach($Program_Titles as $title => $count)
            echo 'titles['.json_encode((string)$title, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).'] = '.(int)$count.";\n";
    }

    if (is_array($Groups)) {
        foreach($Groups as $recgroup => $count)
            echo 'groups['.json_encode((string)$recgroup, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT).'] = '.(int)$count.";\n";
    }
?>
</script>

<?php

    echo '<div style="padding-right: 75px; text-align: right; float: right; padding-top: 1em;">'
        .t('$1 programs, using $2 ($3) out of $4 ($5 free).',
           '<span id="programcount">'.t($Total_Programs).'</span>',
           '<span id="diskused">'.nice_filesize($Total_Used).'</span>',
           '<span id="totaltime">'.nice_length($Total_Time).'</span>',
           '<span id="disksize">'.nice_filesize(disk_size).'</span>',
           '<span id="diskfree">'.nice_filesize(disk_size - disk_used).'</span>'
          )
        .'</div>';

    echo '<div id="feed_buttons"><a href="', html_entities('rss'.($_SERVER['REQUEST_URI'] ?? '')), '"><img src="', skin_url, '/img/rss2.0.gif"></a></div>';

// Print the page footer
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';
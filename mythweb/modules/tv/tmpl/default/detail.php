<?php
/**
 * This displays details about a program, as well as provides recording
 * commands.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  TV
 *
 **/

// Set the desired page title
    $page_title = 'MythWeb - '.t('Program Detail').":  $schedule->title";

// Custom headers
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.skin_url.'/tv_schedule.css">';
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.skin_url.'/tv_detail.css">';

// Print the page header
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';

    if ($program && $program->filename) {
        $flv_w = setting('WebFLV_w');
        $flv_h = intVal($flv_w / $program->getAspect()) + 25;  // +25px for the playback controls
    }

/*
 * Print the page contents:
 * I really hate tables, but this layout just doesn't work right with pure-css,
 * considering that different languages and setups will all have varied widths
 * that make it too hard to lay out. In its defense, it *is* somewhat tabular.
/*/
?>

<script type="text/javascript">
<!--

// Keep track of the autoexpire flag
    var autoexpire = <?php echo ($program && $program->auto_expire) ? 1 : 0 ?>;

// Set the autoexpire flag
    function set_autoexpire() {
        fetch('<?php echo root_url ?>tv/detail/<?php echo $program->chanid, '/', $program->recstartts ?>', {
            method:  'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body:    'toggle_autoexpire=' + (1 - autoexpire)
        })
        .then(function (res) { return res.text(); })
        .then(function (text) {
            if (text == 'success') {
            // Update to the new value
                autoexpire = 1 - autoexpire;
            // Fix the images
                var img = document.getElementById('autoexpire');
                img.src = '<?php echo skin_url, '/img/flags/' ?>'
                          + (autoexpire
                             ? ''
                             : 'no_')
                          + 'autoexpire.png';
                if (autoexpire)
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

    function confirm_delete(forget_old) {
        if (confirm(<?php echo json_encode(t('Are you sure you want to delete the following show?')
                                            ."\n\n     "
                                            .($program->title ?? '')
                                            .(($program && $program->subtitle)
                                              ? ': '.$program->subtitle
                                              : ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>)) {
            location.href = '<?php echo root_url ?>tv/recorded?delete=yes&chanid=<?php
                            echo $program->chanid ?? ''
                            ?>&starttime=<?php echo $program->recstartts ?? '' ?>&<?php echo csrf_query() ?>'
                            +(forget_old
                                ? '&forget_old=yes'
                                : '');
        }
    }

    function watchShow(host, chanid, starttime) {
        function dec(v) { return decodeURIComponent(String(v).replace(/\+/g, ' ')); }
        fetch('<?php echo root_url;?>remote/play_program_on_frontend', {
            method:      'POST',
            credentials: 'same-origin',
            headers:     { 'X-CSRF-Token': <?php echo json_encode((string)($_SESSION['csrf_token'] ?? ''), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                           'Content-Type': 'application/x-www-form-urlencoded' },
            body:        new URLSearchParams({ exit: 1, host: dec(host), chanid: dec(chanid), starttime: dec(starttime) })
        }).then(function(r) { return r.text(); }).then(function(text) {
            if (text.indexOf('err:') === 0)
                alert(text.substr(4));
        });
    }

    // Tries to find metadata for the current item
    // If found adds a "Home Page" link to the page
    function detailLookupMetadata() {
        var params = new URLSearchParams({
                                              'title'        : <?php echo json_encode((string)$schedule->title, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                              'subtitle'     : <?php echo json_encode((string)$schedule->subtitle, JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                              'inetref'      : <?php echo json_encode((string)($program ? $program->inetref : $schedule->inetref), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                              'season'       : <?php echo json_encode((string)($program ? $program->season : $schedule->season), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                              'episode'      : <?php echo json_encode((string)($program ? $program->episode : $schedule->episode), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>,
                                              'allowgeneric' : "true"
                                        });
        fetch('<?php echo root_url ?>tv/lookup_metadata?' + params.toString())
            .then(function (res) { return res.ok ? res.json() : null; })
            .then(function (data) {
                var list = data && data.VideoLookupList;
                if (list && list.VideoLookups)
                    updateHomePage(list.VideoLookups[0] || {});
            })
        // silently fail (no need to disrupt the page)
            .catch(function () {});
    }

    function makeLink(attrs, text) {
        var a = document.createElement('a');
        for (var key in attrs)
            a.setAttribute(key, attrs[key]);
        a.textContent = text;
        return a;
    }

    function updateHomePage(item) {
         var homePage = document.getElementById("home-page");
         var homeButton = document.getElementById("metadata-home-page-link");
         var traktPage = document.getElementById("trakt-page");
         var linksRow = document.querySelector(".x-links");
         var linksCell = linksRow ? linksRow.children[1] : null;

         // if this item doesn't have a home page link then
         // remove the existing link or ignore
         if (!item.HomePage || !/^https?:\/\//i.test(item.HomePage)) {
             homePage && homePage.remove();
             homeButton && homeButton.remove();
             traktPage && traktPage.remove();
             return;
         }
         var idMatch = item.HomePage.match(/.*&id=(\d+)/);
         var episodeID = idMatch ? idMatch[1] : '';
         var traktHREF = "http://trakt.tv/search/tvdb/" + episodeID + "?id_type=episode"

         // update the link or create it if this item does have a trakt page
         if (traktPage) {
              traktPage.href = traktHREF;
         } else if (linksCell) {
              linksCell.prepend(makeLink({href: traktHREF, target: "mythtwebtrakt", id: "trakt-page"},
                                         String(item.Title || '') + " " + "<?php echo t("Trakt.tv Home Page") ?>"));
         }

         // update the link or create it if this item does have a home page
         if (homePage) {
              homePage.href = item.HomePage;
         } else if (linksCell) {
              linksCell.prepend(makeLink({href: item.HomePage, target: "_new", id: "home-page"},
                                         String(item.Title || '') + " " + "<?php echo t("Metadata Home Page") ?>"));
         }

         if (homeButton) {
              homeButton.href = item.HomePage;
         }  else {
              var mhp = document.getElementById("metadata-home-page");
              mhp && mhp.appendChild(makeLink({id: "metadata-home-page-link", href: item.HomePage, target: "_new"},
                                              "<?php echo t("Metadata Home Page")?>"));
         }


    }


    // hook to look up data once the page has started
    detailLookupMetadata();
// -->
</script>

    <div id="content">
        <div id="contentBlock">
        <div id="div-x-info">
        <table id="x-info" width="100%" border="0" cellspacing="0" cellpadding="0">
        <tr>
<?php   if ($channel) { ?>
            <td class="x-channel">
                <a href="<?php echo root_url ?>tv/channel/<?php echo $channel->chanid, '/', $program->starttime ?>"
                        title="<?php
                            echo t('Details for: $1',
                                   html_entities($channel->name))
                        ?>">
<?php       if (isset($_SESSION["show_channel_icons"]) && $_SESSION["show_channel_icons"] == true && !empty($channel->icon)) { ?>
                    <img src="<?php echo html_entities($channel->icon) ?>">
<?php       } ?>
                <br>
                    <?php echo html_entities(!empty($_SESSION["prefer_channum"]) ? $channel->callsign : $channel->channum), "\n" ?>
                </a>
            </td>
<?php   } ?>
            <td id="x-title"<?php
                    if (!$channel)
                        echo ' colspan="2"';
                    if ($program && $program->css_class)
                        echo ' class="', $program->css_class, '"';
                    ?>>
                <a href="<?php echo root_url ?>tv/search/<?php echo str_replace('%2F', '/', rawurlencode('^'.$schedule->title.'$')) ?>?field=title"><?php
                    echo html_entities($schedule->title);
                    if ($schedule->subtitle)
                        echo ':<br>', html_entities($schedule->subtitle);
                    ?></a>
                <div id="x-time"><?php
                echo date('D, M j', $schedule->starttime);
                echo ', '
                    .t('$1 to $2', isset($_SESSION['time_format2']) ? date($_SESSION['time_format2'], $schedule->starttime) : date('H:i', $schedule->starttime),
                                   isset($_SESSION['time_format2']) ? date($_SESSION['time_format2'], $schedule->endtime) : date('H:i', $schedule->endtime));
                if ($program)
                    echo ' ('.tn('$1 min', '$1 mins', intval($program->length/60)).')';
                echo "<br>\n";
                ?></div>
                </td>
        </tr><?php
        if (!empty($schedule->fancy_description)) {
        ?><tr>
            <td id="x-description" colspan="2">
                <?php echo nl2br(html_entities($schedule->fancy_description)) ?>
            </td>
        </tr><?php
        }
        if ($program) {
        ?><tr id="x-progflags">
            <td colspan="2">
			
			<?php
        // Auto expire is interactive for recordings
            if ($program->filename && user_allowed('allowDelete')) {
                echo '<a onclick="set_autoexpire()">',
                     '<img id="autoexpire" src="', skin_url, '/img/flags/';
                if ($program->auto_expire)
                    echo 'autoexpire.png" title="', t('Click to disable Auto Expire'), '"';
                else
                    echo 'no_autoexpire.png" title="', t('Click to enable Auto Expire'), '"';
                echo '></a>';
            }
            elseif ($program->auto_expire) {
                echo '<img src="', skin_url, '/img/flags/autoexpire.png" title="', t('Auto Expire'), '">';
            }
        // The rest of the flags are just for display
            if ($program->closecaptioned)
                echo '<img src="'.skin_url.'/img/flags/cc.png" title="'.t('Closed Captioning').'">';
            if ($program->stereo)
                echo '<img src="'.skin_url.'/img/flags/stereo.png" title="'.t('Stereo').'">';
            if ($program->hdtv)
                echo '<img src="'.skin_url.'/img/flags/hd.png" title="'.t('HD').'">';
            if ($program->has_commflag)
                echo '<img src="'.skin_url.'/img/flags/commflagged.png" title="'.t('Commercials Flagged').'">';
            if ($program->has_cutlist)
                echo '<img src="'.skin_url.'/img/flags/cutlist.png" title="'.t('Has Cutlist').'">';
            if ($program->bookmark)
                echo '<img src="'.skin_url.'/img/flags/bookmark.png" title="'.t('has Bookmark').'">';
            if ($program->is_watched)
                echo '<img src="'.skin_url.'/img/flags/watched.png" title="'.t('Watched').'">';

            // Report transcoded status for recordings
            if ($program->filename) {
                if ($program->is_transcoded)
                    echo '<img src="'.skin_url.'/img/flags/transcoded.png" title="'.t('Transcoded').'">';
            }
            ?>
			</td>
        </tr><?php
            if (strlen($program->category)) {
        ?><tr class="x-extras">
            <th><?php echo t('Category') ?>:</th>
            <td><?php echo html_entities($program->category) ?></td>
        </tr><?php
            }
            if (strlen($program->category_type)) {
        ?><tr class="x-extras">
            <th><?php echo t('Type') ?>:</th>
            <td><?php echo html_entities($program->category_type);
                          if ($program->seriesid)
                              echo ' (', html_entities($program->seriesid), ')' ?></td>
        </tr><?php
            }
            if (strlen($program->syndicatedepisodenumber) > 0) {
        ?><tr class="x-extras">
            <th><?php echo t('Episode Number') ?>:</th>
            <td><?php echo html_entities($program->syndicatedepisodenumber) ?></td>
        </tr><?php
            }
            if (strlen($program->inetref) > 0) {
        ?><tr class="x-extras">
            <th><?php echo t('Internet Reference #') ?>:</th>
            <td><?php echo html_entities($program->inetref) ?> <span class="commands" id="metadata-home-page"></span></td>
        </tr><?php
            }
            if ($program->season > 0) {
        ?><tr class="x-extras">
            <th><?php echo t('Season') ?>:</th>
            <td><?php echo (int)$program->season ?></td>
        </tr><?php
            }
            if ($program->episode > 0) {
        ?><tr class="x-extras">
            <th><?php echo t('Episode') ?>:</th>
            <td><?php echo (int)$program->episode ?></td>
        </tr><?php
            }
            if (strlen($program->airdate)) {
        ?><tr class="x-extras">
            <th><?php echo t('Original Airdate') ?>:</th>
            <td><?php echo html_entities($program->airdate) ?></td>
        </tr><?php
            }
            if (strlen($program->programid) > 0) {
        ?><tr class="x-extras">
            <th><?php echo t('Program ID') ?>:</th>
            <td><?php echo html_entities($program->programid) ?></td>
        </tr><?php
            }
            if ($program->get_credits('host', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Hosted by') ?>:</th>
            <td><?php echo $program->get_credits('host', TRUE) ?></td>
        </tr><?php
            }
            if ($program->get_credits('presenter', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Presented by') ?>:</th>
            <td><?php echo $program->get_credits('presenter', TRUE) ?></td>
        </tr><?php
            }
            if ($program->get_credits('actor', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Cast') ?>:</th>
            <td><?php echo $program->get_credits('actor', TRUE) ?></td>
        </tr><?php
            }
            if ($program->get_credits('guest_star', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Guest Starring') ?>:</th>
            <td><?php echo $program->get_credits('guest_star', TRUE) ?></td>
        </tr><?php
            }
            if ($program->get_credits('director', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Directed by') ?>:</th>
            <td><?php echo $program->get_credits('director', TRUE) ?></td>
        </tr><?php
            }
            if ($program->get_credits('producer', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Produced by') ?>:</th>
            <td><?php echo $program->get_credits('producer', TRUE) ?></td>
        </tr><?php
            }
            if ($program->get_credits('executive_producer', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Exec. Producer') ?>:</th>
            <td><?php echo $program->get_credits('executive_producer', TRUE) ?></td>
        </tr><?php
            }
            if ($program->get_credits('writer', TRUE)) {
        ?><tr class="x-extras">
            <th><?php echo t('Written by') ?>:</th>
            <td><?php echo $program->get_credits('writer', TRUE) ?></td>
        </tr><?php
            }
            if (strlen($program->starstring) > 0) {
        ?><tr class="x-extras">
            <th><?php echo t('Guide rating') ?>:</th>
            <td><?php echo $program->starstring ?></td>
        </tr><?php
            }
        ?><tr class="x-extras">
            <th><?php echo t('Length') ?>:</th>
            <td><?php echo nice_length($program->length) ?></td>
        </tr><?php
            if ($program->filename) {
        ?><tr class="x-extras">
            <th><?php echo t('File Size') ?>:</th>
            <td><?php echo nice_filesize($program->filesize) ?></td>
        </tr><?php
            }
            if ($program->inputname) {
        ?><tr class="x-extras">
            <th><?php echo t('Input Name') ?>:</th>
            <td><?php echo html_entities($program->inputname) ?></td>
        </tr><?php
            }
            if (strlen($program->recgroup)) {
        ?><tr class="x-extras">
            <th><?php echo t('Recording Group') ?>:</th>
            <td><?php echo html_entities($program->recgroup) ?></td>
        </tr><?php
            }
            if (strlen($program->playgroup)) {
        ?><tr class="x-extras">
            <th><?php echo t('Playback Group') ?>:</th>
            <td><?php echo html_entities($program->playgroup) ?></td>
        </tr><?php
            }
        }
    // Can we perform an accurate duplicate check?
        $can_dupcheck = $program && preg_match('/\S/', $program->title)
                        && preg_match('/\S/', $program->programid.$program->subtitle.$program->description);
        if (!empty($program->recstatus) || $can_dupcheck) {
        ?><tr id="x-status">
            <th><?php echo t('MythTV Status') ?>:</th>
            <td><?php
                if (!empty($program->recstatus)) {
                    echo $GLOBALS['RecStatus_Reasons'][$program->recstatus], '<br>';
                    if ($can_dupcheck && in_array($program->recstatus, array('Recorded', 'NeverRecord', 'PreviousRecording'))) {
                        echo '<a href="'.root_url.'tv/detail/'.$program->chanid
                            .'/'.$program->starttime.'?forget_old=yes&amp;'.csrf_query().'"'
                            .'title="'.html_entities(t('info:forget old')).'">'
                            .t('Forget Old').'</a>';
                    }
                }
                if ($can_dupcheck && !in_array($program->recstatus, array('Recorded', 'NeverRecord'))) {
                    echo '<a href="'.root_url.'tv/detail/'.$program->chanid
                        .'/'.$program->starttime.'?never_record=yes&amp;'.csrf_query().'"'
                        .'title="'.html_entities(t('info:never record')).'">'
                        .t('Never Record').'</a>';
                }
                if ($program->filename && $program->can_delete && user_allowed('allowDelete')) {
                    echo '<a onclick="javascript:confirm_delete(false)"',
                         ' title="',html_entities(t('Delete $1',
                                                    $program->title
                                                    .(!empty($show->subtitle)
                                                        ? ': '.$show->subtitle
                                                        : '')
                                                 )).'">',
                         t('Delete'), '</a>',
                         '<a onclick="javascript:confirm_delete(true)"',
                         ' title="',html_entities(t('Delete and rerecord $1',
                                                    $program->title
                                                    .(!empty($show->subtitle)
                                                        ? ': '.$show->subtitle
                                                        : '')
                                                 )).'">',
                         t('Delete + Rerecord'), '</a>';
                }
                ?></td>
        </tr><?php
        }
        if (is_array($conflicting_shows) && count($conflicting_shows)) {
        ?><tr id="x-conflicts">
            <th><?php echo t('Possible conflicts') ?>:<br><br>
        <div style="text-align: left;">
                <?php echo t('Filters'); ?><br>
            <form id="change_display" name="change_display" action="<?php echo root_url; ?>tv/detail<?php if (!empty($_GET['recordid']))
                             echo '?recordid='.urlencode($_GET['recordid']);
                      else
                         echo '/'.urlencode($_GET['chanid'] ?? '').'/'.urlencode($_GET['starttime'] ?? '') ?>" method="post">
            <input type="hidden" name="change_display" value="1">

                <label for="CurrentRecording"><input type="checkbox" id="CurrentRecording" name="CurrentRecording" onclick="document.getElementById('change_display').submit()" <?php if (!empty($_SESSION['recording_details']['show_CurrentRecording'])) echo "CHECKED"; ?>> <?php echo t('Current Recording'); ?></label><br>

                <label for="EarlierShowing"><input type="checkbox" id="EarlierShowing" name="EarlierShowing" onclick="document.getElementById('change_display').submit()" <?php if (!empty($_SESSION['recording_details']['show_EarlierShowing'])) echo "CHECKED"; ?>> <?php echo t('Earlier Showing'); ?></label><br>

                <label for="PreviousRecording"><input type="checkbox" id="PreviousRecording" name="PreviousRecording" onclick="document.getElementById('change_display').submit()" <?php if (!empty($_SESSION['recording_details']['show_PreviousRecording'])) echo "CHECKED"; ?>> <?php echo t('Previous Recording'); ?></label><br>

                <label for="WillRecord"><input type="checkbox" id="WillRecord" name="WillRecord" onclick="document.getElementById('change_display').submit()" <?php if (!empty($_SESSION['recording_details']['show_WillRecord'])) echo "CHECKED"; ?>> <?php echo t('Will Record'); ?></label><br>

                <label for="Conflict"><input type="checkbox" id="Conflict" name="Conflict" onclick="document.getElementById('change_display').submit()" <?php if (!empty($_SESSION['recording_details']['show_Conflict'])) echo "CHECKED"; ?>> <?php echo t('Conflicts'); ?></label><br>
                </div>
        </form>
        </th>
            <td><?php
        // A program id counter for popup info
            $program_id_counter = 0;
            foreach ($conflicting_shows as $show) {
                if (!isset($_SESSION['recording_details']['show_'.$show->recstatus]))
                    continue;
                $program_id_counter++;
            // Print the link to edit this scheduled recording
                echo '<a class="', $show->css_class,
                     '" title="', html_entities(t('$1 to $2',
                                                  isset($_SESSION['time_format2']) ? date($_SESSION['time_format2'], $show->starttime) : date('H:i', $show->starttime),
                                                  isset($_SESSION['time_format2']) ? date($_SESSION['time_format2'], $show->endtime) : date('H:i', $show->endtime))
                                                .', '.(!empty($_SESSION["prefer_channum"]) ? $show->channel->channum : $show->channel->callsign)
                                                .' - '.$show->channel->name).'"';
                if (!empty($_SESSION["show_popup_info"]))
                    echo show_popup("program_$program_id_counter", $show->details_list(), NULL, 'popup');
                echo ' href="'.root_url.'tv/detail/'.$show->chanid.'/'.$show->starttime.'">'
                    .html_entities($show->title)
                    .(preg_match('/\\w/', (string)$show->subtitle) ? ':  '.html_entities($show->subtitle) : '')
                    .'</a>';
            }
            ?></td>
        </tr><?php
        }
        ?><tr class="x-links">
            <th><?php echo t('More') ?>:</th>
            <td>
<?php           if ($schedule->title) { ?>
                <a href="http://www.themoviedb.org/search/movie?query=<?php echo urlencode($schedule->title) ?>"><?php echo t('Search $1', 'themoviedb') ?></a>
                <a href="http://www.imdb.com/search/title?title=<?php echo urlencode($schedule->title) ?>"><?php echo t('Search $1', 'IMDB') ?></a>
                <a href="http://www.thetvdb.com/?string=<?php echo urlencode($schedule->title) ?>&searchseriesid=&tab=listseries&function=Search"><?php echo t('Search $1', 'TheTVDB') ?></a>
                <a href="http://www.tv.com/search.php?type=11&stype=all&qs=<?php echo urlencode($schedule->title) ?>"><?php echo t('Search $1', 'TV.com') ?></a>
                <a href="http://www.google.com/search?q=<?php echo urlencode($schedule->title) ?>"><?php echo t('Search $1', 'Google') ?></a>
                <a href="<?php echo root_url ?>tv/search/<?php echo str_replace('%2F', '/', rawurlencode('^'.$schedule->title.'$')) ?>?field=title"><?php
                    if (!empty($_GET['recordid']))
                        echo t('Find showings of this program');
                    else
                        echo t('Find other showings of this program');
                ?></a>
<?php           }
                if (!empty($_GET['recordid'])) {
                    echo '<a href="',  root_url, 'tv/schedules">',
                         t('Back to the recording schedules'),
                         '</a>';
                    echo '<a href="', root_url, 'tv/list?time=', $_SESSION['list_time'] ?? time(), '">',
                         t('Back to the program listing'),
                         '</a>';
                }
                else {
                    if ($program && $program->endtime > time()) {
                        echo '<a href="', root_url, 'tv/list?time=', $program->starttime, '">',
                             t('What else is on at this time?'),
                             '</a>';
                    }
                    if ($program && $program->filename) {
                        echo '<a href="', root_url, 'tv/recorded">',
                             t('Back to the recorded programs'),
                             '</a>';
                    }
                    else {
                        $epg_time = filter_input(INPUT_GET, 'epg_time', FILTER_VALIDATE_INT);
                        $listing_time = ($epg_time !== false && $epg_time > 0) ? $epg_time : ($_SESSION['list_time'] ?? time());

                        echo '<a href="', root_url, 'tv/list?time=', $listing_time, '">',
                             t('Back to the program listing'),
                             '</a>';
                    }
                } ?>
                </td>
        </tr>
        </table>
    </div>

<?php if (!$program || !$program->filename || ($program->filename && $program->recendts > time())) { ?>
    <div id="schedule">
        <form name="program_detail" method="post" action="<?php echo root_url ?>tv/detail<?php
            if (!empty($_GET['recordid']))
                echo '?recordid='.urlencode($_GET['recordid']);
            else
                echo '/'.urlencode($_GET['chanid'] ?? '').'/'.urlencode($_GET['starttime'] ?? '')
            ?>">

<?php   if (!$schedule || ($schedule->type != rectype_override && $schedule->type != rectype_dontrec)) { ?>
        <div class="x-options">
            <h3><?php echo t('Schedule Options') ?>:</h3>
<?php
            if ($program && $schedule) {
                echo '(<a href="'.root_url.'tv/';
            // Link to different places for different kinds of schedules
                if ($schedule->search) {
                    echo 'schedules/',
                         ($schedule->search == searchtype_manual) ? 'manual'
                                                                  : 'custom',
                         '/', $schedule->recordid;
                }
                else
                    echo 'detail?recordid='.$schedule->recordid;
                echo '">'.t('View').'</a>)';
            }
?>
            <ul>
                <li><input type="radio" class="radio" name="record" value="0" id="record_never"<?php
                        if (!$schedule->recordid || $schedule->search) echo ' CHECKED' ?> />
                    <label for="record_never"><?php
                        if ($schedule->search) {
                            echo t('Schedule via $1.',
                                   '<a href='.root_url.'tv/schedules/'
                                   .($schedule->search == searchtype_manual
                                        ? 'manual'
                                        : 'custom'
                                    )
                                   .'/'.$schedule->recordid.'>'
                                   .html_entities($schedule->search_title).'</a>');
                        }
                        elseif ($schedule->recordid)
                            echo t('Cancel this schedule.');
                        else
                            echo t('Don\'t record this program.');
                        ?></label></li>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_once ?>" id="record_once"<?php
                        echo $schedule->type == rectype_once ? ' CHECKED' : '' ?> />
                    <label for="record_once"><?php echo t('rectype-long: once') ?></label></li>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_findone ?>" id="record_findone"<?php
                        echo $schedule->type == rectype_findone ? ' CHECKED' : '' ?> />
                    <label for="record_findone"><?php echo t('rectype-long: findone') ?></label></li>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_always ?>" id="record_always"<?php
                        echo $schedule->type == rectype_always ? ' CHECKED' : '' ?> />
                    <label for="record_always"><?php echo t('rectype-long: always') ?></label></li>
            </ul>
        </div>
<?php
        }
        if ($schedule && $schedule->type != rectype_once && ($schedule->search || $schedule->type)) {
?>
        <div class="x-options">
            <h3><?php echo t('Schedule Override') ?>:</h3>
            <ul>
<?php       if ($schedule->type == rectype_override || $schedule->type == rectype_dontrec) { ?>
                <li><input type="radio" class="radio" name="record" value="0" id="schedule_default"<?php
                        if ($schedule->type != rectype_override && $schedule->type != rectype_dontrec) echo ' CHECKED' ?> />
                    <label for="schedule_default"><?php
                        echo t('Schedule normally.') ?></label></li>
<?php       } ?>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_override ?>" id="record_override"<?php
                        if ($schedule->type == rectype_override) echo ' CHECKED' ?> />
                    <label for="record_override"><?php
                        echo t('rectype-long: override') ?></label></li>
                <li><input type="radio" class="radio" name="record" value="<?php echo rectype_dontrec ?>" id="record_dontrec"<?php
                        if ($schedule->type == rectype_dontrec) echo ' CHECKED' ?> />
                    <label for="record_dontrec"><?php
                        echo t('rectype-long: dontrec') ?></label></li>

            </ul>
        </div>
<?php      } ?>

        <div class="x-options">
<?php    require_once tmpl_dir.'_advanced_options.php' ?>
        </div>

        <div id="x-schedule_submit">
            <input type="submit" class="submit" name="save" value="<?php echo t('Update Recording Settings') ?>">
        </div>

        </form>

    </div>

<?php
    }
    if ($program && $program->filename) {
?>

        <div id="x-downloads">

            <div class="x-pixmap">
 <?php   if (setting('WebFLV_on')) { ?>
          <!--Embed HTML5 video-->
            <div id="x-video-box" class="x-stopped">
            <span class="x-video-frame">
            <video id="x-video" preload="none" style="max-width: 100%; height: auto; cursor: pointer;" poster="<?php echo $program->thumb_url($flv_w,0) ?>">
                <source src="<?php echo video_url($program, 'webm'); ?>" type="video/webm" />
            </video>
            <span class="x-video-icon">&#9654;</span>
            </span>
            <style type="text/css">
                #x-video-box .x-video-frame { position: relative; display: inline-block; line-height: 0; }
                #x-video-box .x-video-icon { position: absolute; left: 50%; top: 50%; width: 80px; height: 80px; margin: -40px 0 0 -40px; border-radius: 50%; background: rgba(0, 0, 0, .6); color: #fff; font-size: 36px; line-height: 80px; text-align: center; cursor: pointer; }
                #x-video-box .x-video-icon.x-hidden { display: none; }
                #x-video-box:fullscreen { position: relative; background: #000; }
                #x-video-box:fullscreen .x-video-frame { position: absolute; top: 0; right: 0; bottom: 0; left: 0; display: block; }
                #x-video-box:fullscreen video { width: 100% !important; height: 100% !important; max-width: none !important; object-fit: contain; }
                #x-video-box:fullscreen #x-video-seek { position: absolute; left: 0; right: 0; bottom: 0; z-index: 10; margin: 0; padding: 2em 1.5em 1em; background: linear-gradient(transparent, rgba(0, 0, 0, .8)); transition: opacity .3s; }
                #x-video-box:fullscreen #x-video-seek, #x-video-box:fullscreen #x-video-seek a { color: #fff !important; }
                #x-video-box.x-idle:fullscreen #x-video-seek { opacity: 0; pointer-events: none; }
                #x-video-box.x-idle:fullscreen { cursor: none; }
                #x-video-box.x-idle:fullscreen video { cursor: none !important; }
                #x-video-box.x-stopped #x-video-seek { display: none; }
                #x-video-seek { display: flex; align-items: center; gap: .5em; }
                #x-video-seek .x-video-bar { position: relative; flex: 1; height: 8px; background: var(--border-dark, #444); border-radius: 4px; min-width: 100px; }
                #x-video-seek .x-video-bar div { position: absolute; top: 0; bottom: 0; left: 0; border-radius: 4px; }
                #x-video-seek .x-video-buffered { background: var(--text-secondary, #888); opacity: .5; }
                #x-video-seek .x-video-played { background: var(--accent-green, #6a6); }
                #x-video-seek input { position: absolute; left: 0; top: -6px; width: 100%; height: 20px; margin: 0; opacity: 0; cursor: pointer; }
            </style>
            <div id="x-video-seek" class="commands" data-length="<?php echo (int)$program->length ?>">
                <a href="#" data-action="play">&#9654;</a>
                <a href="#" data-skip="-10">-10s</a>
                <a href="#" data-skip="30">+30s</a>
                <a href="#" data-skip="120">+2m</a>
                <span class="x-video-bar">
                    <div class="x-video-buffered"></div>
                    <div class="x-video-played"></div>
                    <input type="range" min="0" max="<?php echo (int)$program->length ?>" value="0" step="1">
                </span>
                <span class="x-video-time">0:00</span>
                <a href="#" data-action="full">&#x26F6;</a>
            </div>
            </div>
            <script type="text/javascript">
            // The transcoded stream has no known length, so seeking outside the buffer restarts it at the chosen time
            (function () {
                var video    = document.getElementById('x-video');
                var bar      = document.getElementById('x-video-seek');
                var range    = bar.querySelector('input');
                var label    = bar.querySelector('.x-video-time');
                var buffered = bar.querySelector('.x-video-buffered');
                var played   = bar.querySelector('.x-video-played');
                var button   = bar.querySelector('[data-action="play"]');
                var box      = document.getElementById('x-video-box');
                var icon     = box.querySelector('.x-video-icon');
                var length   = parseInt(bar.getAttribute('data-length'), 10) || 0;
                var base     = video.querySelector('source').getAttribute('src');
                var offset   = 0;
                var dragging = false;

                function format(s) {
                    s = Math.max(0, Math.floor(s));
                    var h = Math.floor(s / 3600), m = Math.floor(s / 60) % 60;
                    s = s % 60;
                    return (h ? h + ':' + (m < 10 ? '0' : '') : '') + m + ':' + (s < 10 ? '0' : '') + s;
                }
                function now() {
                    return offset + (video.currentTime || 0);
                }
                // End of the buffered range that contains the current position
                function bufferEnd() {
                    var b = video.buffered, t = video.currentTime;
                    for (var i = 0; i < b.length; i++) {
                        if (b.start(i) <= t + 1 && t <= b.end(i)) {
                            return b.end(i);
                        }
                    }
                    return t;
                }
                function inBuffer(t) {
                    var b = video.buffered;
                    for (var i = 0; i < b.length; i++) {
                        if (b.start(i) <= t + 0.5 && t < b.end(i) - 1) {
                            return true;
                        }
                    }
                    return false;
                }
                function seek(to) {
                    to = Math.max(0, Math.min(length ? length - 5 : to, Math.floor(to)));
                    if (video.currentSrc && inBuffer(to - offset)) {
                        video.currentTime = to - offset;
                    }
                    else {
                        offset = to;
                        video.src = base + (offset ? '?t=' + offset : '');
                    }
                    video.play().catch(function () {});
                    show();
                }
                function pct(t) {
                    return length ? Math.min(100, Math.max(0, t / length * 100)) + '%' : '0';
                }
                function show() {
                    var t = dragging ? parseInt(range.value, 10) : now();
                    label.textContent = format(t) + (length ? ' / ' + format(length) : '');
                    played.style.width = pct(t);
                    buffered.style.left  = pct(offset);
                    buffered.style.width = video.currentSrc ? pct(bufferEnd()) : '0';
                    if (!dragging) {
                        range.value = Math.floor(t);
                    }
                    button.innerHTML = video.paused ? '&#9654;' : '&#10074;&#10074;';
                    // Play icon before starting, pause icon while paused, nothing while playing
                    icon.innerHTML = video.currentSrc ? '&#10074;&#10074;' : '&#9654;';
                    icon.className = 'x-video-icon' + (video.paused ? '' : ' x-hidden');
                    // Only the play icon shows until the video is started
                    box.classList.toggle('x-stopped', !video.currentSrc);
                }
                function toggle() {
                    if (!video.currentSrc) {
                        seek(0);
                    }
                    else if (video.paused) {
                        video.play().catch(function () {});
                    }
                    else {
                        video.pause();
                    }
                }

                bar.addEventListener('click', function (e) {
                    var skip = e.target.getAttribute('data-skip');
                    var action = e.target.getAttribute('data-action');
                    if (skip) {
                        e.preventDefault();
                        seek(now() + parseInt(skip, 10));
                    }
                    else if (action === 'play') {
                        e.preventDefault();
                        toggle();
                    }
                    else if (action === 'full') {
                        e.preventDefault();
                        // Full screen the video with this bar, so the browser's own controls are not used
                        if (document.fullscreenElement) {
                            document.exitFullscreen();
                        }
                        else {
                            (box.requestFullscreen || box.webkitRequestFullscreen || function () {}).call(box);
                        }
                    }
                });
                video.addEventListener('click', toggle);
                icon.addEventListener('click', toggle);

                // In full screen, hide the controls while playing until the mouse moves
                var idle = null;
                function wake() {
                    box.classList.remove('x-idle');
                    clearTimeout(idle);
                    idle = setTimeout(function () {
                        if (!video.paused) {
                            box.classList.add('x-idle');
                        }
                    }, 3000);
                }
                box.addEventListener('mousemove', wake);
                video.addEventListener('pause', wake);
                video.addEventListener('play', wake);
                document.addEventListener('fullscreenchange', wake);
                range.addEventListener('input', function () {
                    dragging = true;
                    show();
                });
                range.addEventListener('change', function () {
                    dragging = false;
                    seek(parseInt(range.value, 10));
                });
                ['timeupdate', 'progress', 'play', 'pause'].forEach(function (name) {
                    video.addEventListener(name, show);
                });
                show();
            })();
            </script>
<?php   } else { ?>
                <a href="<?php echo $program->url ?>" title="<?php echo t('Direct Download') ?>"
                    ><img src="<?php echo $program->thumb_url($flv_w,0) ?>" style="max-width: 100%; height: auto;"></a>
<?php   } ?>
            </div>
            <div class="x-links">
                <a href="<?php echo video_url($program, 'asx') ?>" title="<?php echo t('ASX Stream') ?>"
                    ><img src="<?php echo skin_url ?>/img/play_sm.png">
                    <?php echo t('ASX Stream') ?></a>
                <a href="<?php echo $program->url ?>" title="<?php echo t('Direct Download') ?>"
                    ><img src="<?php echo skin_url ?>/img/video_sm.png">
                    <?php echo t('Direct Download') ?></a>
            </div>
            <div class="x-jobs">
<?php
        if (!empty($program->jobs_possible) && is_array($program->jobs_possible) && count($program->jobs_possible)) {
            echo t('Queue a job'), ':',
                 '            <ul class="x-queue">';
            foreach ($program->jobs_possible as $id => $job) {
                echo '                <li>',
                     '<a href="',
                     root_url, 'tv/detail/', $program->chanid, '/', $program->recstartts,
                     '?job=', (int)$id, '&amp;', csrf_query(),
                     '">', $job, "</a></li>";
            }
            echo '            </ul>';
        }
        if (isset($program->jobs['queue']) && is_array($program->jobs['queue']) && count($program->jobs['queue'])) {
            echo t('Queued jobs'), ':',
                 '            <ul class="-queued">';
            foreach ($program->jobs['queue'] as $job) {
                echo '                <li>',
                     $Jobs[$job['type']],
                     ' (', $Job_Status[$job['status']],
                     ':  ', date($_SESSION['date_listing_key2'] ?? 'Y-m-d H:i', $job['statustime']),
                     ')<br>',
                     html_entities($job['comment']),
                     '</li>';
            }
            echo '            </ul>';
        }
        if (isset($program->jobs['done']) && is_array($program->jobs['done']) && count($program->jobs['done'])) {
            echo t('Recently completed jobs'), ':',
                 '            <ul class="-done">';
            foreach ($program->jobs['done'] as $job) {
                echo '                <li>',
                     $Jobs[$job['type']],
                     ' (', $Job_Status[$job['status']],
                     ':  ', date($_SESSION['date_listing_key2'] ?? 'Y-m-d H:i', $job['statustime']),
                     ')<br>',
                     html_entities($job['comment']),
                     '</li>';
            }
            echo '            </ul>';
        }
?>
            </div>

        <?php
            flush();
            $frontends = null;
            if (user_allowed('allowRemote')) {
                require_once 'modules/remote/classes/RemoteFrontend.php';
                $frontends = RemoteFrontend::findFrontends();
            }
            if (is_array($frontends)) {
                echo '<div class="x-frontends">'.t('Play Recording on Frontend').':<ul>';
                    foreach ($frontends as $frontend)
                        echo '<li><a onclick="watchShow(\''.urlencode($frontend->getHost()).'\', \''.urlencode($program->chanid).'\', \''.urlencode($program->recstartts).'\');">'.html_entities($frontend->getHost()).'</a><br>';
                echo '</ul></div>';
            }
        ?>

        </div>

<?php
    }
?>
    </div>
    </div>
<?php if ($program->recstatus != 'Recorded' and $program->recstatus != 'Recording') { ?>
<div id="content">
	<table id="x-info" width="100%" border="0" cellspacing="0" cellpadding="0">
		<tr>
			<td><h3 style="padding-left: 10px;"><?php echo t('Alternative Screenings:') ?></h3></td>
		</tr>
		<tr>
			<td>
				<table width="100%" border="0" cellpadding="4" cellspacing="2" class="list small">
					<tbody>
						<tr class="menu">
							<th style="text-align: left;"><?php echo t('Subtitle') ?></th>
							<th style="text-align: left;"><?php echo t('Channel') ?></th>
							<th style="text-align: left;"><?php echo t('Date') ?></th>
							<th style="text-align: left;"><?php echo t('Time') ?></th>
						</tr>
						<?php if (empty($alt_screenings)): ?>
							<tr>
								<td colspan="5" style="text-align: left;">
									<em><?php echo t('No alternative screenings.') ?></em>
								</td>
							</tr>
						<?php else: ?>
							<?php $last_date = ''; ?>
							<?php foreach ($alt_screenings as $row): ?>
								<?php
									$local_ts = strtotime($row['starttime'] . ' +00:00');
									$detail_url = root_url . 'tv/detail/' . $row['chanid'] . '/' . $local_ts;

									$display_date = date('Y-m-d', $local_ts);

									$is_new_group = ($last_date !== '' && $last_date !== $display_date);
									$last_date = $display_date;
								?>
								<tr class="clickable-row <?php echo $is_new_group ? 'new-date-group' : ''; ?>" onclick="window.location='<?php echo $detail_url; ?>';">
									<td style="text-align: left;">
										<?php echo $row['subtitle']; ?>
									</td>
									<td style="text-align: left;">
										<?php echo html_entities($row['channel_name']); ?>
									</td>
									<td style="text-align: left;"><?php echo date('D j M', $local_ts); ?></td>
									<td style="text-align: left;"><?php echo preg_replace('/^0/', '&nbsp&nbsp', date('H:i', $local_ts)); ?></td>
								</tr>
							<?php endforeach; ?>
						<?php endif; ?>
					</tbody>
				</table>
			</td>
		</tr>
	</table>
</div>
	<?php
}

// Print the page footer
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';
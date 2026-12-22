<?php
/**
 * This file defines a theme class for the all recordings section.
 * It must define one method.   documentation will be added someday.
 *
 *
 * @package     MythWeb
 * @subpackage  TV
 *
 **/

// Set the desired page title
    $page_title = 'MythWeb - '.t('Recording Schedules');

// Custom headers
    $headers[] = '<link rel="stylesheet" type="text/css" href="'.skin_url.'/tv_schedules.css">';

// Print the page header
    require 'modules/_shared/tmpl/'.tmpl.'/header.php';

// No schedules defined?
    if (!is_array($the_schedules) || !count($the_schedules)) {
        echo '<div id="no_schedules">',
             t('No recording schedules have been defined.').
             '</div>';
        return;
    }

// Print the page contents
    $group_field = $_GET['sortby'] ?? '';
    if ($group_field == 'title' || !in_array($group_field, array('title', 'callsign', 'channum', 'type', 'profile', 'recgroup')))
        $group_field = '';
?>

<script type="text/javascript">
	document.addEventListener('DOMContentLoaded', function() {
		const rootUrl = '<?php echo defined('root_url') ? root_url : ''; ?>';

		if (window.mythTooltip) {
			window.mythTooltip.options.fetchData = function(element) {
				const recordId = element.getAttribute('data-recordid');

				if (!recordId) return null;

				const url = `${rootUrl}tv/get_schedule_details?recordid=${encodeURIComponent(recordId)}&ajax=true`;

				return fetch(url)
					.then(response => response.json())
					.then(data => data.info || '')
					.catch(err => {
						console.error('Error fetching schedule tooltip:', err);
						return '';
					});
			};
		}
	});
</script>

<table id="listings" border="0" cellpadding="4" cellspacing="2" class="list small" sortable="true">
<thead>
<tr class="menu">
    <?php if ($group_field != '') echo "<th class=\"list\">&nbsp;</th>\n"; ?>
    <th class="x-title"><?php      echo get_sort_link('title', t('Title' ));              ?></th>
    <th class="x-priority"><?php   echo get_sort_link('recpriority', t('Recording Priority' )); ?></th>
    <th class="x-channel"><?php    echo get_sort_link(!empty($_SESSION["prefer_channum"]) ? 'channum_with_type' : 'callsign_with_type', t('Channel' ));            ?></th>
    <th class="x-profile"><?php    echo get_sort_link('profile', t('Profile' ));            ?></th>
    <th class="x-transcoder"><?php echo get_sort_link('transcoder', t('Transcoder'));          ?></th>
    <th class="x-group"><?php      echo get_sort_link('recgroup', t('Recording Group'));     ?></th>
    <th class="x-type"><?php       echo get_sort_link('type', t('Type'));                ?></th>
    <th class="x-sgroup"><?php     echo get_sort_link('storagegroup', t('Storage Group'));       ?></th>
    <th class="x-startoffset"><?php echo get_sort_link('startoffset', t('Start Early'));        ?></th>
    <th class="x-endoffset"><?php  echo get_sort_link('endoffset', t('End Late'));            ?></th>
    <th class="x-lastrec"><?php    echo get_sort_link('last_record', t('Last Recorded'));       ?></th>
</tr>
</thead>
<?php
        $prev_group = '';
        $cur_group  = '';
        foreach ($the_schedules as $schedule) {
        // Ignore templates until full support can be added
            if ($schedule->type == rectype_template)
                continue;
        // Reset the command variable to a default URL
            $urlstr = 'recordid='.$schedule->recordid;

            $css_class = ($schedule->type == rectype_dontrec ? 'deactivated' : 'scheduled');
        // If this is an 'always on any channel' or 'find one' recording without the 'This Channel' filter, set the channel name to 'Any'
            if (($schedule->type == rectype_always || $schedule->type == rectype_findone) && !($schedule->filter & (1 << 10))) {
                $any_channel = true;
            } else {
                $any_channel = false;
            }

        // Print a dividing row if grouping changes
            if ($group_field == 'type')
                $cur_group = $schedule->texttype;
            elseif ($group_field == 'callsign')
                $cur_group = ($schedule->channel->callsign ? $schedule->channel->callsign.' - ' : '').$schedule->channel->name;
            elseif ($group_field == 'channum')
                $cur_group = ($schedule->channel->channum ? $schedule->channel->channum.' - ' : '').$schedule->channel->name;
            elseif ($group_field == 'profile')
                $cur_group = $schedule->profile;
            elseif ($group_field == 'recgroup')
                $cur_group = $schedule->recgroup;
            elseif ($group_field == 'storagegroup')
                $cur_group = $schedule->storagegroup;
        // "none"?
            $cur_group = $cur_group ?: t('None');

            $style_class = $schedule->css_class;
            if ($schedule->type == rectype_override)
                $style_class .= ' record_override_record';
            elseif ($schedule->type == rectype_dontrec)
                $style_class .= ' record_override_suppress';

            if ( $cur_group != $prev_group && $group_field != '' ) {
?><tr class="list_separator">
    <td colspan="6" class="list_separator"><?php echo html_entities($cur_group) ?></td>
</tr><?php
            }
        // Print the content
    ?><tr class="<?php echo $css_class ?>">
        <?php if ($group_field != '') echo "<td class=\"list\">&nbsp;</td>\n" ?>
    <td class="x-title <?php echo $style_class ?>"><?php
        // Window status text, for the mouseover
            $wstatus = "Details for $schedule->title";
		// Print a link to the program detail for this schedule
            echo '<a id="schedule-'.$schedule->recordid.'"';
            if (!empty($_SESSION["show_popup_info"])) {
                echo ' data-tooltip="true"';
                echo ' data-recordid="', html_entities($schedule->recordid), '"';
            }
            echo ' href="'.root_url.'tv/';
        // Link to different places for different kinds of schedules
            if ($schedule->search) {
                echo 'schedules/',
                     ($schedule->search == searchtype_manual) ? 'manual'
                                                              : 'custom',
                     '/', $schedule->recordid;
            }
            else
                echo 'detail?recordid='.$schedule->recordid;
        // Finish off the link
            echo '">'.html_entities($schedule->title);
            if (in_array($schedule->type, array(rectype_once, rectype_override, rectype_dontrec)) && preg_match('/\\w/', (string)$schedule->subtitle))
                echo ':  ', html_entities($schedule->subtitle);
            echo '</a>';
        ?></td>
    <td class="x-priority"><?php
            echo $schedule->recpriority
        ?></td>
    <td class="x-channel"><?php
            if ($any_channel) {
                echo '[ '.t('Any').' ]';
            } else {
                if (!empty($_SESSION["prefer_channum"])) {
                    if ($schedule->channel->channum)
                        echo html_entities($schedule->channel->channum).' - ';
                }
                else {
                    if ($schedule->channel->callsign)
                        echo html_entities($schedule->channel->callsign).' - ';
                }
                echo html_entities($schedule->channel->name);
            }
        ?></td>
    <td class="x-profile"><?php echo _or(html_entities($schedule->profile),  '&nbsp;') ?></td>
    <td class="x-transcoder"><?php
        global $Transcoders;
        echo _or(html_entities($Transcoders[$schedule->transcoder] ?? null),  '&nbsp;')
        ?></td>
    <td class="x-group"><?php echo _or(html_entities($schedule->recgroup), '&nbsp;') ?></td>
    <td class="x-type"><?php  echo html_entities($schedule->texttype) ?></td>
    <td class="x-sgroup"><?php echo _or(html_entities($schedule->storagegroup), '&nbsp;') ?></td>
    <td class="x-startoffset"><?php echo _or($schedule->startoffset, '&nbsp;') ?></td>
    <td class="x-endoffset"><?php echo _or($schedule->endoffset, '&nbsp;') ?></td>
    <td class="x-lastrec"><?php echo _or($schedule->last_record, '&nbsp;') ?></td>
</tr><?php
            $prev_group = $cur_group;
        }
?>

</table>

<style>
    #listings.wrap-heads th   { white-space: normal; }
    #listings.hide-priority   .x-priority,
    #listings.hide-transcoder .x-transcoder,
    #listings.hide-sgroup     .x-sgroup,
    #listings.hide-profile    .x-profile,
    #listings.hide-group      .x-group { display: none; }
</style>
<script type="text/javascript">
// When the table doesn't fit, let the headings wrap first, then hide the less
// important columns one at a time until it does
    (function () {
        var table = document.getElementById('listings');
        if (!table)
            return;
        var order = ['wrap-heads', 'hide-priority', 'hide-transcoder', 'hide-sgroup', 'hide-profile', 'hide-group'];
        var queued = false;

        function fit() {
            queued = false;
            order.forEach(function (c) { table.classList.remove(c); });
            var room = table.parentElement.clientWidth;
            for (var i = 0; i < order.length && table.offsetWidth > room; i++)
                table.classList.add(order[i]);
        }

        window.addEventListener('resize', function () {
            if (!queued) {
                queued = true;
                requestAnimationFrame(fit);
            }
        });
        fit();
    })();
</script>
<?php

// Print the page footer
    require 'modules/_shared/tmpl/'.tmpl.'/footer.php';
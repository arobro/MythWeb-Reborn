<?php
/**
 * Mythweb recording stats.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Stats
 *
 * UPDATE oldrecorded, program
 *    SET oldrecorded.endtime=FROM_UNIXTIME(UNIX_TIMESTAMP(oldrecorded.starttime)
 *                                          +(UNIX_TIMESTAMP(program.endtime)
 *                                            -UNIX_TIMESTAMP(program.starttime)))
 *  WHERE oldrecorded.title=program.title
 *        AND oldrecorded.recstatus = -3
 *        AND oldrecorded.endtime <= oldrecorded.starttime
 *        AND program.endtime > program.starttime;
 *
 **/
// Allowed time spans, in seconds
    $spans = array('day'   => 24*60*60,
                   'week'  => 7*24*60*60,
                   'month' => 31*24*60*60,
                   'year'  => 365*24*60*60);

// Allowed list lengths
    $limits = array('10'  => 'LIMIT 10',
                    '25'  => 'LIMIT 25',
                    '50'  => 'LIMIT 50',
                    '100' => 'LIMIT 100',
                    'all' => '');

    $query_time     = $_REQUEST['query_time'] ?? '';
    $count_dropdown = $_REQUEST['count_dropdown'] ?? '';

    $where = ' WHERE oldrecorded.recstatus = -3 AND oldrecorded.future = 0';
    $args  = array();
    if (is_string($query_time) && isset($spans[$query_time])) {
        $where .= ' AND oldrecorded.starttime > FROM_UNIXTIME(?)';
        $args[] = time() - $spans[$query_time];
    }

    $limit = (is_string($count_dropdown) && isset($limits[$count_dropdown])) ? $limits[$count_dropdown] : $limits['10'];


// Get how many show titles there are
    $title_count = $db->query_num_rows('SELECT DISTINCT title
                                          FROM oldrecorded'.$where, $args);

// Get how many shows ever recorded
    $show_count = $db->query_col('SELECT COUNT(title)
                                    FROM oldrecorded '.$where, $args);

// Get the time of the first recording
    $first = $db->query_col('SELECT UNIX_TIMESTAMP(starttime)
                               FROM oldrecorded '.$where
                        .' ORDER BY starttime ASC LIMIT 1', $args);

// Get the time of the last recording
    $last = $db->query_col('SELECT UNIX_TIMESTAMP(endtime)
                              FROM oldrecorded '.$where
                       .' ORDER BY endtime DESC LIMIT 1', $args);

// Get the total time of the recorded shows
    $time = $db->query_col('SELECT SUM(UNIX_TIMESTAMP(endtime) - UNIX_TIMESTAMP(starttime))
                              FROM oldrecorded '
                         .$where.' AND endtime > starttime', $args);

    $shows = array();

// Get the top ten recorded shows
    $sh = $db->query('SELECT title,
                             COUNT(programid)               AS recorded,
                             MAX(UNIX_TIMESTAMP(starttime)) AS last_recorded
                        FROM oldrecorded '.$where.'
                    GROUP BY title
                    ORDER BY recorded DESC, last_recorded, title
                    '.$limit, $args);
    while($row = $sh->fetch_assoc())
        $shows[] = $row;
    $sh->finish();

    $channels = array();

// Get the top recorded channels
    $sh = $db->query('SELECT COUNT(oldrecorded.chanid) as recorded,
                             channel.name,
                             channel.channum,
                             MAX(UNIX_TIMESTAMP(oldrecorded.starttime)) AS last_recorded
                        FROM oldrecorded
                             LEFT JOIN channel
                                    ON channel.chanid = oldrecorded.chanid
                    '.$where.'
                             AND channel.channum IS NOT NULL
                    GROUP BY channel.callsign
                    ORDER BY recorded DESC, last_recorded, name '
                    .$limit, $args);
    while($row = $sh->fetch_assoc())
        $channels[] = $row;
    $sh->finish();

// Print the stats page template
    require_once tmpl_dir.'stats.php';

// Yup, that really is it.
    exit;
<?php
/**
 * MythWeb Streaming - list the streams currently running
 *
 * @license     GPL
 * @package     MythWeb
 * @subpackage  Stream
 */

require_once 'modules/stream/registry.php';

// Whether a process is still running
function stream_pid_alive($pid) {
    if ($pid < 1) {
        return false;
    }
    if (function_exists('posix_kill')) {
        return @posix_kill($pid, 0);
    }
    return @file_exists("/proc/$pid");
}

// Streams that touched their record recently, or whose ffmpeg is still running
// (a paused viewer stops reading, so the stream can't touch its record)
$streams = [];
foreach (glob(STREAM_RECORD_DIR . '/*.json') ?: [] as $file) {
    $stream = json_decode((string)@file_get_contents($file), true);
    $fresh  = time() - (int)@filemtime($file) <= STREAM_STALE;
    if (!is_array($stream) || !($fresh || stream_pid_alive((int)($stream['pid'] ?? 0)))) {
        @unlink($file);
        continue;
    }
    $streams[] = $stream;
}
usort($streams, function ($a, $b) {
    return ($a['started'] ?? 0) <=> ($b['started'] ?? 0);
});

// ffmpeg transcodes seen in the process list, as a cross-check
$transcodes = [];
foreach (@glob('/proc/[0-9]*/cmdline') ?: [] as $cmdline) {
    $args = explode("\0", (string)@file_get_contents($cmdline));
    if (preg_match('/ffmpeg$/', $args[0] ?? '') && in_array('webm', $args, true)) {
        $input = array_search('-i', $args, true);
        $seek  = array_search('-ss', $args, true);
        $pid   = (int)basename(dirname($cmdline));
        $transcodes[] = [
            'pid'     => $pid,
            'file'    => $input !== false ? basename($args[$input + 1] ?? '') : '',
            'offset'  => $seek !== false ? (int)($args[$seek + 1] ?? 0) : 0,
            'started' => (int)@filemtime("/proc/$pid"),
        ];
    }
}

// List transcodes that have no record (for example if the record couldn't be written)
$recorded_pids = array_map(function ($stream) { return (int)($stream['pid'] ?? 0); }, $streams);
foreach ($transcodes as $t) {
    if (in_array($t['pid'], $recorded_pids, true)) {
        continue;
    }
    $row = $t['file'] === '' ? null
         : $db->query_assoc('SELECT chanid, UNIX_TIMESTAMP(starttime) AS starttime, title, subtitle
                               FROM recorded
                              WHERE basename = ?',
                            $t['file']);
    $streams[] = [
        'type'      => 'webm',
        'pid'       => $t['pid'],
        'chanid'    => (int)($row['chanid'] ?? 0),
        'starttime' => (int)($row['starttime'] ?? 0),
        'title'     => $row['title'] ?? $t['file'],
        'subtitle'  => $row['subtitle'] ?? '',
        'offset'    => $t['offset'],
        'started'   => $t['started'] ?: time(),
        'client'    => '',
    ];
}

function stream_duration($secs) {
    $secs = max(0, (int)$secs);
    return sprintf('%d:%02d:%02d', intdiv($secs, 3600), intdiv($secs, 60) % 60, $secs % 60);
}

// Set the desired page title
$page_title = 'MythWeb - Active Streams';

// Refresh every few seconds
$headers[] = '<meta http-equiv="refresh" content="5">';

// Print the page header
require 'modules/_shared/tmpl/'.tmpl.'/header.php';
?>

<div style="margin: 1em;">
    <h2>Active Streams</h2>
<?php if (empty($streams)) { ?>
    <p>No streams are running.</p>
<?php } else { ?>
    <table id="recorded_list" cellspacing="0" cellpadding="4">
        <tr class="menu">
            <th>Recording</th>
            <th>Type</th>
            <th>Started at</th>
            <th>Running for</th>
            <th>Since</th>
            <th>Client</th>
        </tr>
<?php   foreach ($streams as $stream) { ?>
        <tr>
            <td><a href="<?php echo root_url ?>tv/detail/<?php echo (int)($stream['chanid'] ?? 0) ?>/<?php echo (int)($stream['starttime'] ?? 0) ?>"><?php
                    echo html_entities($stream['title'] ?? '');
                    if (!empty($stream['subtitle'])) {
                        echo ': ', html_entities($stream['subtitle']);
                    } ?></a></td>
            <td><?php echo ($stream['type'] ?? '') === 'raw' ? 'Direct' : 'WebM transcode' ?></td>
            <td><?php
                if (($stream['type'] ?? '') === 'raw') {
                    echo !empty($stream['total']) ? round(100 * (int)$stream['bytes'] / (int)$stream['total']) . '%' : '0%';
                }
                else {
                    echo stream_duration($stream['offset'] ?? 0);
                } ?></td>
            <td><?php echo stream_duration(time() - (int)($stream['started'] ?? time())) ?></td>
            <td><?php echo date('H:i:s', (int)($stream['started'] ?? time())) ?></td>
            <td title="<?php echo html_entities($stream['agent'] ?? '') ?>"><?php echo ($stream['client'] ?? '') !== '' ? html_entities($stream['client']) : 'unknown' ?></td>
        </tr>
<?php   } ?>
    </table>
<?php } ?>
</div>

<?php
// Print the page footer
require 'modules/_shared/tmpl/'.tmpl.'/footer.php';

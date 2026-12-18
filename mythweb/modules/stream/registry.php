<?php
/**
 * MythWeb Streaming - record running streams for the active streams page
 *
 * Each stream writes data/streams/<id>.json and touches it every few seconds
 * while it runs.  The record is removed when the stream ends; records that stop
 * being touched are treated as finished.
 *
 * @license     GPL
 * @package     MythWeb
 * @subpackage  Stream
 */

define('STREAM_RECORD_DIR', 'data/streams');
define('STREAM_HEARTBEAT', 10);
define('STREAM_STALE', 30);

$stream_record = null;
$stream_touched = 0;

/**
 * Write the record for the current stream
 */
function stream_register(array $info) {
    global $stream_record, $stream_touched;
    if (!is_dir(STREAM_RECORD_DIR) && !@mkdir(STREAM_RECORD_DIR, 0750)) {
        return;
    }
    $file = STREAM_RECORD_DIR . '/' . bin2hex(random_bytes(8)) . '.json';
    $info += [
        'client'  => (string)($_SERVER['REMOTE_ADDR'] ?? ''),
        'agent'   => substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200),
        'started' => time(),
    ];
    $json = json_encode($info, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    if ($json !== false && @file_put_contents($file, $json) !== false) {
        $stream_record  = $file;
        $stream_touched = time();
        register_shutdown_function('stream_unregister');
    }
}

/**
 * Mark the stream as still running
 */
function stream_heartbeat() {
    global $stream_record, $stream_touched;
    if ($stream_record && time() - $stream_touched >= STREAM_HEARTBEAT) {
        @touch($stream_record);
        $stream_touched = time();
    }
}

/**
 * Remove the record for the current stream
 */
function stream_unregister() {
    global $stream_record;
    if ($stream_record) {
        @unlink($stream_record);
        $stream_record = null;
    }
}

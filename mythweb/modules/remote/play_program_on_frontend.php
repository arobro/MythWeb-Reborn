<?php
/**
 * Play a recording on a frontend
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

    $chanid    = (string)($_REQUEST['chanid'] ?? '');
    $starttime = (string)($_REQUEST['starttime'] ?? '');

// Validate the program
    if (!ctype_digit($chanid) || !preg_match('/^[0-9T:\- ]{1,25}$/', $starttime)) {
        http_response_code(400);
        die('Bad program.');
    }

    if (!empty($_REQUEST['host'])) {
        remote_require_post_csrf();
        $host = (string)($_POST['host'] ?? '');
        if (!isset($Frontends[$host])) {
            http_response_code(400);
            die('Unknown frontend.');
        }
        $ok = $Frontends[$host]->play_program($chanid, $starttime);
        if (!empty($_POST['exit'])) {
            header('Content-Type: text/plain; charset=utf-8');
            echo $ok ? 1 : 0;
            exit;
        }
        header('Location: '.root_url.'tv/detail/'.urlencode($chanid).'/'.urlencode($starttime));
        exit;
    }

    $Page_Previous_Location = root_url.'tv/detail/'.urlencode($chanid).'/'.urlencode($starttime);
    $Page_Previous_Location_Name = 'Details';
    $Page_Title_Short = 'Pick Frontend';

// Display the page
    require_once tmpl_dir.'play_program_on_frontend.php';

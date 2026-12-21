<?php
/**
 * Run a command on a frontend
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Remote
 *
 **/

    header('X-Content-Type-Options: nosniff');
    header('Cache-Control: no-store');

    $host     = isset($Path[2]) ? $Path[2] : null;
    $frontend = ($host !== null && isset($Frontends[$host])) ? $Frontends[$host] : null;

    if (!isset($frontend)) {
        http_response_code(404);
        die(t('Unknown frontend'));
    }

    $action   = isset($Path[3]) ? $Path[3] : null;
    $parms    = array_slice($Path, 4);

    if (in_array($action, array('SendKey', 'PlayProgram', 'JumpTo'), true))
        remote_require_post_csrf();

    switch ($action) {
        case 'SendKey':
            if (!isset($parms[0]) || !remote_valid_key($parms[0]))
                remote_fail(400, 'Key not allowed.');
            if (!$frontend->send_key($parms[0]))
                http_response_code(400);
            break;

        case 'PlayProgram':
            if (!isset($parms[0], $parms[1]) || !ctype_digit((string)$parms[0]) || !preg_match('/^[0-9T:\- ]{1,25}$/', (string)$parms[1]))
                remote_fail(400, 'Bad program.');
            if (!$frontend->play_program($parms[0], $parms[1]))
                http_response_code(400);
            break;

        case 'JumpTo':
            if (!isset($parms[0]) || !remote_valid_jump($parms[0]))
                remote_fail(400, 'Jump point not allowed.');
            if (!$frontend->send_jump($parms[0]))
                http_response_code(400);
            break;

        case 'GetLocation':
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($frontend->query_location());
            break;

        case 'GetJumppoints':
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($frontend->get_jump_points());
            break;

        case 'Query':
            if (!isset($parms[0]) || !remote_valid_query($parms[0]))
                remote_fail(400, 'Query not allowed.');
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode($frontend->query($parms[0]));
            break;

        default:
            http_response_code(501);
            die(t('Unknown action'));
    }

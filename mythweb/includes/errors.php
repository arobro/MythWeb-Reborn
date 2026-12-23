<?php
/**
 * Alternate constants for user-invoked errors.
 * Changes error_reporting().
 * User-defined error handler.
 *
 * This file was originally written by Chris Petersen for several different open
 * source projects.  It is distrubuted under the GNU General Public License.
 * I (Chris Petersen) have also granted a special LGPL license for this code to
 * several companies I do work for on the condition that these companies will
 * release any changes to this back to me and the open source community as GPL,
 * thus continuing to improve the open source version of the library.  If you
 * would like to inquire about the status of this arrangement, please contact
 * me personally.
 *
 * @license     GPL
 *
 * @package     MythWeb
 *
 **/

// Probably already loaded, but it *is* used by this library
    require_once 'includes/errordisplay.php';

// Define some easier-to-read error values
    define('FATAL',          E_USER_ERROR);
    define('ERROR',          E_USER_WARNING);
    define('WARNING',        E_USER_NOTICE);
    define('E_ASSERT_ERROR', 4096);

// set the error reporting level for this script

    // PHP 8.0 has made some referencing issues more noisy
    // MythWeb is littered with these issues so suppress them
    // MythWeb is considered legacy so fixing them is unwarranted
    if (version_compare(phpversion(), '8.0.0', '>='))
        error_reporting(FATAL | ERROR | WARNING | E_ERROR | E_PARSE | E_COMPILE_ERROR);
    else
        error_reporting(FATAL | ERROR | WARNING | E_ERROR | E_WARNING | E_PARSE | E_COMPILE_ERROR);

// Details belong in the server's error log, not on the page
    ini_set('display_errors', '0');

// Reconfigure the error handler to use our own routine
    set_error_handler('error_handler');
    set_exception_handler('exception_handler');

/**
 * Stop with a fatal error.  Same result as the old
 * trigger_error($message, E_USER_ERROR), which PHP 8.4 deprecates.
 *
 * @param string $message The error message to show and report.
 **/
    function fatal_error($message) {
        $caller = debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS, 1)[0] ?? array();
    // error_handler() exits on fatal errors, except for the ones it reports and carries on from
        error_handler(E_USER_ERROR, $message, $caller['file'] ?? '', $caller['line'] ?? 0);
    }

// Active assert and make it quiet
    if (function_exists('assert_options') && version_compare(PHP_VERSION, '8.3.0', '<')) {
        @assert_options(ASSERT_ACTIVE,     1);
        @assert_options(ASSERT_WARNING,    0);
        if (defined('ASSERT_QUIET_EVAL')) @assert_options(ASSERT_QUIET_EVAL, 1);
        @assert_options(ASSERT_CALLBACK, 'assert_handler');
    }

/**
 * This user-defined assert handler sends an email with the assert info, and
 * just tosses a silent error out if it fails.
 **/
    function assert_handler($file, $line, $code) {
        $subject = 'ASSERT';
        $err = build_backtrace(-1, $code, $file, $line);
        email_backtrace($err, $file, $line, $subject);
    }

/**
 * Function to turn error numbers into strings.  Used in several locations to
 * take the place of a global variable.
 *
 * @param  int $errno The error number to look up.
 * @return string     Human-readable name for error number $errno.
 **/
    function error_type($errno) {
        static $types = array(
            E_ERROR             => 'Error',
            E_WARNING           => 'Warning',
            E_PARSE             => 'Parsing Error',
            E_NOTICE            => 'Notice',
            E_CORE_ERROR        => 'Core Error',
            E_CORE_WARNING      => 'Core Warning',
            E_COMPILE_ERROR     => 'Compile Error',
            E_COMPILE_WARNING   => 'Compile Warning',
            E_USER_ERROR        => 'User Error',
            E_USER_WARNING      => 'User Warning',
            E_USER_NOTICE       => 'User Notice',
            E_ASSERT_ERROR      => 'Assert',
            E_RECOVERABLE_ERROR => 'Catchable Fatal Error',
            E_ALL               => 'All',
            );
        if (array_key_exists($errno, $types)) {
            return $types[$errno];
        } else {
            return 'Undefined Error';
        }
    }

/**
 *  This user-defined error handler supports the built-in error_reporting()
 *  function.  Errors go to the server's error log.  A fatal error (E_USER_ERROR
 *  or E_ERROR) also shows the visitor a plain error page.
 **/
    function error_handler($errno, $errstr, $errfile, $errline) {
        global $db;
    // Leave early if we haven't requested reports from this kind of error
        if (!($errno & error_reporting()))
            return;
    // Try to auto-repair damaged SQL tables
        if ($db && preg_match("/Incorrect key file for table: '(\\w+)'/", $errstr, $match))
            $db->query('REPAIR TABLE '.$match[1]);
    // Don't die on so-called fatal regex errors
        if (preg_match("/Got error '(.+?)' from regexp/", $errstr, $match)) {
            add_error('Regular Expression Error:  '.$match[1]);
            return;
        }
        $err = build_backtrace($errno, $errstr, $errfile, $errline);
        if (in_array($errno, array(E_USER_ERROR, E_ERROR)))
            fatal_page($err, $errfile, $errline);
        else
            error_log("MythWeb:\n$err");
    }

/**
 * Handle anything thrown that nothing else caught
 **/
    function exception_handler($e) {
        fatal_page(build_backtrace(E_ERROR, get_class($e).': '.$e->getMessage(), $e->getFile(), $e->getLine(), $e->getTrace()),
                   $e->getFile(), $e->getLine());
    }

/**
 * Log a fatal error, show a page that says nothing about it, and stop
 **/
    function fatal_page($backtrace, $errfile, $errline) {
        static $shown = false;
        error_log("MythWeb:\n$backtrace");
    // Closing down after the first error can cause another one
        if ($shown)
            exit;
        $shown = true;
        email_backtrace($backtrace, $errfile, $errline, 'FATAL Error');
        while (ob_get_level() && @ob_end_clean());
        require 'modules/_shared/tmpl/_errors/fatal.php';
        exit;
    }

/**
 * Build and return a human-readable backtrace message.  It must not contain
 * function arguments, session or server data, because those hold passwords.
 *
 * @return string containing the backtrace
 **/
    function build_backtrace($errno=null, $errstr=null, $errfile=null, $errline=null, $trace=null) {
        $bt = 'datetime:  '.date('Y-m-d H:i:s (T)')."\n"
             .' request:  '.($_SERVER['REQUEST_METHOD'] ?? '').' '.strtok($_SERVER['REQUEST_URI'] ?? '', '?')."\n";
        if ($errno)
            $bt .= '   error:  '.error_type($errno).": $errstr\n"
                  ."      at:  $errfile, line $errline\n";
        $bt .= "Backtrace:\n";
        foreach ($trace ?? debug_backtrace(DEBUG_BACKTRACE_IGNORE_ARGS) as $layer) {
            $bt .= '    '.($layer['class'] ?? '').($layer['type'] ?? '').$layer['function'].'()  '
                  .($layer['file'] ?? '').', line '.($layer['line'] ?? '')."\n";
        }
        return $bt;
    }

/**
 * Email a backtrace.
 *
 * @param string $backtrace The text of the backtrace (or generate a new one).
 * @param string $errfile   File the backtrace should reference.
 * @param int    $errline   Line in $errfile that the backtrace should reference.
 * @param string $subject   Email subject tagline.
 **/
    function email_backtrace($backtrace=null, $errfile=null, $errline=null, $subject="Backtrace") {
        $email_target = defined('error_email') ? error_email : '';
    // No email, just return
        if (!strstr($email_target, '@'))
            return;
    // Generate and email a backtrace
        if (empty($backtrace))
            $backtrace = build_backtrace();
    // Need to figure out where this was called from?
        if (empty($errfile) || empty($errline)) {
            $bt = debug_backtrace();
            $errfile = $bt[1]['file'] ?? 'unknown';
            $errline = $bt[1]['line'] ?? 0;
        }
    // Email the error to the website's error mailbox
        mail($email_target,
             "Mythweb:  $subject:  $errfile, line $errline",
             $backtrace,
             'From:  MythWeb PHP Error <'.$email_target.">\r\n");
    }
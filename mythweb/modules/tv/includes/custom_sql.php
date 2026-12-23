<?php
/**
 * Whitelist validation and test query for custom power searches.
 *
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  TV
 *
 **/

class Custom_SQL_Exception extends Exception {}

/**
 * Parses a search phrase and refuses anything that isn't whitelisted
 **/
class Custom_SQL_Check {

/** Limits of record.description and record.subtitle */
    const MAX_PHRASE = 10000;
    const MAX_TABLES = 128;
    const MAX_DEPTH  = 50;

    private $tables;            // name => array of columns
    private $extras;            // Tables that can be added to the main query
    private $functions;
    private $keywords;
    private $reserved;          // Not allowed as an alias

    private $tokens = array();
    private $pos    = 0;
    private $depth  = 0;
    private $refs   = array();
    private $added  = array();

    public function __construct($tables, $extras, $functions, $keywords, $reserved) {
        $this->tables    = $tables;
        $this->extras    = $extras;
        $this->functions = $functions;
        $this->keywords  = $keywords;
        $this->reserved  = array_merge($reserved, array_keys($tables), $functions, $keywords);
    }

/**
 * @param string $where Search phrase
 * @param string $joins SQL that follows "FROM program, channel"
 *
 * @return array extra tables needed by the main query
 *
 * @throws Custom_SQL_Exception
 **/
    public function check($where, $joins = '') {
        $this->refs  = array();
        $this->added = array();
        $main = $this->new_scope(null);
        $this->load('program, channel'.$joins);
        $this->parse_from($main);
        $this->expect_end();
        if (strlen($joins) > self::MAX_TABLES)
            $this->fail(t('Your query uses too many tables.'));
        $this->load($where);
        $this->parse_expr($main);
        $this->expect_end();
    // Qualified names first, because they can add tables
        foreach ($this->refs as $ref) {
            if ($ref['table'] !== null)
                $this->check_column($ref, $main);
        }
        foreach ($this->refs as $ref) {
            if ($ref['table'] === null)
                $this->check_column($ref, $main);
        }
        return array_values(array_intersect($this->extras, array_keys($this->added)));
    }

/**
 * Split SQL into tokens.  Comments, backslashes, semicolons and other quotes are
 * refused, because MySQL and MythTV could read them differently.
 **/
    private function load($sql) {
        if (strlen($sql) > self::MAX_PHRASE)
            $this->fail(t('Your query is too long.'));
        if (!preg_match('//u', $sql))
            $this->fail(t('Your query contains text that is not valid UTF-8.'));
        $this->tokens = array();
        $this->pos    = 0;
        $this->depth  = 0;
        $offset       = 0;
        $length       = strlen($sql);
        while ($offset < $length) {
            if (preg_match('/\G[ \t\r\n]+/', $sql, $match, 0, $offset)) {
                $offset += strlen($match[0]);
                continue;
            }
            if ($sql[$offset] === "'") {
                if (!preg_match('/\G\'((?:[^\']|\'\')*+)\'/', $sql, $match, 0, $offset))
                    $this->fail(t('Your query has a quote that is never closed.'));
                if (preg_match('/[\\\\;\x00-\x1f\x7f]/', $match[1]))
                    $this->fail(t('Backslashes, semicolons and line breaks are not allowed inside quotes.'));
                $type = 'text';
            }
            elseif (preg_match('/\G(?:\d+(?:\.\d+)?|\.\d+)(?![\w.\x80-\xff])/', $sql, $match, 0, $offset))
                $type = 'number';
            elseif (preg_match('/\G[A-Za-z_][A-Za-z0-9_]*(?![$\x80-\xff])/', $sql, $match, 0, $offset))
                $type = 'name';
            elseif ($sql[$offset] === '#')
                $this->fail(t('Comments are not allowed in a query.'));
            elseif (preg_match('/\G(?:<=|>=|<>|!=|[=<>+\-*\/%&|(),.])/', $sql, $match, 0, $offset)) {
                if (in_array(substr($sql, $offset, 2), array('--', '/*', '*/'), true))
                    $this->fail(t('Comments are not allowed in a query.'));
                $type = 'symbol';
            }
            elseif ($sql[$offset] === '"')
                $this->fail(t('Use single quotes around text, not double quotes.'));
            elseif ($sql[$offset] === '`')
                $this->fail(t('Backticks are not allowed. Write the name without them.'));
            else {
                preg_match('/\G(?:[\w.$]+|.)/us', $sql, $match, 0, $offset);
                $this->fail(t('This symbol is not allowed: $1', $match[0] ?? '?'));
            }
            $this->tokens[] = array('type' => $type, 'text' => $match[0],
                                    'lower' => $type === 'text' ? null : strtolower($match[0]));
            $offset += strlen($match[0]);
        }
    }

    private function fail($message) {
        throw new Custom_SQL_Exception($message);
    }

    private function unexpected() {
        $token = $this->tokens[$this->pos] ?? null;
        if (!$token)
            $this->fail($this->pos ? t('Your query is not finished.') : t('Your query is empty.'));
        if ($token['type'] === 'name' && $this->peek(1) === '(')
            $this->fail(t('This function is not allowed: $1', strtoupper($token['text']).'()'));
        $near = array();
        foreach (array_slice($this->tokens, $this->pos, 4) as $token)
            $near[] = $token['type'] === 'text' ? "'...'" : $token['text'];
        $this->fail(t('Your query can not be understood at: $1', implode(' ', $near)));
    }

    private function expect_end() {
        if ($this->pos < count($this->tokens))
            $this->unexpected();
    }

/** Lower case token, or null for quoted text */
    private function peek($ahead = 0) {
        return $this->tokens[$this->pos + $ahead]['lower'] ?? null;
    }

    private function type() {
        return $this->tokens[$this->pos]['type'] ?? null;
    }

    private function symbol($symbol) {
        if ($this->type() !== 'symbol' || $this->peek() !== $symbol)
            return false;
        $this->pos++;
        return true;
    }

    private function need_symbol($symbol) {
        if (!$this->symbol($symbol))
            $this->unexpected();
    }

    private function command($word) {
        if ($this->type() !== 'name' || $this->peek() !== $word)
            return false;
        if (!in_array($word, $this->keywords, true))
            $this->fail(t('This command is not allowed: $1', strtoupper($word)));
        $this->pos++;
        return true;
    }

    private function need_command($word) {
        if (!$this->command($word))
            $this->unexpected();
    }

    private function need_one_of($words) {
        foreach ($words as $word) {
            if ($this->command($word))
                return;
        }
        $this->unexpected();
    }

    private function deeper() {
        if (++$this->depth > self::MAX_DEPTH)
            $this->fail(t('Your query has too many brackets inside each other.'));
    }

    private function parse_expr($scope) {
        $this->deeper();
        do {
            do {
                while ($this->command('not'));
                $this->parse_comparison($scope);
            } while ($this->command('and'));
        } while ($this->command('or'));
        $this->depth--;
    }

    private function parse_comparison($scope) {
        $this->parse_sum($scope);
        while (true) {
            if ($this->type() === 'symbol' && in_array($this->peek(), array('=', '<', '>', '<=', '>=', '<>', '!='), true)) {
                $this->pos++;
                $this->parse_sum($scope);
                continue;
            }
            if ($this->command('is')) {
                $this->command('not');
                $this->need_command('null');
                continue;
            }
            $not = $this->command('not');
            if ($this->command('in')) {
                $this->need_symbol('(');
                $this->parse_list_or_select($scope);
            }
            elseif ($this->command('between')) {
                $this->parse_sum($scope);
                $this->need_command('and');
                $this->parse_sum($scope);
            }
            elseif ($this->command('like') || $this->command('regexp'))
                $this->parse_sum($scope);
            elseif ($not)
                $this->unexpected();
            else
                return;
        }
    }

    private function parse_sum($scope) {
        $this->parse_value($scope);
        while ($this->type() === 'symbol' && in_array($this->peek(), array('+', '-', '*', '/', '%', '&', '|'), true)) {
            $date_math = $this->peek() === '+' || $this->peek() === '-';
            $this->pos++;
            if ($date_math && $this->peek() === 'interval')
                $this->parse_interval($scope);
            else
                $this->parse_value($scope);
        }
    }

    private function parse_interval($scope) {
        $this->need_command('interval');
        $this->parse_sum($scope);
        $this->parse_unit();
    }

    private function parse_unit() {
        $this->need_one_of(array('minute', 'hour', 'day', 'week', 'month', 'year'));
    }

    private function parse_value($scope) {
        $this->symbol('-');
        if ($this->type() === 'text' || $this->type() === 'number') {
            $this->pos++;
            return;
        }
        if ($this->symbol('(')) {
            $this->parse_list_or_select($scope);
            return;
        }
        if ($this->type() !== 'name')
            $this->unexpected();
        if ($this->command('null'))
            return;
        if ($this->command('exists')) {
            $this->need_symbol('(');
            $this->parse_select($scope);
            $this->need_symbol(')');
            return;
        }
        if ($this->command('case')) {
            $this->parse_case($scope);
            return;
        }
        if ($this->peek(1) === '(') {
            $this->parse_function($scope);
            return;
        }
        $this->parse_column($scope);
    }

    private function parse_list_or_select($scope) {
        if ($this->peek() === 'select')
            $this->parse_select($scope);
        else {
            do {
                $this->parse_expr($scope);
            } while ($this->symbol(','));
        }
        $this->need_symbol(')');
    }

    private function parse_case($scope) {
        if ($this->peek() !== 'when')
            $this->parse_expr($scope);
        $this->need_command('when');
        do {
            $this->parse_expr($scope);
            $this->need_command('then');
            $this->parse_expr($scope);
        } while ($this->command('when'));
        if ($this->command('else'))
            $this->parse_expr($scope);
        $this->need_command('end');
    }

    private function parse_function($scope) {
        $name = $this->peek();
        if (!in_array($name, $this->functions, true))
            $this->unexpected();
        $this->pos++;
        $this->need_symbol('(');
        switch ($name) {
            case 'count':
            case 'min':
            case 'max':
                if ($name === 'count' && $this->symbol('*'))
                    break;
                $this->command('distinct');
                $this->parse_expr($scope);
                break;
            case 'cast':
                $this->parse_expr($scope);
                $this->need_command('as');
                $this->need_one_of(array('char', 'date', 'time', 'signed', 'unsigned'));
                break;
            case 'date_add':
            case 'date_sub':
                $this->parse_expr($scope);
                $this->need_symbol(',');
                $this->parse_interval($scope);
                break;
            case 'timestampdiff':
                $this->parse_unit();
                $this->need_symbol(',');
                $this->parse_expr($scope);
                $this->need_symbol(',');
                $this->parse_expr($scope);
                break;
            default:
                if ($this->peek() !== ')') {
                    do {
                        $this->parse_expr($scope);
                    } while ($this->symbol(','));
                }
        }
        $this->need_symbol(')');
    }

    private function parse_column($scope) {
        $table = null;
        $name  = $this->parse_name();
        if ($this->symbol('.')) {
            $table = $name;
            $name  = $this->parse_name();
        }
        elseif (in_array($name, $this->keywords, true)) {
            $this->pos--;
            $this->unexpected();
        }
        $this->refs[] = array('table' => $table, 'column' => $name, 'scope' => $scope);
    }

    private function parse_name() {
        if ($this->type() !== 'name')
            $this->unexpected();
        return $this->tokens[$this->pos++]['lower'];
    }

    private function new_scope($parent) {
        return (object)array('parent' => $parent, 'tables' => array(), 'aliases' => array());
    }

/** @return array names of the selected columns */
    private function parse_select($parent) {
        $this->deeper();
        $scope   = $this->new_scope($parent);
        $columns = array();
        $stars   = array();
        $this->need_command('select');
        $this->command('distinct');
        do {
            if ($this->symbol('*')) {
                $stars[] = null;
                continue;
            }
            if ($this->type() === 'name' && $this->peek(1) === '.' && $this->peek(2) === '*') {
                $stars[] = $this->parse_name();
                $this->pos += 2;
                continue;
            }
            $first = $this->pos;
            $this->parse_expr($scope);
            $alias = $this->parse_alias();
            if ($alias !== null)
                $scope->aliases[$alias] = true;
            elseif ($this->tokens[$this->pos - 1]['type'] === 'name' && in_array($this->pos - $first, array(1, 3), true))
                $alias = $this->peek(-1);
            if ($alias !== null)
                $columns[] = $alias;
        } while ($this->symbol(','));
        if ($this->command('from'))
            $this->parse_from($scope);
        foreach ($stars as $table) {
            if ($table !== null && !isset($scope->tables[$table]))
                $this->fail(t('This table is not allowed: $1', $table));
            if (!$scope->tables)
                $this->fail(t('Your query uses * without a table.'));
            foreach ($scope->tables as $name => $table_columns) {
                if ($table === null || $table === $name)
                    $columns = array_merge($columns, $table_columns);
            }
        }
        if ($this->command('where'))
            $this->parse_expr($scope);
        if ($this->command('group')) {
            $this->need_command('by');
            do {
                $this->parse_expr($scope);
            } while ($this->symbol(','));
        }
        if ($this->command('having'))
            $this->parse_expr($scope);
        if ($this->command('order')) {
            $this->need_command('by');
            do {
                $this->parse_expr($scope);
                if (!$this->command('asc'))
                    $this->command('desc');
            } while ($this->symbol(','));
        }
        if ($this->command('limit')) {
            if ($this->type() !== 'number' || !ctype_digit($this->peek()))
                $this->unexpected();
            $this->pos++;
        }
        $this->depth--;
        return $columns;
    }

    private function parse_from($scope) {
        do {
            $this->parse_table($scope);
            while (in_array($this->peek(), array('left', 'inner', 'join'), true)) {
                if (!$this->command('left'))
                    $this->command('inner');
                $this->need_command('join');
                $this->parse_table($scope);
                $this->need_command('on');
                $this->parse_expr($scope);
            }
        } while ($this->symbol(','));
    }

    private function parse_table($scope) {
        if ($this->symbol('(')) {
            $columns = $this->parse_select($scope);
            $this->need_symbol(')');
            $name = $this->parse_alias();
            if ($name === null)
                $this->fail(t('A subquery after FROM needs a name, such as (SELECT ...) AS x'));
        }
        else {
            $name = $this->parse_name();
            if (!isset($this->tables[$name]))
                $this->fail(t('This table is not allowed: $1', $name));
            $columns = $this->tables[$name];
            $name    = $this->parse_alias() ?? $name;
        }
        if (isset($scope->tables[$name]))
            $this->fail(t('This table name is used twice: $1', $name));
        $scope->tables[$name] = $columns;
    }

    private function parse_alias() {
        $as = $this->command('as');
        if ($this->type() !== 'name' || (!$as && in_array($this->peek(), $this->keywords, true))) {
            if ($as)
                $this->unexpected();
            return null;
        }
        $name = $this->parse_name();
        if (in_array($name, $this->reserved, true))
            $this->fail(t('This short name is not allowed: $1', $name));
        return $name;
    }

    private function check_column($ref, $main) {
        $table  = $ref['table'];
        $column = $ref['column'];
        for ($scope = $ref['scope']; $scope; $scope = $scope->parent) {
            if ($table === null) {
                if (isset($scope->aliases[$column]))
                    return;
                foreach ($scope->tables as $columns) {
                    if (in_array($column, $columns, true))
                        return;
                }
            }
            elseif (isset($scope->tables[$table])) {
                if (in_array($column, $scope->tables[$table], true))
                    return;
                $this->fail(t('This column does not exist: $1', "$table.$column"));
            }
        }
        if ($table === null)
            $this->fail(t('This is not an allowed command or column: $1', strtoupper($column)));
        if (in_array($table, $this->extras, true)) {
            $main->tables[$table] = $this->tables[$table];
            $this->added[$table]  = true;
            $this->check_column($ref, $main);
            return;
        }
        if (isset($this->tables[$table]))
            $this->fail(t('This table can only be used inside a subquery: $1', $table));
        $this->fail(t('This table is not allowed: $1', $table));
    }

}

/**
 * Allowed tables, and how each one links to the program
 **/
    function custom_sql_table_options() {
        $showing = function ($table) {
            return "$table.chanid = program.chanid AND $table.starttime = program.starttime";
        };
        $options = array(
            'credits'             => $showing('credits'),
            'people'              => 'people.person = credits.person',
            'programgenres'       => $showing('programgenres'),
            'programrating'       => $showing('programrating'),
            'channelgroup'        => 'channelgroup.chanid = channel.chanid',
            'channelgroupnames'   => 'channelgroupnames.grpid = channelgroup.grpid',
            'oldrecorded'         => 'oldrecorded.programid = program.programid',
            'oldprogram'          => 'oldprogram.oldtitle = program.title',
            'recorded'            => 'recorded.programid = program.programid',
            'recordedprogram'     => 'recordedprogram.programid = program.programid',
        );
    // Skip tables that this MythTV version doesn't have
        return array_intersect_key($options, array_flip(custom_sql_all_tables()));
    }

/**
 * Allowed functions
 **/
    function custom_sql_functions() {
        return array(
            'Text'            => array('lower', 'upper', 'concat', 'left', 'right', 'substring', 'trim',
                                       'replace', 'char_length', 'locate'),
            'Date and time'   => array('now', 'curdate', 'date', 'time', 'year', 'month', 'day', 'hour', 'minute',
                                       'dayname', 'dayofweek', 'date_add', 'date_sub', 'datediff', 'timediff',
                                       'timestampdiff', 'time_to_sec', 'convert_tz'),
            'Numbers'         => array('abs', 'round'),
            'Logic'           => array('if', 'ifnull', 'cast'),
            'Totals'          => array('count', 'min', 'max'),
        );
    }

/**
 * Allowed commands
 **/
    function custom_sql_keywords() {
        return array(
            'Commands'        => array('select', 'distinct', 'from', 'where', 'as', 'join', 'inner', 'left', 'on',
                                       'group', 'by', 'having', 'order', 'asc', 'desc', 'limit'),
            'Comparisons'     => array('and', 'or', 'not', 'in', 'is', 'null', 'like', 'regexp', 'between',
                                       'exists', 'case', 'when', 'then', 'else', 'end'),
            'Dates'           => array('interval', 'minute', 'hour', 'day', 'week', 'month', 'year'),
            'Types'           => array('char', 'date', 'time', 'signed', 'unsigned'),
        );
    }

    function custom_sql_print_functions() {
        foreach (custom_sql_functions() as $group => $names)
            echo '<tr valign="top"><td><b>', t($group), '</b></td><td>',
                 implode('(), ', array_map('strtoupper', $names)), '()</td></tr>';
        foreach (custom_sql_keywords() as $group => $names)
            echo '<tr valign="top"><td><b>', t($group), '</b></td><td>',
                 implode(', ', array_map('strtoupper', $names)), '</td></tr>';
    }

    function custom_sql_all_tables() {
        global $db;
        static $tables = null;
        if (is_null($tables))
            $tables = array_map('strtolower', $db->query_list('SHOW TABLES'));
        return $tables;
    }

/**
 * Hand-written joins in a rule's stored tables, or '' for a plain table list
 **/
    function custom_sql_joins($sql) {
        $names = preg_split('/\s*,\s*/', strtolower(trim((string)$sql, ", \t\r\n")), -1, PREG_SPLIT_NO_EMPTY);
        return array_diff($names, array_keys(custom_sql_table_options())) ? (string)$sql : '';
    }

/**
 * Read and check the submitted power search
 *
 * @param object $schedule The stored schedule, before any changes
 *
 * @return array search phrase, SQL to follow "FROM program, channel", error message
 **/
    function custom_sql_from_post($schedule) {
        $posted = $_POST['search_sql'] ?? '';
        $where  = is_string($posted) ? preg_replace('/[;\s]+$/D', '', $posted) : '';
        $stored = $schedule->search == searchtype_power ? (string)$schedule->subtitle : '';
        $joins  = custom_sql_joins($stored);
    // Keep the stored tables if the search phrase hasn't changed
        $tidy = function ($sql) { return trim(str_replace("\r\n", "\n", (string)$sql)); };
        if ($joins === '' && $tidy($where) === $tidy($schedule->description))
            $joins = $stored;
        elseif (empty($_POST['keep_joins']))
            $joins = '';
        try {
            $check = custom_sql_checker();
            $extra = '';
            foreach ($check->check($where, $joins) as $table)
                $extra .= ', '.$table;
        // Check the final SQL too
            if ($check->check($where, $extra.$joins))
                return array($where, $joins, t('Your query could not be checked.'));
        }
        catch (Custom_SQL_Exception $e) {
            return array($where, $joins, $e->getMessage());
        }
        return array($where, $extra.$joins, null);
    }

    function custom_sql_checker() {
        global $db;
        $extras = array_keys(custom_sql_table_options());
        $tables = array();
    // MythTV's own query already includes record, so it can't be added again
        foreach (array_merge(array('program', 'channel', 'record'), $extras) as $table)
            $tables[$table] = array_map('strtolower', $db->query_list("SHOW COLUMNS FROM `$table`"));
        return new Custom_SQL_Check($tables, $extras,
                                    array_merge(...array_values(custom_sql_functions())),
                                    array_merge(...array_values(custom_sql_keywords())),
                                    custom_sql_all_tables());
    }

    function custom_sql_print_tables() {
        global $db;
        foreach (array_merge(array('program', 'channel'), array_keys(custom_sql_table_options()), array('record')) as $table) {
            echo '<tr valign="top"><td><b>', $table, '</b>',
                 $table === 'record' ? '<br>('.t('only inside a subquery').')' : '', '</td><td>',
                 html_entities(implode(', ', $db->query_list("SHOW COLUMNS FROM `$table`"))), '</td></tr>';
        }
    }

    define('custom_sql_test_seconds', 5);

/**
 * Run the submitted power search, and print the matches as an HTML fragment
 **/
    function custom_sql_print_test($schedule, $limit = 200) {
        global $db;
        $fail = function ($message) {
            echo '<p><b>', nl2br(html_entities($message)), '</b></p>';
        };
        list($where, $tables, $problem) = custom_sql_from_post($schedule);
        if (!preg_match('/\S/', $where))
            return $fail(t('Enter a search phrase to test.'));
        if ($problem)
            return $fail($problem);
        $db->disable_fatal_errors();
        if (stripos($db->server_info(), 'mariadb') !== false)
            $db->query('SET SESSION max_statement_time = '.custom_sql_test_seconds);
        else
            $db->query('SET SESSION max_execution_time = '.(custom_sql_test_seconds * 1000));
        $db->query('START TRANSACTION READ ONLY');
        $db->error(false);
        $matches = $db->query_list_assoc(
            'SELECT DISTINCT program.chanid, UNIX_TIMESTAMP(program.starttime) AS start_ts
               FROM program, channel'.str_replace('?', '\\?', $tables).'
              WHERE program.chanid = channel.chanid
                AND program.manualid = 0
                AND program.endtime > NOW()
                AND channel.visible > 0
                AND channel.deleted IS NULL
                AND ('.str_replace('?', '\\?', $where).')
           ORDER BY start_ts, program.chanid
              LIMIT '.($limit + 1));
        $error = $db->err;
        $errno = $db->errno;
        $db->query('COMMIT');
        if (in_array($errno, array(1969, 3024)))
            $error = t('The query took longer than $1 seconds. Check that every table is linked to the program in your search phrase.',
                       custom_sql_test_seconds);
        $db->enable_fatal_errors();
        $db->error(false);
        $added = array_intersect_key(custom_sql_table_options(), array_flip(preg_split('/\W+/', strtolower($tables))));
        if ($added) {
            echo '<p>', t('Extra tables used:');
            foreach ($added as $table => $link)
                echo '<br>', t('$1 - usually linked with $2', "<b>$table</b>", '<code>'.html_entities($link).'</code>');
            echo '</p>';
        }
        if (!is_array($matches))
            return $fail(t('There is an error in your query:')."\n\n".$error);
        if (!$matches) {
            echo '<p>', t('No matching programs found.'), '</p>';
            return;
        }
        $more    = count($matches) > $limit;
        $matches = array_slice($matches, 0, $limit);
        $args    = array();
        foreach ($matches as $match) {
            $args[] = (int)$match['chanid'];
            $args[] = (int)$match['start_ts'];
        }
    // Load the details separately, so custom SQL can't print data from other tables
        $shows = $db->query_list_assoc(
            'SELECT program.title, program.subtitle, program.description, program.category,
                    UNIX_TIMESTAMP(program.starttime) AS start_ts,
                    UNIX_TIMESTAMP(program.endtime)   AS end_ts,
                    channel.channum, channel.callsign
               FROM program
         INNER JOIN channel ON channel.chanid = program.chanid
              WHERE program.manualid = 0
                AND ('.implode(' OR ', array_fill(0, count($matches),
                        '(program.chanid = ? AND program.starttime = FROM_UNIXTIME(?))')).')
           ORDER BY program.starttime, program.chanid',
            $args);
        $start_format = _or($_SESSION['date_search2'] ?? null, 'Y-m-d, H:i');
        $end_format   = _or($_SESSION['time_format2'] ?? null, 'H:i');
        echo '<p>', $more ? t('Showing the first $1 upcoming matches; there are more.', $limit)
                          : t('Upcoming matches: $1', count($shows)), '</p>',
             '<table class="list small" width="100%" border="0" cellpadding="4" cellspacing="2">',
             '<tr class="menu">';
        foreach (array('Airtime', 'Channel', 'Title', 'Subtitle', 'Category', 'Description') as $heading)
            echo '<th align="left">', t($heading), '</th>';
        echo '</tr>';
        foreach ($shows as $show) {
            $cells = array(
                date($start_format, (int)$show['start_ts']).' - '.date($end_format, (int)$show['end_ts']),
                $show['channum'].' '.$show['callsign'],
                $show['title'], $show['subtitle'], $show['category'], $show['description']);
            echo '<tr valign="top">';
            foreach ($cells as $cell)
                echo '<td>', html_entities($cell), '</td>';
            echo '</tr>';
        }
        echo '</table>';
    }

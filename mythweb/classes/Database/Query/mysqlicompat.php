<?php
/**
 * This file was originally written by Chris Petersen for several different open
 * source projects.  It is distrubuted under the GNU General Public License.
 * I (Chris Petersen) have also granted a special LGPL license for this code to
 * several companies I do work for on the condition that these companies will
 * release any changes to this back to me and the open source community as GPL,
 * thus continuing to improve the open source version of the library.  If you
 * would like to inquire about the status of this arrangement, please contact
 * me personally.
 *
 * ---
 *
 * Query handler for the "compatible" version of the improved MySQL engine.
 * This is also the parent class for the full/expanded mysqli query object,
 * since many of the routines are shared between them.
 *
 * @copyright   Silicon Mechanics
 * @license     GPL
 *
 * @package     MythWeb
 * @subpackage  Database
 *
 * @uses        Database.php
 * @uses        Database_mysqlicompat.php
 * @uses        Database_Query.php
 *
 **/

/**
 * The basic mysqli database query type.
 **/
class Database_Query_mysqlicompat extends Database_Query {

    /** The current prepared statement handle */
    public ?\mysqli_stmt $stmt = null;

    /**
     * Constructor.  Splits $query at ? placeholders, keeping escaped \? in place.
     */
    public function __construct(Database $db, string $query) {
        parent::__construct($db, $query);
        if ($this->num_args_needed > 0) {
            $parts   = preg_split('/(\\\\?\\?)/', $query, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$query];
            $chunks  = [];
            $current = '';
            foreach ($parts as $part) {
                if ($part === '?') {
                    $chunks[] = $current;
                    $current  = '';
                }
                elseif ($part === '\\?') {
                    $current .= '?';
                }
                else {
                    $current .= $part;
                }
            }
            $chunks[]    = $current;
            $this->query = $chunks;
        }
    }

    /**
     * Query string with ? placeholders for mysqli_prepare()
     */
    protected function placeholder_sql(): string {
        return implode('?', $this->query);
    }

    /**
     * bind_param type for a value
     */
    protected static function bind_type(mixed $arg): string {
        if (is_int($arg) || is_bool($arg)) return 'i';
        if (is_float($arg))                return 'd';
        return 's';
    }

    /**
     * Query string with arguments filled in, for debug output only
     */
    protected function debug_sql(array $args): string {
        $out = '';
        foreach ($this->query as $i => $part) {
            $out .= $part;
            if (array_key_exists($i, $args)) {
                $arg  = $args[$i];
                $out .= is_null($arg) ? 'NULL' : "'" . addslashes((string)$arg) . "'";
            }
        }
        return $out;
    }

    /**
     * Executes the query that was previously passed to the constructor.
     *
     * @param mixed ...$args Query arguments to bind to ? placeholders in $query
     */
    public function execute(...$args): void {
        // Process sub-arrays, etc.
        $args = array_values(Database::smart_args($args));

        // Check if enough arguments were passed in
        if (count($args) !== $this->num_args_needed) {
            trigger_error(static::class . ' called with ' . count($args) . " arguments, but requires {$this->num_args_needed}.", E_USER_ERROR);
        }

        // Finish any previous statements
        $this->finish();

        if (!$this->dbh) {
            $this->db->error();
            trigger_error($this->db->error, E_USER_ERROR);
            return;
        }

        $this->insert_id = $this->affected_rows = $this->num_rows = null;
        $this->native_types = false;

        if ($this->num_args_needed === 0) {
            // Perform the query
            $this->last_query = $this->query[0] ?? '';
            $this->sh = mysqli_query($this->dbh, $this->last_query);
            if (is_bool($this->sh)) {
                $this->insert_id     = mysqli_insert_id($this->dbh);
                $this->affected_rows = mysqli_affected_rows($this->dbh);
            }
        }
        else {
            $this->last_query = $this->debug_sql($args);
            $this->sh = false;

            // Prepare the query and bind in the arguments
            $this->stmt = mysqli_prepare($this->dbh, $this->placeholder_sql()) ?: null;
            if ($this->stmt) {
                $types  = '';
                $values = [];
                foreach ($args as $arg) {
                    $types   .= self::bind_type($arg);
                    $values[] = is_bool($arg) ? (int)$arg : $arg;
                }
                if (mysqli_stmt_bind_param($this->stmt, $types, ...$values)
                        && mysqli_stmt_execute($this->stmt)) {
                    $result = mysqli_stmt_get_result($this->stmt);
                    if ($result instanceof \mysqli_result) {
                        $this->sh           = $result;
                        $this->native_types = true;
                    }
                    elseif (mysqli_stmt_errno($this->stmt) === 0) {
                        $this->sh            = true;
                        $this->insert_id     = mysqli_stmt_insert_id($this->stmt);
                        $this->affected_rows = mysqli_stmt_affected_rows($this->stmt);
                    }
                }
            }
        }

        // Cache metadata
        if ($this->sh instanceof \mysqli_result) {
            $this->num_rows = mysqli_num_rows($this->sh);
        }

        // Check warnings and store them
        $this->warnings = [];
        if (mysqli_warning_count($this->dbh)) {
            if ($wsh = mysqli_query($this->dbh, 'SHOW WARNINGS')) {
                while ($row = mysqli_fetch_row($wsh)) {
                    $this->warnings[] = ['#' => $row[1], 'MSG' => $row[2]];
                }
                mysqli_free_result($wsh);
                global $_DEBUG;
                $_DEBUG['Database Warnings'][] = [
                    'Query'    => $this->last_query,
                    'Warnings' => $this->warnings
                ];
            }
        }

        if ($this->sh === false) {
            $errno = $this->stmt ? mysqli_stmt_errno($this->stmt) : mysqli_errno($this->dbh);
            $error = $this->stmt ? mysqli_stmt_error($this->stmt) : mysqli_error($this->dbh);
            if ($this->db->fatal_errors) {
                trigger_error("SQL Error: $error [#$errno]", E_USER_ERROR);
            }
            else {
                $this->db->error();
            }
        }
    }

    /** Whether the current result came from a prepared statement */
    protected bool $native_types = false;

    /**
     * Return numeric values as strings, like mysqli_query() does
     */
    protected function stringify(?array $row): ?array {
        if ($row === null || !$this->native_types) return $row;
        foreach ($row as $k => $v) {
            if (is_int($v) || is_float($v)) $row[$k] = (string)$v;
        }
        return $row;
    }

    public function fetch_col(): mixed {
        if (!($this->sh instanceof \mysqli_result)) return null;
        $row = $this->stringify(mysqli_fetch_row($this->sh) ?: null);
        return $row[0] ?? null;
    }

    public function fetch_cols(): array {
        $return = [];
        while (($col = $this->fetch_col()) !== null) {
            $return[] = $col;
        }
        return $return;
    }

    public function fetch_row(): ?array {
        if (!($this->sh instanceof \mysqli_result)) return null;
        return $this->stringify(mysqli_fetch_row($this->sh) ?: null);
    }

    public function fetch_assoc(): ?array {
        if (!($this->sh instanceof \mysqli_result)) return null;
        return $this->stringify(mysqli_fetch_assoc($this->sh) ?: null);
    }

    public function fetch_array(int $result_type = MYSQLI_BOTH): array|false|null {
        if (!($this->sh instanceof \mysqli_result)) return null;
        $row = mysqli_fetch_array($this->sh, $result_type);
        return is_array($row) ? $this->stringify($row) : $row;
    }

    public function fetch_object(): ?object {
        if (!($this->sh instanceof \mysqli_result)) return null;
        $result = mysqli_fetch_object($this->sh);
        if (!$result) return null;
        if ($this->native_types) {
            foreach (get_object_vars($result) as $k => $v) {
                if (is_int($v) || is_float($v)) $result->$k = (string)$v;
            }
        }
        return $result;
    }

    public function data_seek(int $row_number): bool {
        return $this->sh instanceof \mysqli_result && mysqli_data_seek($this->sh, $row_number);
    }

    public function num_rows(): int {
        return (int) $this->num_rows;
    }

    public function affected_rows(): int {
        return (int) $this->affected_rows;
    }

    public function insert_id(): int|string {
        return $this->insert_id ?? 0;
    }

    /**
     * Free memory and reset handle
     */
    public function finish(): void {
        if (isset($this->sh) && $this->sh instanceof \mysqli_result) {
            mysqli_free_result($this->sh);
        }
        $this->sh = null;
        if ($this->stmt) {
            mysqli_stmt_close($this->stmt);
            $this->stmt = null;
        }
    }

    public function __destruct() {
        $this->finish();
    }
}

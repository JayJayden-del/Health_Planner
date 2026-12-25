<?php

declare(strict_types=1);

class DatabaseException extends RuntimeException
{
}

final class DatabaseUniqueViolation extends DatabaseException
{
}

final class OracleDatabase
{
    /** @var resource */
    private $connection;
    private bool $inTransaction = false;

    /**
     * @param resource $connection
     */
    public function __construct($connection)
    {
        $this->connection = $connection;
    }

    public function __destruct()
    {
        if (is_resource($this->connection)) {
            @oci_close($this->connection);
        }
    }

    public function beginTransaction(): void
    {
        $this->inTransaction = true;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    public function commit(): void
    {
        $ok = @oci_commit($this->connection);
        $this->inTransaction = false;
        if (!$ok) {
            $this->throwError($this->connection);
        }
    }

    public function rollBack(): void
    {
        $ok = @oci_rollback($this->connection);
        $this->inTransaction = false;
        if (!$ok) {
            $this->throwError($this->connection);
        }
    }

    public function queryAll(string $sql, array $params = []): array
    {
        $stmt = $this->prepareAndExecute($sql, $params, OCI_DEFAULT);
        try {
            $rows = [];
            while (($row = oci_fetch_array($stmt, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS)) !== false) {
                $rows[] = array_change_key_case($row, CASE_LOWER);
            }
            return $rows;
        } finally {
            oci_free_statement($stmt);
        }
    }

    public function queryRow(string $sql, array $params = []): ?array
    {
        $stmt = $this->prepareAndExecute($sql, $params, OCI_DEFAULT);
        try {
            $row = oci_fetch_array($stmt, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS);
            return $row === false ? null : array_change_key_case($row, CASE_LOWER);
        } finally {
            oci_free_statement($stmt);
        }
    }

    public function queryScalar(string $sql, array $params = []): ?string
    {
        $stmt = $this->prepareAndExecute($sql, $params, OCI_DEFAULT);
        try {
            $row = oci_fetch_array($stmt, OCI_NUM | OCI_RETURN_NULLS | OCI_RETURN_LOBS);
            if ($row === false || !array_key_exists(0, $row) || $row[0] === null) {
                return null;
            }
            return (string) $row[0];
        } finally {
            oci_free_statement($stmt);
        }
    }

    public function execute(string $sql, array $params = []): int
    {
        $mode = $this->inTransaction ? OCI_NO_AUTO_COMMIT : OCI_COMMIT_ON_SUCCESS;
        $stmt = $this->prepareAndExecute($sql, $params, $mode);
        try {
            return oci_num_rows($stmt);
        } finally {
            oci_free_statement($stmt);
        }
    }

    public function callCursor(string $procedureSql, array $params = [], string $cursorBind = ':cursor'): array
    {
        $stmt = @oci_parse($this->connection, $procedureSql);
        if ($stmt === false) {
            $this->throwError($this->connection);
        }
        $cursor = @oci_new_cursor($this->connection);
        if ($cursor === false) {
            oci_free_statement($stmt);
            $this->throwError($this->connection);
        }

        $bound = [];
        $lobs = [];
        try {
            $this->bindParams($stmt, $params, $bound, $lobs);
            if (!@oci_bind_by_name($stmt, $cursorBind, $cursor, -1, OCI_B_CURSOR)) {
                $this->throwError($stmt);
            }
            if (!@oci_execute($stmt, OCI_DEFAULT)) {
                $this->throwError($stmt);
            }
            if (!@oci_execute($cursor, OCI_DEFAULT)) {
                $this->throwError($cursor);
            }
            $rows = [];
            while (($row = oci_fetch_array($cursor, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS)) !== false) {
                $rows[] = array_change_key_case($row, CASE_LOWER);
            }
            return $rows;
        } finally {
            foreach ($lobs as $lob) {
                @$lob->free();
            }
            oci_free_statement($cursor);
            oci_free_statement($stmt);
        }
    }

    /**
     * @return resource
     */
    private function prepareAndExecute(string $sql, array $params, int $mode)
    {
        $stmt = @oci_parse($this->connection, $sql);
        if ($stmt === false) {
            $this->throwError($this->connection);
        }

        $bound = [];
        $lobs = [];
        try {
            $this->bindParams($stmt, $params, $bound, $lobs);
            if (!@oci_execute($stmt, $mode)) {
                $this->throwError($stmt);
            }
            foreach ($lobs as $lob) {
                @$lob->free();
            }
            return $stmt;
        } catch (Throwable $error) {
            foreach ($lobs as $lob) {
                @$lob->free();
            }
            oci_free_statement($stmt);
            throw $error;
        }
    }

    /**
     * @param resource $stmt
     */
    private function bindParams($stmt, array $params, array &$bound, array &$lobs): void
    {
        foreach ($params as $key => $value) {
            $name = is_int($key) ? ':p' . ($key + 1) : (str_starts_with($key, ':') ? $key : ':' . $key);
            if ($value === null) {
                $bound[$name] = null;
                if (!@oci_bind_by_name($stmt, $name, $bound[$name], -1)) {
                    $this->throwError($stmt);
                }
                continue;
            }
            $stringValue = (string) $value;
            if (strlen($stringValue) > 3500) {
                $lob = @oci_new_descriptor($this->connection, OCI_D_LOB);
                if ($lob === false || !@$lob->writeTemporary($stringValue, OCI_TEMP_CLOB)) {
                    $this->throwError($this->connection);
                }
                $lobs[] = $lob;
                if (!@oci_bind_by_name($stmt, $name, $lob, -1, SQLT_CLOB)) {
                    $this->throwError($stmt);
                }
                continue;
            }
            $bound[$name] = $stringValue;
            if (!@oci_bind_by_name($stmt, $name, $bound[$name], -1)) {
                $this->throwError($stmt);
            }
        }
    }

    /**
     * @param resource|null $resource
     */
    private function throwError($resource = null): never
    {
        $error = $resource !== null ? oci_error($resource) : oci_error();
        $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
        $message = is_array($error) ? (string) ($error['message'] ?? 'Oracle database error.') : 'Oracle database error.';

        if ($code === 1) {
            throw new DatabaseUniqueViolation($message, $code);
        }
        throw new DatabaseException($message, $code);
    }
}

function connectDatabase(): OracleDatabase
{
    if (!function_exists('oci_new_connect')) {
        throw new DatabaseException('Oracle OCI8 extension is not loaded.');
    }

    $localFile = __DIR__ . '/database.local.ini';
    $local = is_file($localFile) ? parse_ini_file($localFile, false, INI_SCANNER_RAW) : [];

    if ($local === false) {
        throw new DatabaseException('Invalid local database configuration.');
    }

    $setting = static function (string $key, string $default = '') use ($local): string {
        $value = getenv($key);
        return $value === false ? ($local[$key] ?? $default) : $value;
    };

    $host = $setting('DB_HOST', '127.0.0.1');
    $port = $setting('DB_PORT', '1521');
    $service = $setting('DB_SERVICE', 'FREEPDB1');
    $schema = strtoupper($setting('DB_SCHEMA', 'HEALTH_PLANNER'));
    $user = $setting('DB_USER', 'HEALTH_PLANNER_APP');
    $password = $setting('DB_PASSWORD');

    if ($password === '' || !preg_match('/\A[A-Z][A-Z0-9_$#]{0,127}\z/', $schema)) {
        throw new DatabaseException('Database credentials are missing or invalid.');
    }

    $connectionString = sprintf('//%s:%s/%s', $host, $port, $service);
    $connection = @oci_new_connect($user, $password, $connectionString, 'AL32UTF8');
    if ($connection === false) {
        $error = oci_error();
        $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
        $message = is_array($error) ? (string) ($error['message'] ?? 'Could not connect to Oracle.') : 'Could not connect to Oracle.';
        throw new DatabaseException($message, $code);
    }

    $db = new OracleDatabase($connection);
    $db->execute('ALTER SESSION SET CURRENT_SCHEMA = ' . $schema);
    return $db;
}

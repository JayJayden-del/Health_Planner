<?php

declare(strict_types=1);

// Oracle 데이터베이스 공통 예외 (public/index.php에서 503 응답 처리용)
class DatabaseException extends RuntimeException
{
}

// Oracle 고유 제약 위반(ORA-00001) 전용 예외 (이메일·아이디 중복 판별에 사용)
final class DatabaseUniqueViolation extends DatabaseException
{
}

/**
 * OCI8 기반 Oracle Database 연결 래퍼.
 * - 모든 조회 결과의 컬럼 키를 소문자로 정규화한다.
 * - 3,500바이트 초과 문자열은 임시 CLOB으로 자동 바인딩한다.
 * - 트랜잭션 외부 DML은 즉시 커밋하고, 트랜잭션 내부에서는 명시적 commit/rollBack을 따른다.
 */
final class OracleDatabase
{
    /** @var resource */
    private $connection;
    private bool $inTransaction = false;

    /**
     * @param resource $connection oci_new_connect()가 반환한 연결 리소스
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

    // 이후 execute() 호출이 자동 커밋되지 않도록 트랜잭션 모드로 전환한다.
    public function beginTransaction(): void
    {
        $this->inTransaction = true;
    }

    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    // 현재 트랜잭션 변경 사항을 커밋한다.
    public function commit(): void
    {
        $ok = @oci_commit($this->connection);
        $this->inTransaction = false;
        if (!$ok) {
            $this->throwError($this->connection);
        }
    }

    // 현재 트랜잭션 변경 사항을 롤백한다.
    public function rollBack(): void
    {
        $ok = @oci_rollback($this->connection);
        $this->inTransaction = false;
        if (!$ok) {
            $this->throwError($this->connection);
        }
    }

    // SELECT 결과를 소문자 키 연관 배열 목록으로 반환한다 (CLOB은 문자열로 자동 변환).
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

    // SELECT 결과의 첫 번째 행을 반환하고, 결과가 없으면 null을 반환한다.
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

    // SELECT 결과 첫 행·첫 컬럼의 단일 문자열 값을 반환한다.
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

    // INSERT/UPDATE/DELETE/MERGE 문을 실행하고 영향받은 행 수를 반환한다.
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

    // OUT SYS_REFCURSOR를 반환하는 Oracle 저장 프로시저를 호출해 전체 행을 반환한다.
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
     * SQL을 파싱하고 매개변수를 바인딩한 뒤 실행한다.
     *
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
     * 정수 키는 :p1, :p2 형태로, 문자열 키는 :name 형태로 안전하게 바인딩한다.
     * oci_bind_by_name은 참조 바인딩이므로 $bound 배열 슬롯에 값을 고정한다.
     *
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
            // 표준 Oracle SQL VARCHAR2 4,000바이트 제한을 넘는 한글 본문은 임시 CLOB으로 바인딩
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
     * OCI 오류를 읽어 ORA-00001은 DatabaseUniqueViolation으로, 나머지는 DatabaseException으로 변환한다.
     *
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

/**
 * 환경 변수 또는 config/database.local.ini 설정으로 Oracle(FREEPDB1)에 AL32UTF8 연결을 연다.
 * 연결 직후 CURRENT_SCHEMA를 설정해 앱 계정이 스키마 접두어 없이 테이블·프로시저에 접근하도록 한다.
 */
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

    // 스키마명은 식별자 형식만 허용해 ALTER SESSION 구문 주입을 방지한다.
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

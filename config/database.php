<?php
// PHP 코드가 시작됨을 알리는 태그입니다.

// 엄격한 타입 검사 모드를 켭니다.
// 예: string을 받는 함수에 int를 넘기면 자동 변환하지 않고 바로 TypeError를 냅니다.
declare(strict_types=1);

// Oracle DB 작업 중 발생하는 일반 오류를 표현하는 사용자 정의 예외 클래스입니다.
// PHP 기본 RuntimeException을 상속(extends)하므로 catch (RuntimeException)으로 한꺼번에 잡을 수 있습니다.
class DatabaseException extends RuntimeException
{
}

// Oracle 고유 제약 위반(ORA-00001: 이미 같은 이메일/아이디가 있음)만 구분하기 위한 예외 클래스입니다.
// final은 다른 클래스가 이 클래스를 더 이상 상속할 수 없도록 막는 키워드입니다.
final class DatabaseUniqueViolation extends DatabaseException
{
}

/**
 * OCI8(Oracle용 PHP 확장)을 감싸서 쓰기 편하게 만든 DB 래퍼 클래스입니다.
 */
final class OracleDatabase
{
    // private: 이 클래스 내부에서만 접근할 수 있는 프로퍼티입니다.
    /** @var resource */
    private $connection; // oci_new_connect()가 돌려준 실제 Oracle 연결 리소스
    private bool $inTransaction = false; // 현재 트랜잭션이 열려 있는지 여부 (기본값 false)

    // 생성자(__construct): new OracleDatabase($connection) 호출 시 자동으로 실행됩니다.
    /**
     * @param resource $connection
     */
    public function __construct($connection)
    {
        // $this는 현재 객체 자신을 가리키며, -> 는 객체의 프로퍼티/메서드에 접근하는 연산자입니다.
        $this->connection = $connection;
    }

    // 소멸자(__destruct): 이 객체가 메모리에서 해제될 때(요청 종료 등) 자동으로 실행됩니다.
    public function __destruct()
    {
        // 연결이 아직 열려 있는 유효한 리소스라면 안전하게 닫습니다.
        // 함수 앞의 @는 경고가 화면에 그대로 출력되지 않도록 억제하는 PHP 연산자입니다.
        if (is_resource($this->connection)) {
            @oci_close($this->connection);
        }
    }

    // 트랜잭션 시작: 이후 execute() 호출이 자동 커밋되지 않도록 플래그를 true로 바꿉니다.
    public function beginTransaction(): void
    {
        $this->inTransaction = true;
    }

    // 현재 트랜잭션 진행 중인지 boolean(true/false)으로 반환합니다.
    public function inTransaction(): bool
    {
        return $this->inTransaction;
    }

    // 트랜잭션 커밋: 모아둔 변경 사항을 Oracle DB에 최종 반영합니다.
    public function commit(): void
    {
        $ok = @oci_commit($this->connection); // 커밋 시도 (성공 true / 실패 false)
        $this->inTransaction = false;        // 트랜잭션 상태 종료
        if (!$ok) {                          // 커밋에 실패했다면
            $this->throwError($this->connection); // Oracle 오류 내용을 예외로 던짐
        }
    }

    // 트랜잭션 롤백: 모아둔 변경 사항을 모두 취소하고 원상 복구합니다.
    public function rollBack(): void
    {
        $ok = @oci_rollback($this->connection); // 롤백 시도
        $this->inTransaction = false;           // 트랜잭션 상태 종료
        if (!$ok) {                             // 롤백 실패 시 예외 발생
            $this->throwError($this->connection);
        }
    }

    // SELECT 쿼리 결과를 배열(여러 행)로 모두 가져옵니다.
    // array $params = [] 는 매개변수를 생략하면 빈 배열을 기본값으로 쓴다는 뜻입니다.
    public function queryAll(string $sql, array $params = []): array
    {
        // SQL 파싱 + 바인딩 + 실행을 공통 헬퍼에 위임합니다. (OCI_DEFAULT: 조회용 기본 모드)
        $stmt = $this->prepareAndExecute($sql, $params, OCI_DEFAULT);
        try {
            $rows = []; // 결과 행들을 담을 빈 배열을 준비합니다.
            // oci_fetch_array()로 한 행씩 끝(false)까지 반복해서 꺼냅니다.
            // - OCI_ASSOC: 컬럼 이름을 키로 하는 연관 배열로 반환
            // - OCI_RETURN_NULLS: 값이 NULL인 컬럼도 배열 키에 포함
            // - OCI_RETURN_LOBS: CLOB(긴 글)을 객체가 아닌 일반 문자열로 바로 반환
            while (($row = oci_fetch_array($stmt, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS)) !== false) {
                // Oracle은 컬럼명을 대문자(ID, NAME)로 돌려주므로 PHP에서 쓰기 편하게 소문자(id, name)로 통일합니다.
                $rows[] = array_change_key_case($row, CASE_LOWER);
            }
            return $rows; // 완성된 전체 행 배열을 반환합니다.
        } finally {
            // finally 블록은 성공/예외 여부와 상관없이 항상 실행되어 Oracle 문장 메모리를 해제합니다.
            oci_free_statement($stmt);
        }
    }

    // SELECT 쿼리 결과에서 첫 번째 행 1개만 가져옵니다.
    // 반환 타입 앞의 ?array는 "배열(array) 또는 null을 반환할 수 있다"는 Nullable 타입 표기입니다.
    public function queryRow(string $sql, array $params = []): ?array
    {
        $stmt = $this->prepareAndExecute($sql, $params, OCI_DEFAULT);
        try {
            // 첫 번째 행만 1번 꺼냅니다. 조회 결과가 없으면 false가 돌아옵니다.
            $row = oci_fetch_array($stmt, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS);
            // 삼항 연산자(조건 ? 참값 : 거짓값): 행이 없으면 null, 있으면 키를 소문자로 바꾼 배열 반환
            return $row === false ? null : array_change_key_case($row, CASE_LOWER);
        } finally {
            oci_free_statement($stmt); // 사용 끝난 statement 리소스 해제
        }
    }

    // SELECT 결과에서 첫 번째 행·첫 번째 컬럼 값 1개만 문자열로 가져옵니다. (예: COUNT(*), SELECT 1)
    public function queryScalar(string $sql, array $params = []): ?string
    {
        $stmt = $this->prepareAndExecute($sql, $params, OCI_DEFAULT);
        try {
            // OCI_NUM은 0, 1, 2 같은 숫자 인덱스로 행을 가져옵니다.
            $row = oci_fetch_array($stmt, OCI_NUM | OCI_RETURN_NULLS | OCI_RETURN_LOBS);
            // 행이 없거나 0번 컬럼이 null이면 null을 반환합니다.
            if ($row === false || !array_key_exists(0, $row) || $row[0] === null) {
                return null;
            }
            return (string) $row[0]; // (string) 캐스팅으로 확실히 문자열 타입으로 변환해 반환
        } finally {
            oci_free_statement($stmt);
        }
    }

    // INSERT, UPDATE, DELETE, MERGE 등 데이터를 바꾸는 SQL을 실행하고 영향받은 행 수(int)를 반환합니다.
    public function execute(string $sql, array $params = []): int
    {
        // 트랜잭션 안이면 커밋을 미루고(OCI_NO_AUTO_COMMIT), 아니면 즉시 커밋(OCI_COMMIT_ON_SUCCESS)합니다.
        $mode = $this->inTransaction ? OCI_NO_AUTO_COMMIT : OCI_COMMIT_ON_SUCCESS;
        $stmt = $this->prepareAndExecute($sql, $params, $mode);
        try {
            return oci_num_rows($stmt); // 추가/수정/삭제된 행 개수를 반환
        } finally {
            oci_free_statement($stmt);
        }
    }

    // OUT SYS_REFCURSOR를 돌려주는 Oracle 저장 프로시저(예: sp_list_food_items)를 실행해 결과를 배열로 받습니다.
    public function callCursor(string $procedureSql, array $params = [], string $cursorBind = ':cursor'): array
    {
        // 1) 프로시저 호출 블록(BEGIN ... END;)을 파싱합니다.
        $stmt = @oci_parse($this->connection, $procedureSql);
        if ($stmt === false) {
            $this->throwError($this->connection);
        }
        // 2) Oracle 프로시저의 OUT 커서를 받아올 빈 커서 리소스를 생성합니다.
        $cursor = @oci_new_cursor($this->connection);
        if ($cursor === false) {
            oci_free_statement($stmt);
            $this->throwError($this->connection);
        }

        $bound = []; // 바인딩 변수 참조를 유지할 배열
        $lobs = [];  // 임시 CLOB 리소스를 추적할 배열
        try {
            // 3) 추가 입력 매개변수가 있으면 바인딩합니다.
            $this->bindParams($stmt, $params, $bound, $lobs);
            // 4) ':cursor' 자리에 Oracle 커서 리소스를 OCI_B_CURSOR 타입으로 바인딩합니다.
            if (!@oci_bind_by_name($stmt, $cursorBind, $cursor, -1, OCI_B_CURSOR)) {
                $this->throwError($stmt);
            }
            // 5) 프로시저를 실행합니다. (이 시점에 프로시저가 커서를 OPEN합니다.)
            if (!@oci_execute($stmt, OCI_DEFAULT)) {
                $this->throwError($stmt);
            }
            // 6) 프로시저가 열어둔 커서를 실행해 행을 읽을 준비를 합니다.
            if (!@oci_execute($cursor, OCI_DEFAULT)) {
                $this->throwError($cursor);
            }
            // 7) 커서에서 한 행씩 끝까지 읽어 소문자 키 배열로 모읍니다.
            $rows = [];
            while (($row = oci_fetch_array($cursor, OCI_ASSOC | OCI_RETURN_NULLS | OCI_RETURN_LOBS)) !== false) {
                $rows[] = array_change_key_case($row, CASE_LOWER);
            }
            return $rows;
        } finally {
            // 임시 LOB, 커서, 문장 리소스를 순서대로 모두 정리합니다.
            foreach ($lobs as $lob) {
                @$lob->free();
            }
            oci_free_statement($cursor);
            oci_free_statement($stmt);
        }
    }

    // 내부 전용(private): SQL 파싱 → 바인딩 → 실행까지 공통 처리하는 헬퍼입니다.
    /**
     * @return resource
     */
    private function prepareAndExecute(string $sql, array $params, int $mode)
    {
        // SQL 문장을 Oracle 실행 계획용 핸들로 파싱합니다.
        $stmt = @oci_parse($this->connection, $sql);
        if ($stmt === false) {
            $this->throwError($this->connection);
        }

        $bound = [];
        $lobs = [];
        try {
            $this->bindParams($stmt, $params, $bound, $lobs); // 값들을 안전하게 바인딩
            if (!@oci_execute($stmt, $mode)) {                // SQL 실행
                $this->throwError($stmt);                     // 실패 시 Oracle 오류 예외 발생
            }
            // 실행이 끝난 임시 CLOB 디스크립터는 바로 해제합니다.
            foreach ($lobs as $lob) {
                @$lob->free();
            }
            return $stmt; // 호출자(queryAll, execute 등)가 결과를 읽을 수 있게 stmt 반환
        } catch (Throwable $error) {
            // 실행 도중 예외가 나면 리소스가 누수되지 않도록 정리한 뒤 예외를 다시 던집니다.
            foreach ($lobs as $lob) {
                @$lob->free();
            }
            oci_free_statement($stmt);
            throw $error;
        }
    }

    // 내부 전용(private): SQL 인젝션을 막기 위해 사용자 입력값을 자리표시자(:p1, :p2 등)에 안전하게 묶어줍니다.
    // 매개변수 앞의 &는 "참조 전달"로, 함수 안에서 $bound/$lobs에 넣은 내용이 호출자 배열에도 그대로 유지됩니다.
    /**
     * @param resource $stmt
     */
    private function bindParams($stmt, array $params, array &$bound, array &$lobs): void
    {
        foreach ($params as $key => $value) {
            // 배열 키가 숫자(0, 1, 2)면 ':p1', ':p2', ':p3' 이름으로 자동 변환합니다.
            // 문자열 키면 앞에 ':'가 없을 때만 붙여줍니다.
            $name = is_int($key) ? ':p' . ($key + 1) : (str_starts_with($key, ':') ? $key : ':' . $key);
            if ($value === null) {
                // NULL 값은 그대로 null로 바인딩합니다.
                $bound[$name] = null;
                if (!@oci_bind_by_name($stmt, $name, $bound[$name], -1)) {
                    $this->throwError($stmt);
                }
                continue; // 다음 매개변수로 넘어감
            }
            $stringValue = (string) $value;
            // Oracle 표준 VARCHAR2 바인딩 한계(4,000바이트)를 넘는 긴 문자열(예: 한글 2,000자 문의)은 임시 CLOB으로 바인딩합니다.
            if (strlen($stringValue) > 3500) {
                $lob = @oci_new_descriptor($this->connection, OCI_D_LOB);
                if ($lob === false || !@$lob->writeTemporary($stringValue, OCI_TEMP_CLOB)) {
                    $this->throwError($this->connection);
                }
                $lobs[] = $lob; // 나중에 free()할 수 있도록 목록에 기록
                if (!@oci_bind_by_name($stmt, $name, $lob, -1, SQLT_CLOB)) {
                    $this->throwError($stmt);
                }
                continue;
            }
            // 일반 문자열은 $bound[$name]에 고정한 뒤 바인딩합니다.
            // (반복문 지역 변수 $stringValue를 직접 바인딩하면 다음 반복에서 덮어씌워지는 버그가 생기기 때문입니다.)
            $bound[$name] = $stringValue;
            if (!@oci_bind_by_name($stmt, $name, $bound[$name], -1)) {
                $this->throwError($stmt);
            }
        }
    }

    // 내부 전용(private): Oracle 마지막 오류를 읽어 예외를 던집니다.
    // 반환 타입 never는 "이 함수는 정상 반환하지 않고 항상 예외를 던지거나 종료한다"는 PHP 8.1+ 표기입니다.
    /**
     * @param resource|null $resource
     */
    private function throwError($resource = null): never
    {
        $error = $resource !== null ? oci_error($resource) : oci_error();
        // ?? 는 Null 병합 연산자로, 왼쪽 값이 null/미정의일 때 오른쪽 기본값을 사용합니다.
        $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
        $message = is_array($error) ? (string) ($error['message'] ?? 'Oracle database error.') : 'Oracle database error.';

        // Oracle 오류 코드 1번(ORA-00001)은 UNIQUE 제약 위반이므로 전용 예외를 던집니다.
        if ($code === 1) {
            throw new DatabaseUniqueViolation($message, $code);
        }
        throw new DatabaseException($message, $code);
    }
}

// 앱 전체에서 Oracle DB에 접속할 때 호출하는 진입 함수입니다.
function connectDatabase(): OracleDatabase
{
    // PHP에 oci8 확장이 로드되어 있지 않으면 바로 예외를 발생시킵니다.
    if (!function_exists('oci_new_connect')) {
        throw new DatabaseException('Oracle OCI8 extension is not loaded.');
    }

    // __DIR__은 현재 파일(config/database.php)이 들어있는 폴더 경로(/.../config)입니다.
    // 문자열 이어붙이기에는 PHP에서 점(.) 연산자를 사용합니다.
    $localFile = __DIR__ . '/database.local.ini';
    // database.local.ini 파일이 있으면 INI 형식으로 읽고, 없으면 빈 배열을 사용합니다.
    $local = is_file($localFile) ? parse_ini_file($localFile, false, INI_SCANNER_RAW) : [];

    // INI 문법이 깨져 파싱에 실패하면 false가 돌아오므로 예외 처리합니다.
    if ($local === false) {
        throw new DatabaseException('Invalid local database configuration.');
    }

    // 클로저(익명 함수): 환경 변수가 있으면 우선 사용하고, 없으면 local.ini 값, 그것도 없으면 기본값을 반환합니다.
    // use ($local)은 바깥 변수 $local을 익명 함수 안으로 가져오는 PHP 문법입니다.
    $setting = static function (string $key, string $default = '') use ($local): string {
        $value = getenv($key);
        return $value === false ? ($local[$key] ?? $default) : $value;
    };

    // DB 접속에 필요한 설정값들을 읽어옵니다.
    $host = $setting('DB_HOST', '127.0.0.1');
    $port = $setting('DB_PORT', '1521');
    $service = $setting('DB_SERVICE', 'FREEPDB1');
    $schema = strtoupper($setting('DB_SCHEMA', 'HEALTH_PLANNER')); // 스키마명은 대문자로 정규화
    $user = $setting('DB_USER', 'HEALTH_PLANNER_APP');
    $password = $setting('DB_PASSWORD');

    // 비밀번호가 비어 있거나 스키마명에 허용되지 않은 문자가 있으면 접속을 거부합니다.
    if ($password === '' || !preg_match('/\A[A-Z][A-Z0-9_$#]{0,127}\z/', $schema)) {
        throw new DatabaseException('Database credentials are missing or invalid.');
    }

    // Oracle Easy Connect 문자열 생성 (예: //127.0.0.1:1521/FREEPDB1)
    $connectionString = sprintf('//%s:%s/%s', $host, $port, $service);
    // 한글이 깨지지 않도록 문자셋을 반드시 'AL32UTF8'로 지정해 새 연결을 엽니다.
    $connection = @oci_new_connect($user, $password, $connectionString, 'AL32UTF8');
    if ($connection === false) {
        $error = oci_error();
        $code = is_array($error) ? (int) ($error['code'] ?? 0) : 0;
        $message = is_array($error) ? (string) ($error['message'] ?? 'Could not connect to Oracle.') : 'Could not connect to Oracle.';
        throw new DatabaseException($message, $code);
    }

    // 연결을 래퍼 객체로 감싼 뒤, 기본 스키마를 HEALTH_PLANNER로 지정합니다.
    // 이렇게 하면 HEALTH_PLANNER_APP 계정으로 접속해도 쿼리에 'HEALTH_PLANNER.users' 대신 'users'만 써도 됩니다.
    $db = new OracleDatabase($connection);
    $db->execute('ALTER SESSION SET CURRENT_SCHEMA = ' . $schema);
    return $db;
}

<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// 현재 HTTP 요청이 암호화된 HTTPS 연결인지 확인합니다.
// $_SERVER는 웹 서버(Apache/PHP)가 채워 주는 요청 환경 정보 슈퍼글로벌 배열입니다.
function usesHttps(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

// 계정(회원가입·로그인) 화면 접근 허용 여부를 판단합니다.
// 외부 네트워크에서는 HTTPS만 허용하고, 개발 중인 로컬(127.0.0.1, ::1)에서는 HTTP도 허용합니다.
function allowsAccountAccess(): bool
{
    return usesHttps() || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

// 세션 쿠키와 레거시 쿠키가 유효할 URL 경로(보통 '/')를 계산합니다.
function appCookiePath(): string
{
    // rtrim(..., '/')로 끝 슬래시를 정리한 뒤 '/' 하나만 붙여 항상 '/'로 끝나게 만듭니다.
    return rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
}

// PHP 세션을 안전하게 시작하고 CSRF 방어 토큰을 준비합니다.
function beginSession(): void
{
    // 세션 파일 저장 경로: 환경 변수가 없으면 프로젝트의 var/sessions 폴더를 사용합니다.
    $directory = getenv('HEALTH_PLANNER_SESSION_PATH') ?: dirname(__DIR__) . '/var/sessions';
    // 폴더가 없으면 소유자 전용 권한(0700)으로 자동 생성합니다.
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the session directory.');
    }

    session_name('hp_session');       // 기본 쿠키 이름(PHPSESSID) 대신 앱 전용 쿠키 이름 사용
    session_save_path($directory);    // 세션 파일을 웹 루트 밖에 저장해 외부 접근 차단
    // 세션 쿠키 보안 옵션 설정
    session_set_cookie_params([
        'lifetime' => 0,              // 0: 브라우저를 닫으면 만료되는 세션 쿠키
        'path' => appCookiePath(),    // 앱 경로 전체에서 쿠키 전송
        'secure' => usesHttps(),      // HTTPS 접속 시에는 HTTPS에서만 쿠키 전송
        'httponly' => true,           // JavaScript(document.cookie)에서 세션 쿠키를 읽지 못하게 차단(XSS 방어)
        'samesite' => 'Lax',          // 타 사이트에서 오는 POST 요청에는 쿠키를 붙이지 않음(CSRF 1차 방어)
    ]);
    // use_strict_mode=1: 서버가 발급하지 않은 임의 세션 ID를 거부(세션 고정 공격 방어)
    // gc_maxlifetime=43200: 12시간(43,200초) 동안 활동이 없는 세션 정리
    if (!@session_start(['use_strict_mode' => 1, 'gc_maxlifetime' => 43200])) {
        throw new RuntimeException('Could not start the session.');
    }

    // 로그인한 사용자가 12시간 이상 요청이 없었다면 세션을 비우고 새 세션 ID를 발급합니다.
    if (isset($_SESSION['user']) && ($_SESSION['last_seen'] ?? 0) < time() - 43200) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time(); // 마지막 활동 시각을 현재 유닉스 타임스탬프(초)로 갱신
    // 세션에 CSRF 토큰이 아직 없을 때만 암호학적으로 안전한 64자 랜덤 16진수 문자열을 생성합니다.
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

// POST 요청으로 넘어온 숨겨진 token 값이 세션의 CSRF 토큰과 일치하는지 검증합니다.
function checkFormToken(array $fields): void
{
    // hash_equals()는 일반 === 비교와 달리 비교 시간이 일정해 타이밍 공격을 막아줍니다.
    if (!hash_equals($_SESSION['csrf'], input($fields, 'token'))) {
        http_response_code(403); // 403 Forbidden 응답 코드 설정
        throw new InvalidArgumentException('페이지를 새로고침한 뒤 다시 시도해 주세요.');
    }
}

// 로그아웃 처리: 서버 세션 데이터와 브라우저의 세션 쿠키를 모두 삭제합니다.
function endSession(): void
{
    $_SESSION = []; // 메모리상 세션 변수 전부 비우기
    // 만료 시각을 과거(1초)로 설정해 브라우저가 쿠키를 즉시 삭제하게 합니다.
    setcookie(session_name(), '', [
        'expires' => 1,
        'path' => appCookiePath(),
        'secure' => usesHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy(); // 디스크에 저장된 세션 파일 삭제
}

// 접속자 IP 기준으로 로그인·회원가입 시도 횟수(10분당 최대 20회)를 검사합니다.
function verifyAuthAttempt(OracleDatabase $db): void
{
    limitAuthRequests($db, $_SERVER['REMOTE_ADDR'] ?? '', 20, '로그인 및 가입 시도가 많습니다. 잠시 후 다시 시도해 주세요.');
}

// 특정 대상($subject: IP 또는 이메일)의 요청 횟수를 10분 단위로 auth_limits 테이블에 기록하고 한도를 넘으면 차단합니다.
function limitAuthRequests(OracleDatabase $db, string $subject, int $max, string $message): void
{
    // 원본 IP나 이메일을 그대로 저장하지 않고 SHA-256 해시 앞 24자만 키로 사용합니다.
    $key = substr(hash('sha256', $subject), 0, 24);
    // intdiv(time(), 600) * 600 은 현재 시각을 600초(10분) 단위로 내림한 시간 창 시작 시각입니다.
    $window = (string) (intdiv(time(), 600) * 600);
    // Oracle MERGE 문: 해당 키가 이미 있으면 같은 10분 창일 때 횟수를 +1(최대 21), 새 창이면 1로 리셋하고, 없으면 새로 INSERT 합니다.
    $db->execute(
        "MERGE INTO auth_limits t
         USING (SELECT :p1 AS request_key, :p2 AS window_start FROM DUAL) s
            ON (t.request_key = s.request_key)
         WHEN MATCHED THEN
             UPDATE SET
                 t.attempts = TO_CHAR(CASE WHEN t.window_start = s.window_start THEN LEAST(TO_NUMBER(t.attempts) + 1, 21) ELSE 1 END),
                 t.window_start = s.window_start
         WHEN NOT MATCHED THEN
             INSERT (request_key, window_start, attempts) VALUES (s.request_key, s.window_start, '1')",
        [$key, $window]
    );
    // 방금 갱신된 시도 횟수를 읽어 정수(int)로 변환합니다.
    $attempts = (int) ($db->queryScalar('SELECT attempts FROM auth_limits WHERE request_key = :p1', [$key]) ?? '0');

    // 매번 삭제 쿼리를 날리지 않고 1% 확률로 24시간 지난 오래된 제한 행을 최대 100건씩 청소합니다.
    if (random_int(1, 100) === 1) {
        $db->execute('DELETE FROM auth_limits WHERE window_start < :p1 AND ROWNUM <= 100', [(string) (time() - 86400)]);
    }

    // 허용 횟수($max)를 초과하면 HTTP 429(Too Many Requests)로 차단합니다.
    if ($attempts > $max) {
        http_response_code(429);
        throw new InvalidArgumentException($message);
    }
}

// [회원가입 1단계] 이메일을 검증하고 6자리 인증 코드를 발송한 뒤, 세션에 코드 해시를 저장합니다.
function beginEmailSignup(OracleDatabase $db, string $address): void
{
    // 이메일 최대 길이(254자)와 형식(filter_var FILTER_VALIDATE_EMAIL)을 검사합니다.
    if (strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('올바른 이메일 주소를 입력해 주세요.');
    }

    $email = strtolower($address); // 이메일 비교·저장 시 대소문자 차이를 없애기 위해 소문자로 통일
    // 같은 이메일로 60초 이내 재요청은 막아 메일 도배를 방지합니다.
    $last = $_SESSION['signup_last_send'] ?? [];
    if (($last['email'] ?? null) === $email && time() - $last['at'] < 60) {
        http_response_code(429);
        throw new InvalidArgumentException('인증 코드는 1분 후에 다시 요청할 수 있습니다.');
    }

    // 같은 이메일로 10분당 4회 초과 인증 코드 발송을 막습니다.
    limitAuthRequests($db, 'signup:' . $email, 4, '이 이메일로 인증을 너무 많이 요청했습니다. 잠시 후 다시 시도해 주세요.');

    // 0~999999 사이 랜덤 숫자를 뽑아 6자리 문자열(앞자리 0 채움, 예: '042819')로 만듭니다.
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $secret = random_bytes(32); // 이 세션 전용 HMAC 서명 키(32바이트)
    sendVerificationEmail($address, $code); // app/mail.php의 SMTP 발송 함수 호출

    // 마지막 발송 시각과 진행 중인 가입 정보를 세션에 기록합니다.
    $_SESSION['signup_last_send'] = ['email' => $email, 'at' => time()];
    $_SESSION['signup'] = [
        'email' => $email,                                   // 소문자 정규화 이메일
        'address' => $address,                               // 화면 표시용 원본 입력 이메일
        'secret' => $secret,                                 // 코드 검증용 임시 비밀키
        'code_hash' => hash_hmac('sha256', $code, $secret),  // 평문 코드 대신 HMAC-SHA256 해시만 저장
        'expires' => time() + 600,                           // 코드 만료 시각 (발송 후 10분)
        'attempts' => 0,                                     // 오입력 횟수 카운터
        'verified' => false,                                 // 아직 2단계 인증 미완료 상태
    ];
}

// [회원가입 2단계] 사용자가 입력한 6자리 인증 코드를 확인하고, 맞으면 3단계(아이디·비밀번호 설정) 상태로 전환합니다.
function confirmSignupCode(OracleDatabase $db, string $code): void
{
    $pending = $_SESSION['signup'] ?? null;
    // 진행 중인 가입 세션이 없거나 이미 인증 완료(verified=true)된 상태면 거부합니다.
    if ($pending === null || !empty($pending['verified'])) {
        throw new InvalidArgumentException('이메일로 받은 인증 코드를 먼저 확인해 주세요.');
    }
    // 10분 유효기간이 지났으면 만료 안내를 던집니다.
    if (($pending['expires'] ?? 0) <= time()) {
        throw new InvalidArgumentException('인증 코드가 만료되었습니다. 코드를 다시 요청해 주세요.');
    }
    // 5번 이상 틀렸으면 무차별 대입을 막기 위해 새 코드 발급을 요구합니다.
    if (($pending['attempts'] ?? 0) >= 5) {
        throw new InvalidArgumentException('인증 코드 입력 횟수를 초과했습니다. 코드를 다시 요청해 주세요.');
    }
    // 입력값이 정확히 숫자 6자리인지, 그리고 세션의 HMAC 해시와 일치하는지 검사합니다.
    if (!preg_match('/\A[0-9]{6}\z/', $code)
        || !hash_equals($pending['code_hash'], hash_hmac('sha256', $code, $pending['secret']))) {
        $_SESSION['signup']['attempts']++; // 틀릴 때마다 시도 횟수 +1
        throw new InvalidArgumentException('인증 코드가 일치하지 않습니다.');
    }

    // 메일함 소유권이 증명된 뒤에야 기존 가입 여부를 확인해, 타인의 가입 이메일을 추측하는 공격을 막습니다.
    if ($db->queryScalar('SELECT 1 FROM users WHERE email = :p1', [$pending['email']]) !== null) {
        unset($_SESSION['signup']); // 가입 세션 정리
        throw new InvalidArgumentException('이미 가입된 이메일입니다. 로그인해 주세요.');
    }

    // 인증 통과! 코드 해시와 비밀키를 버려 재사용을 차단하고, 3단계 입력을 위해 15분간 유효한 인증 완료 상태로 바꿉니다.
    $_SESSION['signup'] = [
        'email' => $pending['email'],
        'address' => $pending['address'],
        'verified' => true,
        'verified_at' => time(),
        'expires' => time() + 900, // 15분(900초) 안에 아이디·비밀번호 설정 완료 필요
    ];
}

// [회원가입 3단계] 이메일 인증을 끝낸 사용자의 아이디와 비밀번호를 검증하고 users 테이블에 최종 계정을 만듭니다.
function registerUser(OracleDatabase $db, array $fields, DateTimeImmutable $now): array
{
    $pending = $_SESSION['signup'] ?? null;
    // 2단계 인증을 거치지 않고 바로 3단계 요청을 보내는 우회 시도를 차단합니다.
    if ($pending === null || empty($pending['verified'])) {
        throw new InvalidArgumentException('이메일 인증을 먼저 완료해 주세요.');
    }
    // 3단계 유효 시간(15분)이 지났으면 세션을 비우고 처음부터 다시 진행하게 합니다.
    if (($pending['expires'] ?? 0) <= time()) {
        unset($_SESSION['signup']);
        throw new InvalidArgumentException('이메일 인증이 만료되었습니다. 처음부터 다시 시도해 주세요.');
    }

    $email = $pending['email'];
    $username = strtolower(input($fields, 'username')); // 아이디도 소문자로 통일
    // 아이디 규칙: 영문 소문자/숫자로 시작 + 전체 3~24자(영문, 숫자, _, - 만 허용; '@' 금지로 이메일과 구분)
    if (!preg_match('/\A[a-z0-9][a-z0-9_-]{2,23}\z/', $username)) {
        throw new InvalidArgumentException('아이디는 영문 또는 숫자로 시작하는 3~24자(영문, 숫자, _, -)여야 합니다.');
    }

    // 비밀번호는 앞뒤 공백도 일부러 포함할 수 있으므로 input()(trim)을 쓰지 않고 원본 문자열을 그대로 읽습니다.
    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    // UTF-8 유효성, 최소 12자, bcrypt 최대 입력 한계(72바이트), 널 문자(\0) 포함 여부를 검사합니다.
    if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12
        || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new InvalidArgumentException('비밀번호는 12자 이상이어야 합니다.');
    }
    // 비밀번호와 비밀번호 확인 입력이 정확히 같은지 비교합니다.
    if ($password !== ($fields['password_confirmation'] ?? null)) {
        throw new InvalidArgumentException('비밀번호 확인이 일치하지 않습니다.');
    }

    // 비밀번호는 절대 평문으로 저장하지 않고 bcrypt(cost 12)로 단방향 해시합니다.
    $hash = password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
    // 12자 랜덤 ID가 우연히 겹칠 극소 확률에 대비해 최대 3번 시도합니다.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $id = shortId();
        try {
            $timestamp = $now->format('Y-m-d H:i:s.u');
            $db->execute(
                'INSERT INTO users (id, username, email, password_hash, created_at, email_verified_at) VALUES (:p1, :p2, :p3, :p4, :p5, :p6)',
                [$id, $username, $email, $hash, $timestamp, $timestamp]
            );
            // 가입 성공 시 임시 회원가입 세션 정보를 모두 정리하고 로그인할 사용자 정보를 반환합니다.
            unset($_SESSION['signup'], $_SESSION['signup_last_send']);
            return ['id' => $id, 'username' => $username];
        } catch (DatabaseUniqueViolation $error) {
            // Oracle ORA-00001(고유 제약 위반) 발생 시 이메일 중복인지 아이디 중복인지 판별해 친절한 메시지를 보여줍니다.
            if ($db->queryScalar('SELECT 1 FROM users WHERE email = :p1', [$email]) !== null) {
                unset($_SESSION['signup']);
                throw new InvalidArgumentException('이미 가입된 이메일입니다. 로그인해 주세요.');
            }
            if ($db->queryScalar('SELECT 1 FROM users WHERE username = :p1', [$username]) !== null) {
                throw new InvalidArgumentException('이미 사용 중인 아이디입니다. 다른 아이디를 입력해 주세요.');
            }
        }
    }

    throw new RuntimeException('Could not allocate an account identifier.');
}

// 아이디 또는 인증된 이메일과 비밀번호로 사용자를 로그인 검증합니다.
function authenticateUser(OracleDatabase $db, array $fields): array
{
    // identifier 필드(구버전 폼 호환을 위해 username도 보조)를 소문자로 정규화해 읽습니다.
    $identifier = strtolower(input($fields, 'identifier') ?: input($fields, 'username'));
    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    // 입력에 '@'가 있으면 이메일로, 없으면 아이디로 users 테이블을 조회합니다.
    // COALESCE(username, email)은 아이디가 있으면 아이디를, 예전 이메일 전용 계정이면 이메일을 표시 이름으로 쓰기 위함입니다.
    $sql = str_contains($identifier, '@')
        ? 'SELECT id, COALESCE(username, email) AS login_name, password_hash FROM users WHERE email = :p1 AND email_verified_at IS NOT NULL'
        : 'SELECT id, username AS login_name, password_hash FROM users WHERE username = :p1';
    $user = $identifier !== '' && strlen($identifier) <= 254 ? $db->queryRow($sql, [$identifier]) : null;

    // 없는 계정으로 로그인 시도할 때도 더미 해시로 password_verify()를 실행해 응답 시간 차이로 계정 존재 여부를 추측하지 못하게 합니다.
    $dummyHash = '$2y$12$IGpRwxifX3F8OHf7KRmU4OFewX9nQ1wDxkexX6aNJiATAzq/UFRgu';
    if (strlen($password) > 72 || !password_verify($password, $user['password_hash'] ?? $dummyHash) || !$user) {
        http_response_code(401); // 401 Unauthorized 응답 코드 설정
        throw new InvalidArgumentException('아이디 또는 이메일과 비밀번호를 다시 확인해 주세요.');
    }

    // 인증 성공 시 세션에 저장할 최소 정보(id, 표시 이름)만 반환합니다.
    return ['id' => $user['id'], 'username' => $user['login_name']];
}

// 회원가입 기능이 생기기 전에 쿠키(hp_diary)로 저장해 둔 익명 식사·운동 기록을 방금 로그인한 계정에 연결합니다.
function claimLegacyDiary(OracleDatabase $db, string $ownerId): void
{
    $legacyToken = input($_COOKIE, 'hp_diary');
    // 쿠키가 없거나 64자 16진수 형식이 아니면 할 일이 없으므로 바로 종료합니다.
    if (!preg_match('/\A[a-f0-9]{64}\z/', $legacyToken)) {
        return;
    }

    $legacyKey = hash('sha256', $legacyToken); // DB의 owner_key에는 쿠키 원본의 SHA-256 해시가 들어 있음
    // 식사·운동 두 테이블이 한꺼번에 갱신되도록 트랜잭션으로 묶습니다.
    $db->beginTransaction();
    try {
        foreach (['food_entries', 'exercise_entries'] as $table) {
            // 아직 주인이 없는(owner_id IS NULL) 레거시 기록만 현재 계정으로 귀속시킵니다.
            $db->execute("UPDATE {$table} SET owner_id = :p1 WHERE owner_key = :p2 AND owner_id IS NULL", [$ownerId, $legacyKey]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack(); // 중간에 실패하면 두 테이블 모두 원복
        }
        throw $error;
    }

    // 이관이 끝난 레거시 쿠키는 브라우저에서 삭제합니다.
    setcookie('hp_diary', '', [
        'expires' => 1,
        'path' => appCookiePath(),
        'secure' => usesHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

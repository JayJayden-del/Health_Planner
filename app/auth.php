<?php

declare(strict_types=1);

// 현재 요청이 HTTPS로 들어왔는지 확인한다.
function usesHttps(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

// 외부 네트워크에서는 HTTPS만 허용하고, 로컬 개발(127.0.0.1/::1)은 HTTP도 허용한다.
function allowsAccountAccess(): bool
{
    return usesHttps() || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

// 세션·레거시 쿠키에 공통으로 적용할 앱 루트 경로를 계산한다.
function appCookiePath(): string
{
    return rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
}

// 웹 루트 밖 디렉터리(var/sessions)를 사용해 PHP 세션과 CSRF 토큰을 초기화한다.
function beginSession(): void
{
    $directory = getenv('HEALTH_PLANNER_SESSION_PATH') ?: dirname(__DIR__) . '/var/sessions';
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new RuntimeException('Could not create the session directory.');
    }

    session_name('hp_session');
    session_save_path($directory);
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => appCookiePath(),
        'secure' => usesHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    if (!@session_start(['use_strict_mode' => 1, 'gc_maxlifetime' => 43200])) {
        throw new RuntimeException('Could not start the session.');
    }

    // 12시간 이상 활동이 없는 로그인 세션은 만료 처리하고 세션 ID를 교체한다.
    if (isset($_SESSION['user']) && ($_SESSION['last_seen'] ?? 0) < time() - 43200) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

// POST 폼의 CSRF 토큰을 상수 시간 비교로 검증한다.
function checkFormToken(array $fields): void
{
    if (!hash_equals($_SESSION['csrf'], input($fields, 'token'))) {
        http_response_code(403);
        throw new InvalidArgumentException('페이지를 새로고침한 뒤 다시 시도해 주세요.');
    }
}

// 로그아웃 시 세션 데이터와 브라우저 세션 쿠키를 함께 제거한다.
function endSession(): void
{
    $_SESSION = [];
    setcookie(session_name(), '', [
        'expires' => 1,
        'path' => appCookiePath(),
        'secure' => usesHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_destroy();
}

// IP 기준으로 로그인·회원가입 시도 횟수(10분당 20회)를 제한한다.
function verifyAuthAttempt(OracleDatabase $db): void
{
    limitAuthRequests($db, $_SERVER['REMOTE_ADDR'] ?? '', 20, '로그인 및 가입 시도가 많습니다. 잠시 후 다시 시도해 주세요.');
}

// 10분 단위 시간 창(window)마다 요청 횟수를 auth_limits 테이블에 누적해 과도한 시도를 차단한다.
function limitAuthRequests(OracleDatabase $db, string $subject, int $max, string $message): void
{
    $key = substr(hash('sha256', $subject), 0, 24);
    $window = (string) (intdiv(time(), 600) * 600);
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
    $attempts = (int) ($db->queryScalar('SELECT attempts FROM auth_limits WHERE request_key = :p1', [$key]) ?? '0');

    // 요청 중 1% 확률로 24시간 지난 오래된 제한 기록을 정리한다.
    if (random_int(1, 100) === 1) {
        $db->execute('DELETE FROM auth_limits WHERE window_start < :p1 AND ROWNUM <= 100', [(string) (time() - 86400)]);
    }

    if ($attempts > $max) {
        http_response_code(429);
        throw new InvalidArgumentException($message);
    }
}

// [회원가입 1단계] 이메일 유효성과 재전송 제한을 확인한 뒤 6자리 인증 코드를 발송하고 세션에 해시를 저장한다.
function beginEmailSignup(OracleDatabase $db, string $address): void
{
    if (strlen($address) > 254 || !filter_var($address, FILTER_VALIDATE_EMAIL)) {
        throw new InvalidArgumentException('올바른 이메일 주소를 입력해 주세요.');
    }

    $email = strtolower($address);
    $last = $_SESSION['signup_last_send'] ?? [];
    if (($last['email'] ?? null) === $email && time() - $last['at'] < 60) {
        http_response_code(429);
        throw new InvalidArgumentException('인증 코드는 1분 후에 다시 요청할 수 있습니다.');
    }

    limitAuthRequests($db, 'signup:' . $email, 4, '이 이메일로 인증을 너무 많이 요청했습니다. 잠시 후 다시 시도해 주세요.');

    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    $secret = random_bytes(32);
    sendVerificationEmail($address, $code);

    // 평문 코드는 저장하지 않고 세션 전용 랜덤 키로 HMAC 해시만 보관한다 (유효 시간 10분).
    $_SESSION['signup_last_send'] = ['email' => $email, 'at' => time()];
    $_SESSION['signup'] = [
        'email' => $email,
        'address' => $address,
        'secret' => $secret,
        'code_hash' => hash_hmac('sha256', $code, $secret),
        'expires' => time() + 600,
        'attempts' => 0,
        'verified' => false,
    ];
}

// [회원가입 2단계] 6자리 인증 코드를 검증하고, 통과 시 코드 해시를 폐기한 뒤 3단계(아이디·비밀번호 설정)로 전환한다.
function confirmSignupCode(OracleDatabase $db, string $code): void
{
    $pending = $_SESSION['signup'] ?? null;
    if ($pending === null || !empty($pending['verified'])) {
        throw new InvalidArgumentException('이메일로 받은 인증 코드를 먼저 확인해 주세요.');
    }
    if (($pending['expires'] ?? 0) <= time()) {
        throw new InvalidArgumentException('인증 코드가 만료되었습니다. 코드를 다시 요청해 주세요.');
    }
    if (($pending['attempts'] ?? 0) >= 5) {
        throw new InvalidArgumentException('인증 코드 입력 횟수를 초과했습니다. 코드를 다시 요청해 주세요.');
    }
    if (!preg_match('/\A[0-9]{6}\z/', $code)
        || !hash_equals($pending['code_hash'], hash_hmac('sha256', $code, $pending['secret']))) {
        $_SESSION['signup']['attempts']++;
        throw new InvalidArgumentException('인증 코드가 일치하지 않습니다.');
    }

    // 이메일 소유권이 확인된 시점에만 기존 가입 여부를 조회해 계정 열거를 방지한다.
    if ($db->queryScalar('SELECT 1 FROM users WHERE email = :p1', [$pending['email']]) !== null) {
        unset($_SESSION['signup']);
        throw new InvalidArgumentException('이미 가입된 이메일입니다. 로그인해 주세요.');
    }

    // 인증 완료 상태는 15분간 유효하며, 코드 해시와 비밀키를 제거해 재사용을 막는다.
    $_SESSION['signup'] = [
        'email' => $pending['email'],
        'address' => $pending['address'],
        'verified' => true,
        'verified_at' => time(),
        'expires' => time() + 900,
    ];
}

// [회원가입 3단계] 이메일 인증을 마친 세션에서 아이디·비밀번호를 검증하고 users 테이블에 계정을 생성한다.
function registerUser(OracleDatabase $db, array $fields, DateTimeImmutable $now): array
{
    $pending = $_SESSION['signup'] ?? null;
    if ($pending === null || empty($pending['verified'])) {
        throw new InvalidArgumentException('이메일 인증을 먼저 완료해 주세요.');
    }
    if (($pending['expires'] ?? 0) <= time()) {
        unset($_SESSION['signup']);
        throw new InvalidArgumentException('이메일 인증이 만료되었습니다. 처음부터 다시 시도해 주세요.');
    }

    $email = $pending['email'];
    $username = strtolower(input($fields, 'username'));
    if (!preg_match('/\A[a-z0-9][a-z0-9_-]{2,23}\z/', $username)) {
        throw new InvalidArgumentException('아이디는 영문 또는 숫자로 시작하는 3~24자(영문, 숫자, _, -)여야 합니다.');
    }

    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    if (!mb_check_encoding($password, 'UTF-8') || mb_strlen($password, 'UTF-8') < 12
        || strlen($password) > 72 || str_contains($password, "\0")) {
        throw new InvalidArgumentException('비밀번호는 12자 이상이어야 합니다.');
    }
    if ($password !== ($fields['password_confirmation'] ?? null)) {
        throw new InvalidArgumentException('비밀번호 확인이 일치하지 않습니다.');
    }

    $hash = password_hash($password, PASSWORD_DEFAULT, ['cost' => 12]);
    // 12자 랜덤 ID 충돌 가능성에 대비해 최대 3회 재시도한다.
    for ($attempt = 0; $attempt < 3; $attempt++) {
        $id = shortId();
        try {
            $timestamp = $now->format('Y-m-d H:i:s.u');
            $db->execute(
                'INSERT INTO users (id, username, email, password_hash, created_at, email_verified_at) VALUES (:p1, :p2, :p3, :p4, :p5, :p6)',
                [$id, $username, $email, $hash, $timestamp, $timestamp]
            );
            unset($_SESSION['signup'], $_SESSION['signup_last_send']);
            return ['id' => $id, 'username' => $username];
        } catch (DatabaseUniqueViolation $error) {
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

// 아이디 또는 인증된 이메일과 비밀번호로 사용자를 인증한다.
function authenticateUser(OracleDatabase $db, array $fields): array
{
    $identifier = strtolower(input($fields, 'identifier') ?: input($fields, 'username'));
    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    // '@' 포함 여부로 이메일 로그인과 아이디 로그인을 구분하며, 상단 표시 이름은 아이디를 우선 사용한다.
    $sql = str_contains($identifier, '@')
        ? 'SELECT id, COALESCE(username, email) AS login_name, password_hash FROM users WHERE email = :p1 AND email_verified_at IS NOT NULL'
        : 'SELECT id, username AS login_name, password_hash FROM users WHERE username = :p1';
    $user = $identifier !== '' && strlen($identifier) <= 254 ? $db->queryRow($sql, [$identifier]) : null;

    // 존재하지 않는 계정에서도 동일한 해시 검증 비용을 소모해 타이밍 기반 계정 유추를 막는다.
    $dummyHash = '$2y$12$IGpRwxifX3F8OHf7KRmU4OFewX9nQ1wDxkexX6aNJiATAzq/UFRgu';
    if (strlen($password) > 72 || !password_verify($password, $user['password_hash'] ?? $dummyHash) || !$user) {
        http_response_code(401);
        throw new InvalidArgumentException('아이디 또는 이메일과 비밀번호를 다시 확인해 주세요.');
    }

    return ['id' => $user['id'], 'username' => $user['login_name']];
}

// 계정 도입 이전에 브라우저 쿠키(hp_diary)로 저장된 익명 식사·운동 기록을 로그인한 계정에 연결한다.
function claimLegacyDiary(OracleDatabase $db, string $ownerId): void
{
    $legacyToken = input($_COOKIE, 'hp_diary');
    if (!preg_match('/\A[a-f0-9]{64}\z/', $legacyToken)) {
        return;
    }

    $legacyKey = hash('sha256', $legacyToken);
    $db->beginTransaction();
    try {
        foreach (['food_entries', 'exercise_entries'] as $table) {
            $db->execute("UPDATE {$table} SET owner_id = :p1 WHERE owner_key = :p2 AND owner_id IS NULL", [$ownerId, $legacyKey]);
        }
        $db->commit();
    } catch (Throwable $error) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        throw $error;
    }

    setcookie('hp_diary', '', [
        'expires' => 1,
        'path' => appCookiePath(),
        'secure' => usesHttps(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

<?php

declare(strict_types=1);

function usesHttps(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

function allowsAccountAccess(): bool
{
    return usesHttps() || in_array($_SERVER['REMOTE_ADDR'] ?? '', ['127.0.0.1', '::1'], true);
}

function appCookiePath(): string
{
    return rtrim(dirname($_SERVER['SCRIPT_NAME']), '/') . '/';
}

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

    if (isset($_SESSION['user']) && ($_SESSION['last_seen'] ?? 0) < time() - 43200) {
        $_SESSION = [];
        session_regenerate_id(true);
    }
    $_SESSION['last_seen'] = time();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function checkFormToken(array $fields): void
{
    if (!hash_equals($_SESSION['csrf'], input($fields, 'token'))) {
        http_response_code(403);
        throw new InvalidArgumentException('페이지를 새로고침한 뒤 다시 시도해 주세요.');
    }
}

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

function verifyAuthAttempt(OracleDatabase $db): void
{
    limitAuthRequests($db, $_SERVER['REMOTE_ADDR'] ?? '', 20, '로그인 및 가입 시도가 많습니다. 잠시 후 다시 시도해 주세요.');
}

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

    if (random_int(1, 100) === 1) {
        $db->execute('DELETE FROM auth_limits WHERE window_start < :p1 AND ROWNUM <= 100', [(string) (time() - 86400)]);
    }

    if ($attempts > $max) {
        http_response_code(429);
        throw new InvalidArgumentException($message);
    }
}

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

    if ($db->queryScalar('SELECT 1 FROM users WHERE email = :p1', [$pending['email']]) !== null) {
        unset($_SESSION['signup']);
        throw new InvalidArgumentException('이미 가입된 이메일입니다. 로그인해 주세요.');
    }

    $_SESSION['signup'] = [
        'email' => $pending['email'],
        'address' => $pending['address'],
        'verified' => true,
        'verified_at' => time(),
        'expires' => time() + 900,
    ];
}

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

function authenticateUser(OracleDatabase $db, array $fields): array
{
    $identifier = strtolower(input($fields, 'identifier') ?: input($fields, 'username'));
    $password = is_string($fields['password'] ?? null) ? $fields['password'] : '';
    $sql = str_contains($identifier, '@')
        ? 'SELECT id, COALESCE(username, email) AS login_name, password_hash FROM users WHERE email = :p1 AND email_verified_at IS NOT NULL'
        : 'SELECT id, username AS login_name, password_hash FROM users WHERE username = :p1';
    $user = $identifier !== '' && strlen($identifier) <= 254 ? $db->queryRow($sql, [$identifier]) : null;

    // Use a fixed dummy hash so nonexistent accounts also pay the password check cost.
    $dummyHash = '$2y$12$IGpRwxifX3F8OHf7KRmU4OFewX9nQ1wDxkexX6aNJiATAzq/UFRgu';
    if (strlen($password) > 72 || !password_verify($password, $user['password_hash'] ?? $dummyHash) || !$user) {
        http_response_code(401);
        throw new InvalidArgumentException('아이디 또는 이메일과 비밀번호를 다시 확인해 주세요.');
    }

    return ['id' => $user['id'], 'username' => $user['login_name']];
}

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

<?php

declare(strict_types=1);

// Health Planner 웹 진입점: 인증 라우팅, 일지/문의 처리, 뷰 렌더링을 총괄한다.
require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/app/diary.php';
require_once dirname(__DIR__) . '/app/auth.php';
require_once dirname(__DIR__) . '/app/mail.php';
require_once dirname(__DIR__) . '/app/catalog.php';
require_once dirname(__DIR__) . '/app/development.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

// 상단 주 메뉴 정의 및 한국 시간 기준 오늘 날짜 계산
$pages = [
    'food' => ['식사 기록', './'],
    'exercise' => ['운동 기록', '?page=exercise'],
    'inquiries' => ['문의사항', '?page=inquiries'],
];
$page = input($_GET, 'page') ?: 'food';
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Seoul'));
$today = $now->format('Y-m-d');
$weekdays = ['일', '월', '화', '수', '목', '금', '토'];
$dateLabel = $now->format('n월 j일') . ' ' . $weekdays[(int) $now->format('w')] . '요일';
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$fields = $isPost ? $_POST : [];

$authMode = $page === 'login' ? 'login' : 'signup';
$authError = '';
$canAuthenticate = allowsAccountAccess();

// 외부 HTTP 요청 등 안전하지 않은 연결에서는 계정 화면을 차단한다.
if (!$canAuthenticate) {
    if ($isPost) {
        http_response_code(403);
    }
    require dirname(__DIR__) . '/app/views/auth.php';
    return;
}

try {
    beginSession();
} catch (RuntimeException $exception) {
    http_response_code(503);
    $canAuthenticate = false;
    $authError = '로그인 연결을 준비할 수 없습니다. 잠시 후 다시 시도해 주세요.';
    require dirname(__DIR__) . '/app/views/auth.php';
    return;
}

$formToken = $_SESSION['csrf'];
$user = $_SESSION['user'] ?? null;

// 비로그인 사용자 처리: 3단계 이메일 회원가입과 로그인 요청을 처리한다 (PRG 패턴 적용).
if ($user === null) {
    if ($isPost && in_array($page, ['signup', 'login'], true)) {
        try {
            checkFormToken($fields);
            $intent = input($fields, 'intent');

            // 이메일 변경 요청 시 진행 중인 가입 세션만 초기화하고 1단계로 복귀
            if ($authMode === 'signup' && $intent === 'change-email') {
                unset($_SESSION['signup']);
                header('Location: ?page=signup', true, 303);
                exit;
            }

            $db = connectDatabase();
            verifyAuthAttempt($db);

            // 1단계: 인증 코드 발송 / 재발송
            if ($authMode === 'signup' && in_array($intent, ['send-code', 'resend-code'], true)) {
                if ($intent === 'resend-code' && !empty($_SESSION['signup']['verified'])) {
                    header('Location: ?page=signup', true, 303);
                    exit;
                }
                $address = $intent === 'resend-code'
                    ? ($_SESSION['signup']['address'] ?? '')
                    : input($fields, 'email');
                beginEmailSignup($db, $address);
                header('Location: ?page=signup', true, 303);
                exit;
            }

            // 2단계: 6자리 인증 코드 확인 후 3단계 화면으로 이동
            if ($authMode === 'signup' && $intent === 'verify-code') {
                confirmSignupCode($db, input($fields, 'code'));
                header('Location: ?page=signup', true, 303);
                exit;
            }
            if ($authMode === 'signup' && $intent !== 'complete-signup') {
                throw new InvalidArgumentException('이메일 인증 단계를 순서대로 진행해 주세요.');
            }

            // 3단계 가입 완료 또는 로그인 성공 시 세션 ID·CSRF 토큰을 재발급하고 이전 익명 기록을 연결한다.
            $account = $authMode === 'signup' ? registerUser($db, $fields, $now) : authenticateUser($db, $fields);
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Could not regenerate the session.');
            }
            claimLegacyDiary($db, $account['id']);
            $_SESSION['user'] = $account;
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
            header('Location: ./', true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            if (http_response_code() < 400) {
                http_response_code(422);
            }
            $authError = $exception->getMessage();
        } catch (VerificationMailUnavailable $exception) {
            http_response_code(503);
            $authError = '인증 메일을 보낼 수 없습니다. 잠시 후 다시 시도해 주세요.';
            error_log('Health Planner: verification mail unavailable.');
        } catch (RuntimeException $exception) {
            http_response_code(503);
            $authError = '계정에 연결할 수 없습니다. 잠시 후 다시 시도해 주세요.';
            error_log('Health Planner: account request failed (' . $exception->getCode() . ').');
        }
    } elseif ($isPost) {
        http_response_code(401);
        $authMode = 'login';
        $authError = '계속하려면 로그인해 주세요.';
    }
    require dirname(__DIR__) . '/app/views/auth.php';
    return;
}

// 로그아웃 요청 처리
if ($isPost && $page === 'logout') {
    try {
        checkFormToken($fields);
        endSession();
        header('Location: ?page=login', true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $authError = $exception->getMessage();
        $page = 'food';
        $isPost = false;
    }
}

// 이미 로그인한 사용자가 인증 경로로 접근하면 식사 기록 홈으로 돌려보낸다.
if (in_array($page, ['login', 'signup', 'logout'], true)) {
    header('Location: ./', true, 303);
    exit;
}
if (!isset($pages[$page])) {
    http_response_code(404);
    $page = 'food';
}

[$pageTitle, $pageUrl] = $pages[$page];
$owner = $user['id'];
$error = $authError;
$databaseReady = false;
$foodGroups = $foods = [];
$foodEntries = $exerciseEntries = $inquiries = [];
$boardPage = max(1, min(1000000, (int) input($_GET, 'p')));
$hasMore = false;

// 로그인 사용자 요청 처리: 음식 카탈로그 조회(프로시저), 기록 추가/삭제, 오늘 목록 및 문의 페이지 조회
try {
    $db = connectDatabase();
    $databaseReady = true;
    if ($page === 'food') {
        [$foodGroups, $foods] = loadFoodCatalog($db);
    }
    if ($isPost) {
        try {
            checkFormToken($fields);

            $intent = input($fields, 'intent');
            $result = 'saved';
            if ($intent === 'remove' && $page !== 'inquiries') {
                removeEntry($db, $page, input($fields, 'id'), $owner, $today);
                $result = 'removed';
            } elseif ($intent === 'add') {
                match ($page) {
                    'food' => saveFood($db, $foods, $fields, $owner, $now),
                    'exercise' => saveExercise($db, $activities, $fields, $owner, $now),
                    'inquiries' => saveInquiry($db, $fields, $owner, $now),
                };
            } else {
                throw new InvalidArgumentException('요청을 확인할 수 없습니다.');
            }

            $redirect = $page === 'food' ? './?' : $pageUrl . '&';
            header('Location: ' . $redirect . 'result=' . $result, true, 303);
            exit;
        } catch (InvalidArgumentException $exception) {
            if (http_response_code() !== 403) {
                http_response_code(422);
            }
            $error = $exception->getMessage();
        }
    }

    if ($page === 'inquiries') {
        // 다음 페이지 존재 여부를 확인하기 위해 12건보다 1건 더 조회(13건)한다.
        $offset = ($boardPage - 1) * 12;
        $inquiries = $db->queryAll(
            'SELECT title, body, created_at FROM inquiries ORDER BY created_at DESC, id DESC OFFSET ' . $offset . ' ROWS FETCH NEXT 13 ROWS ONLY'
        );
        $hasMore = count($inquiries) > 12;
        $inquiries = array_slice($inquiries, 0, 12);
    } else {
        [$foodEntries, $exerciseEntries] = dayEntries($db, $owner, $today);
    }
} catch (RuntimeException $exception) {
    $databaseReady = false;
    http_response_code(503);
    $error = '기록을 불러올 수 없습니다. 잠시 후 다시 시도해 주세요.';
    error_log('Health Planner: database request failed (' . $exception->getCode() . ').');
}

$notice = $error === '' ? match (input($_GET, 'result')) {
    'saved' => $page === 'inquiries' ? '문의를 등록했습니다.' : '오늘 기록을 저장했습니다.',
    'removed' => '기록을 삭제했습니다.',
    default => '',
} : '';
$foodTotal = array_sum(array_column($foodEntries, 'calories'));
$exerciseTotal = array_sum(array_column($exerciseEntries, 'calories'));

require dirname(__DIR__) . '/app/views/layout.php';

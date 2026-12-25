<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// ============================================================================
// Health Planner 메인 진입점 (Front Controller)
// 모든 웹 페이지 요청(식사·운동·문의·회원가입·로그인·로그아웃)이 이 파일로 들어옵니다.
// ============================================================================

// 필요한 기능 모듈들을 한 번씩만 불러옵니다. (require_once는 중복 로드 방지 + 파일 없으면 즉시 중단)
require_once dirname(__DIR__) . '/config/database.php'; // Oracle DB 연결 래퍼
require_once dirname(__DIR__) . '/app/diary.php';       // 입력 검증, 식사·운동·문의 저장/조회/삭제
require_once dirname(__DIR__) . '/app/auth.php';        // 세션, CSRF, 3단계 회원가입, 로그인
require_once dirname(__DIR__) . '/app/mail.php';        // PHPMailer 인증 메일 발송
require_once dirname(__DIR__) . '/app/catalog.php';     // Oracle 프로시저 음식 목록 로드, 운동 MET 표
require_once dirname(__DIR__) . '/app/development.php'; // 개발 환경 자동 새로고침 리비전 계산

// 브라우저에 "UTF-8 HTML 문서이며 개인 기록이므로 캐시하지 말라"는 HTTP 응답 헤더를 보냅니다.
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');

// 상단 주 메뉴 정의: '페이지키' => ['화면 제목', '링크 URL']
$pages = [
    'food' => ['식사 기록', './'],
    'exercise' => ['운동 기록', '?page=exercise'],
    'inquiries' => ['문의사항', '?page=inquiries'],
];
// URL 쿼리(?page=...)를 읽고, 비어 있으면 기본 페이지인 'food'(식사 기록)로 설정합니다.
$page = input($_GET, 'page') ?: 'food';
// 한국 시간(Asia/Seoul) 기준 현재 시각과 오늘 날짜 문자열을 만듭니다.
$now = new DateTimeImmutable('now', new DateTimeZone('Asia/Seoul'));
$today = $now->format('Y-m-d'); // DB 저장 및 조회용 날짜 (예: '2026-12-25')
$weekdays = ['일', '월', '화', '수', '목', '금', '토'];
// 화면 상단에 띄울 한국어 날짜 문자열 (예: '12월 25일 금요일')
$dateLabel = $now->format('n월 j일') . ' ' . $weekdays[(int) $now->format('w')] . '요일';
// 현재 요청이 폼 제출(POST)인지 단순 조회(GET)인지 판별합니다.
$isPost = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
$fields = $isPost ? $_POST : []; // POST면 제출된 폼 데이터($_POST)를, GET이면 빈 배열을 사용

// 비로그인 시 ?page=login이면 로그인 화면, 그 외에는 회원가입 화면을 기본으로 보여줍니다.
$authMode = $page === 'login' ? 'login' : 'signup';
$authError = '';                       // 인증 화면에 띄울 에러 메시지
$canAuthenticate = allowsAccountAccess(); // HTTPS 또는 로컬 접속인지 확인

// 외부 HTTP 등 안전하지 않은 연결이면 로그인·가입을 막고 안내 화면만 렌더링하고 종료합니다.
if (!$canAuthenticate) {
    if ($isPost) {
        http_response_code(403);
    }
    require dirname(__DIR__) . '/app/views/auth.php';
    return;
}

// 세션을 시작합니다. 세션 디렉터리 권한 오류 등이 나면 503 안내를 보여줍니다.
try {
    beginSession();
} catch (RuntimeException $exception) {
    http_response_code(503);
    $canAuthenticate = false;
    $authError = '로그인 연결을 준비할 수 없습니다. 잠시 후 다시 시도해 주세요.';
    require dirname(__DIR__) . '/app/views/auth.php';
    return;
}

$formToken = $_SESSION['csrf'];    // 모든 POST 폼에 숨겨 넣을 CSRF 토큰
$user = $_SESSION['user'] ?? null; // 로그인된 사용자 정보 (비로그인이면 null)

// ============================================================================
// [분기 1] 비로그인 상태: 회원가입(3단계) 및 로그인 처리
// ============================================================================
if ($user === null) {
    if ($isPost && in_array($page, ['signup', 'login'], true)) {
        try {
            checkFormToken($fields);         // CSRF 토큰 일치 확인
            $intent = input($fields, 'intent'); // 어떤 버튼/단계의 폼 제출인지 구분

            // 회원가입 중 '이메일 변경' 버튼 클릭 시 진행 중 세션을 지우고 1단계로 되돌립니다.
            if ($authMode === 'signup' && $intent === 'change-email') {
                unset($_SESSION['signup']);
                // 303 See Other 리다이렉트(PRG 패턴): 새로고침 시 폼이 중복 제출되는 것을 막습니다.
                header('Location: ?page=signup', true, 303);
                exit;
            }

            $db = connectDatabase(); // Oracle DB 연결
            verifyAuthAttempt($db);  // IP 기준 과도한 로그인·가입 시도 차단

            // 회원가입 1단계: 인증 코드 발송 또는 2단계에서 재발송 요청 처리
            if ($authMode === 'signup' && in_array($intent, ['send-code', 'resend-code'], true)) {
                // 이미 2단계 인증이 끝난 상태라면 재발송하지 않고 현재 단계(3단계) 화면으로 보냅니다.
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

            // 회원가입 2단계: 6자리 인증 코드 검증 후 3단계(아이디·비밀번호 설정) 화면으로 이동
            if ($authMode === 'signup' && $intent === 'verify-code') {
                confirmSignupCode($db, input($fields, 'code'));
                header('Location: ?page=signup', true, 303);
                exit;
            }
            // 회원가입인데 위 단계가 아니고 'complete-signup'도 아니면 잘못된 흐름이므로 거부합니다.
            if ($authMode === 'signup' && $intent !== 'complete-signup') {
                throw new InvalidArgumentException('이메일 인증 단계를 순서대로 진행해 주세요.');
            }

            // 회원가입 3단계 완료(registerUser) 또는 로그인(authenticateUser) 실행
            $account = $authMode === 'signup' ? registerUser($db, $fields, $now) : authenticateUser($db, $fields);
            // 로그인/가입 직후 세션 ID를 새로 교체해 세션 고정 공격을 방지합니다.
            if (!session_regenerate_id(true)) {
                throw new RuntimeException('Could not regenerate the session.');
            }
            claimLegacyDiary($db, $account['id']);         // 이전 쿠키 기록이 있으면 계정에 연결
            $_SESSION['user'] = $account;                  // 세션에 로그인 상태 저장
            $_SESSION['csrf'] = bin2hex(random_bytes(32)); // 새 CSRF 토큰 발급
            header('Location: ./', true, 303);             // 식사 기록 메인 화면으로 이동
            exit;
        } catch (InvalidArgumentException $exception) {
            // 입력값 오류(잘못된 코드, 아이디 중복, 비밀번호 불일치 등) → 422 Unprocessable Entity
            if (http_response_code() < 400) {
                http_response_code(422);
            }
            $authError = $exception->getMessage();
        } catch (VerificationMailUnavailable $exception) {
            // SMTP 메일 발송 실패 → 503 Service Unavailable
            http_response_code(503);
            $authError = '인증 메일을 보낼 수 없습니다. 잠시 후 다시 시도해 주세요.';
            error_log('Health Planner: verification mail unavailable.');
        } catch (RuntimeException $exception) {
            // DB 연결 장애 등 서버 내부 오류 → 상세 내용은 서버 로그에만 남기고 사용자에게는 안전한 안내 표시
            http_response_code(503);
            $authError = '계정에 연결할 수 없습니다. 잠시 후 다시 시도해 주세요.';
            error_log('Health Planner: account request failed (' . $exception->getCode() . ').');
        }
    } elseif ($isPost) {
        // 비로그인 상태에서 식사/운동/문의 POST를 보낸 경우 401로 로그인 유도
        http_response_code(401);
        $authMode = 'login';
        $authError = '계속하려면 로그인해 주세요.';
    }
    // 인증 화면 템플릿(app/views/auth.php)을 출력하고 스크립트를 끝냅니다.
    require dirname(__DIR__) . '/app/views/auth.php';
    return;
}

// ============================================================================
// [분기 2] 로그인 상태: 로그아웃, 페이지 라우팅, 기록 저장/삭제/조회 처리
// ============================================================================
if ($isPost && $page === 'logout') {
    try {
        checkFormToken($fields); // 로그아웃도 CSRF 검증
        endSession();            // 세션·쿠키 완전 삭제
        header('Location: ?page=login', true, 303);
        exit;
    } catch (InvalidArgumentException $exception) {
        $authError = $exception->getMessage();
        $page = 'food';
        $isPost = false;
    }
}

// 이미 로그인한 사용자가 ?page=login 등으로 들어오면 홈('./')으로 보냅니다.
if (in_array($page, ['login', 'signup', 'logout'], true)) {
    header('Location: ./', true, 303);
    exit;
}
// 메뉴에 없는 잘못된 page 파라미터면 404 상태 코드를 설정하고 식사 화면을 보여줍니다.
if (!isset($pages[$page])) {
    http_response_code(404);
    $page = 'food';
}

// 현재 페이지의 제목($pageTitle)과 URL($pageUrl)을 꺼냅니다.
[$pageTitle, $pageUrl] = $pages[$page];
$owner = $user['id'];                         // 현재 로그인한 회원 ID
$error = $authError;                          // 화면 상단에 띄울 오류 메시지
$databaseReady = false;                       // DB 연결 성공 여부 플래그
$foodGroups = $foods = [];                    // 식사 화면용 음식 카테고리·목록 (프로시저 조회 결과)
$foodEntries = $exerciseEntries = $inquiries = []; // 오늘 식사, 오늘 운동, 문의 목록 배열
// 문의 게시판 페이지 번호(?p=1, 2, ...): 최소 1 ~ 최대 1,000,000으로 안전하게 제한
$boardPage = max(1, min(1000000, (int) input($_GET, 'p')));
$hasMore = false;                             // 문의 목록에 다음 페이지가 있는지 여부

try {
    $db = connectDatabase(); // Oracle DB 연결
    $databaseReady = true;
    // 식사 기록 페이지일 때는 Oracle 저장 프로시저(sp_list_food_items)로 최신 음식 카탈로그를 불러옵니다.
    if ($page === 'food') {
        [$foodGroups, $foods] = loadFoodCatalog($db);
    }

    // 폼 제출(기록 추가 또는 삭제) 처리
    if ($isPost) {
        try {
            checkFormToken($fields); // CSRF 토큰 검증

            $intent = input($fields, 'intent');
            $result = 'saved'; // 성공 리다이렉트 시 띄울 알림 종류(?result=saved 또는 removed)
            if ($intent === 'remove' && $page !== 'inquiries') {
                removeEntry($db, $page, input($fields, 'id'), $owner, $today);
                $result = 'removed';
            } elseif ($intent === 'add') {
                // PHP 8 match 식: 현재 $page 값에 따라 알맞은 저장 함수를 실행합니다.
                match ($page) {
                    'food' => saveFood($db, $foods, $fields, $owner, $now),
                    'exercise' => saveExercise($db, $activities, $fields, $owner, $now),
                    'inquiries' => saveInquiry($db, $fields, $owner, $now),
                };
            } else {
                throw new InvalidArgumentException('요청을 확인할 수 없습니다.');
            }

            // 저장/삭제 성공 후 GET으로 리다이렉트(PRG 패턴)해 새로고침 중복 저장을 막습니다.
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

    // 화면에 표시할 목록 조회
    if ($page === 'inquiries') {
        // 한 페이지에 12건을 보여주되, 다음 페이지가 있는지 확인하려고 일부러 13건을 조회합니다.
        $offset = ($boardPage - 1) * 12;
        $inquiries = $db->queryAll(
            'SELECT title, body, created_at FROM inquiries ORDER BY created_at DESC, id DESC OFFSET ' . $offset . ' ROWS FETCH NEXT 13 ROWS ONLY'
        );
        $hasMore = count($inquiries) > 12;            // 13건이 나왔으면 다음 페이지가 존재함
        $inquiries = array_slice($inquiries, 0, 12);  // 화면에는 앞 12건만 잘라서 출력
    } else {
        // 식사·운동 화면에서는 오늘 섭취 합계와 소모 합계를 함께 보여주기 위해 두 목록을 모두 읽습니다.
        [$foodEntries, $exerciseEntries] = dayEntries($db, $owner, $today);
    }
} catch (RuntimeException $exception) {
    $databaseReady = false;
    http_response_code(503);
    $error = '기록을 불러올 수 없습니다. 잠시 후 다시 시도해 주세요.';
    error_log('Health Planner: database request failed (' . $exception->getCode() . ').');
}

// 오류가 없고 URL에 ?result=saved 또는 ?result=removed가 있으면 사용자 안내 문구를 만듭니다.
$notice = $error === '' ? match (input($_GET, 'result')) {
    'saved' => $page === 'inquiries' ? '문의를 등록했습니다.' : '오늘 기록을 저장했습니다.',
    'removed' => '기록을 삭제했습니다.',
    default => '',
} : '';

// array_column(..., 'calories')로 각 기록의 칼로리 값만 뽑아 array_sum()으로 오늘 합계를 구합니다.
$foodTotal = array_sum(array_column($foodEntries, 'calories'));
$exerciseTotal = array_sum(array_column($exerciseEntries, 'calories'));

// 최종 HTML 화면(공통 레이아웃 + 본문 템플릿)을 렌더링합니다.
require dirname(__DIR__) . '/app/views/layout.php';

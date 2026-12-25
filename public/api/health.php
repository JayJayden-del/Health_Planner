<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// ============================================================================
// 서버 상태 확인 API (/api/health.php)
// PHP 서버와 Oracle DB 연결이 정상인지 JSON({"status":"ok"})으로 응답합니다.
// ============================================================================

// 응답 형식을 UTF-8 JSON으로 지정하고 캐시를 끕니다.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

// 현재 HTTP 요청 메서드(GET, POST, HEAD 등)를 확인합니다.
$method = $_SERVER['REQUEST_METHOD'];

// 상태 확인은 읽기 전용이므로 GET과 HEAD만 허용하고, POST 등은 405 Method Not Allowed로 거부합니다.
if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD');
    http_response_code(405);
    echo '{"status":"method_not_allowed"}';
    exit;
}

// dirname(__DIR__, 2)는 현재 폴더(public/api)에서 두 단계 위(프로젝트 루트) 경로를 뜻합니다.
require_once dirname(__DIR__, 2) . '/config/database.php';

$status = 'ok'; // 기본 상태값

try {
    // Oracle의 가장 가벼운 연결 확인 쿼리(SELECT 1 FROM DUAL)를 실행해 DB 응답을 테스트합니다.
    connectDatabase()->queryScalar('SELECT 1 FROM DUAL');
} catch (RuntimeException $error) {
    // DB에 연결할 수 없으면 HTTP 503 상태 코드와 실패 상태를 반환합니다.
    http_response_code(503);
    $status = 'database_unavailable';
}

// HEAD 요청은 헤더만 보내고 본문을 비워야 하므로 GET 요청일 때만 JSON 본문을 출력합니다.
if ($method === 'GET') {
    echo json_encode(['status' => $status], JSON_THROW_ON_ERROR);
}

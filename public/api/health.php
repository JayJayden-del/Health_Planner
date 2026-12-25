<?php

declare(strict_types=1);

// 서버 상태 확인 API: PHP 실행 상태와 Oracle DB 연결(SELECT 1 FROM DUAL)을 JSON으로 반환한다.
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

$method = $_SERVER['REQUEST_METHOD'];

// GET과 HEAD 요청만 허용한다.
if ($method !== 'GET' && $method !== 'HEAD') {
    header('Allow: GET, HEAD');
    http_response_code(405);
    echo '{"status":"method_not_allowed"}';
    exit;
}

require_once dirname(__DIR__, 2) . '/config/database.php';

$status = 'ok';

try {
    connectDatabase()->queryScalar('SELECT 1 FROM DUAL');
} catch (RuntimeException $error) {
    http_response_code(503);
    $status = 'database_unavailable';
}

if ($method === 'GET') {
    echo json_encode(['status' => $status], JSON_THROW_ON_ERROR);
}

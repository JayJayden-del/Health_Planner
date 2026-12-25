<?php

declare(strict_types=1);

// 개발 자동 새로고침(dev-reload.js)이 주기적으로 조회하는 현재 파일 리비전 해시 엔드포인트
require_once dirname(__DIR__, 2) . '/app/development.php';

header('Cache-Control: no-store');

// 개발 리로드가 꺼진 운영 환경에서는 404를 반환한다.
if (!developmentReloadEnabled()) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo developmentRevision();

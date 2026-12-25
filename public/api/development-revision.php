<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// ============================================================================
// 개발 자동 새로고침 리비전 API (/api/development-revision.php)
// 브라우저의 dev-reload.js가 3.5초마다 이 주소를 호출해 파일 변경 여부를 확인합니다.
// ============================================================================

// 개발 리비전 계산 함수들이 들어있는 app/development.php를 불러옵니다.
require_once dirname(__DIR__, 2) . '/app/development.php';

// 항상 최신 리비전을 받도록 브라우저 캐시를 끕니다.
header('Cache-Control: no-store');

// 개발 리로드 환경 변수(HEALTH_PLANNER_DEV_RELOAD=1)가 꺼져 있으면 404를 반환해 운영 환경에서는 숨깁니다.
if (!developmentReloadEnabled()) {
    http_response_code(404);
    exit;
}

// 순수 텍스트(text/plain)로 현재 프로젝트 파일들의 SHA-256 리비전 해시를 출력합니다.
header('Content-Type: text/plain; charset=utf-8');
echo developmentRevision();

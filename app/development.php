<?php
// 엄격한 타입 검사 활성화
declare(strict_types=1);

// Apache/PHP 환경 변수 HEALTH_PLANNER_DEV_RELOAD가 '1'로 설정되어 있는지 확인합니다.
// 개발 환경에서만 자동 새로고침 기능을 켜기 위한 스위치입니다.
function developmentReloadEnabled(): bool
{
    return getenv('HEALTH_PLANNER_DEV_RELOAD') === '1';
}

// 프로젝트의 PHP·CSS·JS 파일 내용을 모두 합쳐 SHA-256 지문(해시 문자열)을 만듭니다.
// 파일이 한 글자라도 바뀌면 이 해시가 달라지므로 브라우저(dev-reload.js)가 변경을 감지할 수 있습니다.
function developmentRevision(): string
{
    $root = dirname(__DIR__);         // 프로젝트 루트 경로
    $context = hash_init('sha256');   // 여러 파일을 이어서 해시하기 위한 SHA-256 해시 컨텍스트 초기화

    // 감시할 파일 패턴 목록을 순회합니다.
    foreach (['app/*.php', 'app/views/*.php', 'public/*.php', 'public/api/*.php', 'public/assets/*.css', 'public/assets/*.js'] as $pattern) {
        // glob()은 와일드카드(*)에 일치하는 실제 파일 경로 목록을 배열로 돌려줍니다. (실패 시 ?: [] 로 빈 배열 처리)
        foreach (glob($root . '/' . $pattern) ?: [] as $file) {
            // 파일 상대 경로와 파일 본문을 해시에 누적합니다. (\0은 경계 구분용 널 바이트)
            hash_update($context, substr($file, strlen($root)) . "\0");
            @hash_update_file($context, $file);
            hash_update($context, "\0");
        }
    }

    return hash_final($context); // 64자 16진수 SHA-256 해시 문자열 반환
}

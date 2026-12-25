<?php

declare(strict_types=1);

// 개발 서버 환경 변수(HEALTH_PLANNER_DEV_RELOAD=1)가 켜져 있는지 확인한다.
function developmentReloadEnabled(): bool
{
    return getenv('HEALTH_PLANNER_DEV_RELOAD') === '1';
}

// 주요 PHP·CSS·JS 파일들의 내용을 해시해 개발 중 파일 변경 감지 리비전 문자열을 생성한다.
function developmentRevision(): string
{
    $root = dirname(__DIR__);
    $context = hash_init('sha256');

    foreach (['app/*.php', 'app/views/*.php', 'public/*.php', 'public/api/*.php', 'public/assets/*.css', 'public/assets/*.js'] as $pattern) {
        foreach (glob($root . '/' . $pattern) ?: [] as $file) {
            hash_update($context, substr($file, strlen($root)) . "\0");
            @hash_update_file($context, $file);
            hash_update($context, "\0");
        }
    }

    return hash_final($context);
}

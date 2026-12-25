<?php

declare(strict_types=1);

function developmentReloadEnabled(): bool
{
    return getenv('HEALTH_PLANNER_DEV_RELOAD') === '1';
}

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

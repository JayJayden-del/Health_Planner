<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/app/development.php';

header('Cache-Control: no-store');

if (!developmentReloadEnabled()) {
    http_response_code(404);
    exit;
}

header('Content-Type: text/plain; charset=utf-8');
echo developmentRevision();

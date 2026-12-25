<?php

declare(strict_types=1);

function connectDatabase(): PDO
{
    $localFile = __DIR__ . '/database.local.ini';
    $local = is_file($localFile) ? parse_ini_file($localFile, false, INI_SCANNER_RAW) : [];

    if ($local === false) {
        throw new RuntimeException('Invalid local database configuration.');
    }

    $setting = static function (string $key, string $default = '') use ($local): string {
        $value = getenv($key);
        return $value === false ? ($local[$key] ?? $default) : $value;
    };

    $host = $setting('DB_HOST', '127.0.0.1');
    $port = $setting('DB_PORT', '3306');
    $name = $setting('DB_NAME', 'health_planner');
    $user = $setting('DB_USER', 'health_planner_app');
    $password = $setting('DB_PASSWORD');

    if ($password === '') {
        throw new RuntimeException('Database credentials are missing.');
    }

    return new PDO(
        "mysql:host={$host};port={$port};dbname={$name};charset=utf8mb4",
        $user,
        $password,
        [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_TIMEOUT => 3,
        ]
    );
}

<?php
declare(strict_types=1);

function jembar_db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $host = getenv('JEMBAR_DB_HOST') ?: '127.0.0.1';
    $port = getenv('JEMBAR_DB_PORT') ?: '3306';
    $name = getenv('JEMBAR_DB_NAME') ?: 'jembar_drive';
    $user = getenv('JEMBAR_DB_USER') ?: 'root';
    $pass = getenv('JEMBAR_DB_PASS') ?: '';

    $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);

    $pdo = new PDO($dsn, $user, $pass, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    $pdo->exec("SET NAMES utf8mb4 COLLATE utf8mb4_0900_ai_ci");

    return $pdo;
}

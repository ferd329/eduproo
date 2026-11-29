<?php
require_once __DIR__ . '/config.php';

function edupro_database(): PDO {
    static $connection = null;
    if ($connection instanceof PDO) return $connection;

    $host = getenv('DB_HOST') ?: (defined('DB_HOST') ? (string)DB_HOST : '127.0.0.1');
    $port = (int)(getenv('DB_PORT') ?: (defined('DB_PORT') ? DB_PORT : 3306));
    $name = getenv('DB_NAME') ?: (defined('DB_NAME') ? (string)DB_NAME : 'edupro_quimica');
    $user = getenv('DB_USER') ?: (defined('DB_USER') ? (string)DB_USER : 'root');
    $password = getenv('DB_PASSWORD') ?: (defined('DB_PASSWORD') ? (string)DB_PASSWORD : '');

    $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $host, $port, $name);
    $connection = new PDO($dsn, $user, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);

    return $connection;
}

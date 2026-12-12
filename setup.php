<?php
declare(strict_types=1);

$configPath = __DIR__ . DIRECTORY_SEPARATOR . 'config.json';
if (file_exists($configPath)) {
    http_response_code(403);
    header('Content-Type: text/plain');
    echo 'Terminal is already configured.';
    exit;
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Content-Type: text/plain');
    echo 'Terminal setup endpoint. Send a POST password field to configure the administrator.';
    exit;
}

$password = (string) ($_POST['password'] ?? '');
if (strlen($password) < 8) {
    http_response_code(422);
    echo 'Password must be at least 8 characters.';
    exit;
}

$config = [
    'db_type' => 'sqlite',
    'admin_password_hash' => password_hash($password, PASSWORD_DEFAULT),
];

try {
    $server = new PDO('mysql:host=127.0.0.1;port=3306;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $server->exec('CREATE DATABASE IF NOT EXISTS crown_saloon CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');
    $pdo = new PDO('mysql:host=127.0.0.1;port=3306;dbname=crown_saloon;charset=utf8mb4', 'root', '', [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    ]);
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS appointments (
            id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
            customer_name VARCHAR(150) NOT NULL,
            phone VARCHAR(50) NOT NULL,
            preferred_date DATE NOT NULL,
            service VARCHAR(100) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT "new",
            created_at DATETIME NOT NULL
        ) ENGINE=InnoDB'
    );
    $config['db_type'] = 'mysql';
    $config['mysql_host'] = '127.0.0.1';
    $config['mysql_port'] = '3306';
    $config['mysql_database'] = 'crown_saloon';
    $config['mysql_user'] = 'root';
    $config['mysql_password'] = '';
} catch (Throwable $error) {
    $pdo = new PDO('sqlite:' . __DIR__ . DIRECTORY_SEPARATOR . 'appointments.sqlite');
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->exec(
        'CREATE TABLE IF NOT EXISTS appointments (
            id INTEGER PRIMARY KEY AUTOINCREMENT,
            customer_name TEXT NOT NULL,
            phone TEXT NOT NULL,
            preferred_date TEXT NOT NULL,
            service TEXT NOT NULL,
            status TEXT NOT NULL DEFAULT "new",
            created_at TEXT NOT NULL
        )'
    );
}

file_put_contents($configPath, json_encode($config, JSON_PRETTY_PRINT));

header('Content-Type: text/plain');
echo 'Crown Saloon appointment terminal configured.';

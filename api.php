<?php
declare(strict_types=1);
session_set_cookie_params(['httponly' => true, 'samesite' => 'Strict']);
session_start();
header('Content-Type: application/json');

$root = __DIR__;
$configFile = $root . DIRECTORY_SEPARATOR . 'config.json';
if (!file_exists($configFile)) {
    http_response_code(503);
    echo json_encode(['ok' => false, 'error' => 'Terminal has not been configured.']);
    exit;
}

$config = json_decode((string) file_get_contents($configFile), true);
$dbType = $config['db_type'] ?? 'sqlite';

try {
    if ($dbType === 'mysql') {
        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            $config['mysql_host'] ?? '127.0.0.1',
            $config['mysql_port'] ?? '3306',
            $config['mysql_database'] ?? 'crown_saloon'
        );
        $pdo = new PDO($dsn, $config['mysql_user'] ?? 'root', $config['mysql_password'] ?? '', [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    } else {
        $pdo = new PDO('sqlite:' . $root . DIRECTORY_SEPARATOR . 'appointments.sqlite', null, null, [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        ]);
    }
} catch (Throwable $error) {
    if ($dbType === 'mysql') {
        try {
            $pdo = new PDO('sqlite:' . $root . DIRECTORY_SEPARATOR . 'appointments.sqlite', null, null, [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
        } catch (Throwable $fallbackError) {
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Database unavailable.']);
            exit;
        }
    } else {
        http_response_code(500);
        echo json_encode(['ok' => false, 'error' => 'Database unavailable.']);
        exit;
    }
}

if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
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
} else {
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

$action = $_GET['action'] ?? '';

if ($action === 'create') {
    $input = json_decode((string) file_get_contents('php://input'), true);
    if (!is_array($input)) {
        $input = $_POST;
    }

    $name = trim((string) ($input['name'] ?? ''));
    $phone = trim((string) ($input['phone'] ?? ''));
    $date = trim((string) ($input['date'] ?? ''));
    $service = trim((string) ($input['service'] ?? ''));

    if ($name === '' || $phone === '' || $date === '' || $service === '') {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Please complete all appointment fields.']);
        exit;
    }
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Please choose a valid appointment date.']);
        exit;
    }

    $statement = $pdo->prepare(
        'INSERT INTO appointments (customer_name, phone, preferred_date, service, status, created_at)
         VALUES (?, ?, ?, ?, ?, ?)'
    );
    $statement->execute([$name, $phone, $date, $service, 'new', gmdate('Y-m-d H:i:s')]);
    $id = (int) $pdo->lastInsertId();

    echo json_encode(['ok' => true, 'id' => $id, 'message' => 'Appointment received.']);
    exit;
}

if ($action === 'login') {
    $input = json_decode((string) file_get_contents('php://input'), true);
    $password = is_array($input) ? (string) ($input['password'] ?? '') : '';
    if (!password_verify($password, (string) ($config['admin_password_hash'] ?? ''))) {
        http_response_code(401);
        echo json_encode(['ok' => false, 'error' => 'Incorrect password.']);
        exit;
    }
    session_regenerate_id(true);
    $_SESSION['crown_admin'] = true;
    echo json_encode(['ok' => true]);
    exit;
}

if ($action === 'logout') {
    $_SESSION = [];
    session_destroy();
    echo json_encode(['ok' => true]);
    exit;
}

if (!($_SESSION['crown_admin'] ?? false)) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'Please sign in.']);
    exit;
}

if ($action === 'list') {
    $statement = $pdo->query(
        'SELECT id, customer_name, phone, preferred_date, service, status, created_at
         FROM appointments ORDER BY created_at DESC'
    );
    echo json_encode(['ok' => true, 'appointments' => $statement->fetchAll()]);
    exit;
}

if ($action === 'update') {
    $input = json_decode((string) file_get_contents('php://input'), true);
    $id = (int) ($input['id'] ?? 0);
    $status = (string) ($input['status'] ?? '');
    if ($id < 1 || !in_array($status, ['new', 'confirmed', 'completed', 'cancelled'], true)) {
        http_response_code(422);
        echo json_encode(['ok' => false, 'error' => 'Invalid update.']);
        exit;
    }
    $statement = $pdo->prepare('UPDATE appointments SET status = ? WHERE id = ?');
    $statement->execute([$status, $id]);
    echo json_encode(['ok' => true]);
    exit;
}

http_response_code(400);
echo json_encode(['ok' => false, 'error' => 'Unknown action.']);

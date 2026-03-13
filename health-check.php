<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/database.php';

$health = [
    'status' => 'OK',
    'timestamp' => date('c'),
    'checks' => []
];

// Database
try {
    $db = Database::getInstance();
    $pdo = $db->getPDO();
    $stmt = $pdo->query('SELECT COUNT(*) as c FROM users');
    $health['checks']['database'] = 'OK (' . $stmt->fetch()['c'] . ' users)';
} catch (Exception $e) {
    $health['checks']['database'] = 'ERROR: ' . $e->getMessage();
    $health['status'] = 'ERROR';
}

// File permissions
foreach (['data', 'logs', 'cache'] as $dir) {
    $path = BASE_PATH . '/' . $dir;
    $health['checks']["dir_$dir"] = is_writable($path) ? 'OK' : 'NOT_WRITABLE';
    if (!is_writable($path)) $health['status'] = 'WARNING';
}

// Questions file
if (file_exists(QUESTIONS_PATH)) {
    $data = json_decode(file_get_contents(QUESTIONS_PATH), true);
    $count = isset($data['questions']) ? count($data['questions']) : 0;
    $health['checks']['questions'] = "OK ($count questions)";
} else {
    $health['checks']['questions'] = 'MISSING';
    $health['status'] = 'ERROR';
}

// Memory
$health['checks']['memory'] = round(memory_get_usage(true) / 1024 / 1024, 2) . 'MB';
$health['checks']['php_version'] = PHP_VERSION;

header('Content-Type: application/json');
echo json_encode($health, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);

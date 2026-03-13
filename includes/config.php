<?php
session_start();

// Environment detection
function detectEnvironment() {
    $isProduction = (
        isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' &&
        !in_array($_SERVER['HTTP_HOST'] ?? '', ['localhost', '127.0.0.1']) &&
        !str_contains($_SERVER['HTTP_HOST'] ?? '', '.local')
    );
    return $isProduction ? 'production' : 'development';
}

$env = detectEnvironment();

if ($env === 'production') {
    error_reporting(0);
    ini_set('display_errors', 0);
    define('DEBUG_MODE', false);
    define('SESSION_TIMEOUT', 86400);
} else {
    error_reporting(E_ALL);
    ini_set('display_errors', 1);
    define('DEBUG_MODE', true);
    define('SESSION_TIMEOUT', 3600);
}

// Paths
define('BASE_PATH', dirname(__DIR__));
define('DB_PATH', BASE_PATH . '/data/database.sqlite');
define('QUESTIONS_PATH', BASE_PATH . '/data/questions.json');

// Security headers
function setSecurityHeaders() {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('X-XSS-Protection: 1; mode=block');
    if (detectEnvironment() === 'production') {
        header('Strict-Transport-Security: max-age=31536000');
    }
    header("Content-Security-Policy: default-src 'self'; script-src 'self' 'unsafe-inline'; style-src 'self' 'unsafe-inline'; img-src 'self' data:");
}

// Error logging
function logError($message, $context = []) {
    $logFile = BASE_PATH . '/logs/error.log';
    $timestamp = date('Y-m-d H:i:s');
    $contextStr = !empty($context) ? json_encode($context) : '';
    $logEntry = "[$timestamp] $message $contextStr\n";

    if (file_exists($logFile) && filesize($logFile) > 10 * 1024 * 1024) {
        rename($logFile, $logFile . '.old');
    }

    file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
}

// JSON response helper
function jsonResponse($data, $statusCode = 200) {
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE);
    exit;
}

// Auth check helper
function requireAuth() {
    if (empty($_SESSION['user_id'])) {
        jsonResponse(['error' => 'Oturum açmanız gerekiyor'], 401);
    }
    return $_SESSION['user_id'];
}

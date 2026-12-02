<?php
declare(strict_types=1);

require __DIR__ . '/config.php';

// Everything is stored and compared in UTC; DISPLAY_TIMEZONE is only for showing times.
date_default_timezone_set('UTC');

$logDir = (string) env('LOG_DIR', dirname(__DIR__) . '/storage/logs');
ini_set('log_errors', '1');
ini_set('error_log', $logDir . '/php-errors.log');
if (APP_ENV === 'development') {
    ini_set('display_errors', '1');
    error_reporting(E_ALL);
} else {
    ini_set('display_errors', '0');
}

const DEPARTMENTS = [
    'Agric Education',
    'Business Education',
    'Computer and Robotics Education',
    'Home Economics and Hospitality Management Education',
    'Industrial and Technical Education',
];

const LEVELS = ['100 Level', '200 Level', '300 Level', '400 Level'];

require __DIR__ . '/helpers.php';
require __DIR__ . '/security.php';
require __DIR__ . '/election.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/otp.php';
require __DIR__ . '/mailer.php';
require __DIR__ . '/integrity.php';
require __DIR__ . '/approvals.php';
require __DIR__ . '/icons.php';
require __DIR__ . '/layout.php';

if (strlen(APP_SECRET) < 32) {
    http_response_code(500);
    exit('APP_SECRET is missing or too short. Set it in the .env file (see .env.example).');
}

if (PHP_SAPI === 'cli') {
    return;
}

// Committee pages answer only under the secret folder name.
if (ADMIN_PATH !== '' && is_admin_script()) {
    $requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH);
    if (!str_contains($requestPath, '/' . ADMIN_PATH . '/')) {
        not_found();
    }
}

if (FORCE_HTTPS && !is_https()) {
    header('Location: https://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
    exit;
}

send_security_headers();
start_secure_session();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify_request();
}

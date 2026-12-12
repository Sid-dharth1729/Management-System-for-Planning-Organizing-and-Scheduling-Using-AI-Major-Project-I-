<?php
/**
 * Application Configuration
 *
 * Centralizes application constants, environment settings, and automatic
 * base URL detection so the project works cleanly inside any XAMPP subfolder
 * (e.g. http://localhost/Event-Management) or PHP built-in server.
 */

if (session_status() === PHP_SESSION_NONE && !headers_sent()) {
    // Configure secure session cookie parameters before starting the session
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => $isHttps,
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('Asia/Kolkata');

define('APP_NAME', 'EventAI Planner');
define('APP_FULL_TITLE', 'Management System for Planning, Organizing & Scheduling Using AI');
define('APP_VERSION', '1.0.0');

// Database Credentials (Standard XAMPP Defaults)
define('DB_HOST', '127.0.0.1');
define('DB_PORT', 3306);
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'event_management');

// Pagination Defaults
define('ITEMS_PER_PAGE', 8);

/**
 * Automatically determine the application base URL relative to web root.
 */
if (!defined('BASE_URL')) {
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? str_replace('\\', '/', realpath($_SERVER['DOCUMENT_ROOT'])) : '';
    $appRoot = str_replace('\\', '/', realpath(__DIR__ . '/..'));

    if ($docRoot !== '' && strpos($appRoot, $docRoot) === 0) {
        $relativePath = substr($appRoot, strlen($docRoot));
        define('BASE_URL', rtrim($relativePath, '/'));
    } else {
        define('BASE_URL', '');
    }
}

/**
 * Build a URL relative to the application root.
 */
function app_url(string $path = ''): string
{
    $cleanPath = ltrim($path, '/');
    if (BASE_URL === '') {
        return '/' . $cleanPath;
    }
    return BASE_URL . '/' . $cleanPath;
}

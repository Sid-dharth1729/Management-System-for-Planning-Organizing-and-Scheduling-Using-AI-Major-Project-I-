<?php
/**
 * MySQLi Database Connection
 *
 * Uses MySQLi only (no PDO) with UTF-8mb4 encoding and safe error handling.
 */

require_once __DIR__ . '/config.php';

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

function get_db_connection(): mysqli
{
    static $conn = null;

    if ($conn instanceof mysqli) {
        return $conn;
    }

    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
        $conn->set_charset('utf8mb4');
        return $conn;
    } catch (mysqli_sql_exception $e) {
        error_log('Database connection error: ' . $e->getMessage());
        http_response_code(500);
        die(
            '<div style="font-family:system-ui,sans-serif;max-width:640px;margin:48px auto;padding:24px;border:1px solid #f5c2c7;background:#f8d7da;color:#842029;border-radius:8px;">'
            . '<h3 style="margin-top:0;">Database Connection Unavailable</h3>'
            . '<p>Could not connect to the MySQL database <strong>' . htmlspecialchars(DB_NAME) . '</strong>.</p>'
            . '<p style="margin-bottom:0;">Please ensure MySQL is running in XAMPP and that <code>database.sql</code> has been imported.</p>'
            . '</div>'
        );
    }
}

$conn = get_db_connection();

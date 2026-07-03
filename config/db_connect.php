<?php
declare(strict_types=1);

/**
 * Database Connection — Venduxe
 * Connects to luxury_apparel_db via mysqli using default XAMPP credentials.
 * Returns a $conn object used by all Models.
 */

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_NAME', 'luxury_apparel_db');
define('DB_PORT', 3306);

/**
 * BASE_URL — subfolder prefix for all root-relative URLs.
 * Set to '' (empty string) if the app runs at document root.
 * Set to '/venduxe' for http://localhost/venduxe/ on XAMPP.
 */
define('BASE_URL', '/venduxe');

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME, DB_PORT);
    $conn->set_charset('utf8mb4');
} catch (mysqli_sql_exception $e) {
    // In production, log this error instead of exposing it.
    http_response_code(500);
    die(json_encode([
        'success' => false,
        'message' => 'Database connection failed. Please try again later.'
    ]));
}

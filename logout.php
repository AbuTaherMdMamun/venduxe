<?php
declare(strict_types=1);

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

require_once __DIR__ . '/controllers/AuthController.php';

// handleLogout() destroys the session and redirects to /login.php?signed_out=1
$auth = new AuthController($conn);
$auth->handleLogout();

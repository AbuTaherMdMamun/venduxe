<?php
declare(strict_types=1);

/**
 * auth.php — Venduxe
 * Session helpers and role-based access guards.
 * Include at the top of any protected page.
 */

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

/**
 * Require the user to be logged in.
 * Redirects to login.php if not authenticated.
 */
function require_login(): void {
    if (empty($_SESSION['user_id'])) {
        header('Location: ' . BASE_URL . '/login.php');
        exit;
    }
}

/**
 * Require the user to have a specific role.
 * Redirects to login.php if the role doesn't match.
 *
 * @param string|string[] $roles  Allowed role(s).
 */
function require_role(string|array $roles): void {
    require_login();
    $roles = (array) $roles;
    if (!in_array($_SESSION['role'] ?? '', $roles, true)) {
        // Redirect unauthorised users back to login
        header('Location: ' . BASE_URL . '/login.php?error=unauthorised');
        exit;
    }
}

/**
 * Check if the current user is logged in.
 */
function is_logged_in(): bool {
    return !empty($_SESSION['user_id']);
}

/**
 * Return the current user's role, or null if not logged in.
 */
function current_role(): ?string {
    return $_SESSION['role'] ?? null;
}

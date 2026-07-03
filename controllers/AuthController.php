<?php
declare(strict_types=1);

/**
 * AuthController.php — Venduxe
 *
 * Handles registration, login, and logout flows.
 * Included directly by login.php, register.php, and logout.php.
 *
 * Session structure written on successful login:
 *   $_SESSION['user_id']    int
 *   $_SESSION['user_name']  string
 *   $_SESSION['user_email'] string
 *   $_SESSION['role']       'customer'|'staff'|'stock_manager'|'admin'
 *
 * Flash message structure (stored in session across redirect):
 *   $_SESSION['flash']['type']    'success'|'error'|'info'
 *   $_SESSION['flash']['message'] string
 */

require_once __DIR__ . '/../config/db_connect.php';
require_once __DIR__ . '/../models/UserModel.php';

class AuthController
{
    private UserModel $userModel;

    /** Role → dashboard URL map. */
    private const ROLE_REDIRECTS = [
        'customer'      => '/customer/dashboard.php',
        'staff'         => '/staff/dashboard.php',
        'stock_manager' => '/stock_manager/dashboard.php',
        'admin'         => '/admin/dashboard.php',
    ];

    public function __construct(mysqli $conn)
    {
        $this->userModel = new UserModel($conn);
    }

    // =========================================================================
    // PUBLIC HANDLERS  (called at top of each auth page on POST)
    // =========================================================================

    /**
     * Process the login form (POST /login.php).
     * On success: writes session and redirects to the role dashboard.
     * On failure: writes a flash error and redirects back to login.php.
     */
    public function handleLogin(): void
    {
        // Only act on POST
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $email    = trim((string) filter_input(INPUT_POST, 'email',    FILTER_SANITIZE_EMAIL));
        $password = (string) ($_POST['password'] ?? '');

        // ── Basic presence validation ──────────────────────────────────────
        if ($email === '' || $password === '') {
            self::setFlash('error', 'Please enter your email and password.');
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }

        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            self::setFlash('error', 'Please enter a valid email address.');
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }

        // ── Attempt authentication ─────────────────────────────────────────
        $user = $this->userModel->attemptLogin($email, $password);

        if ($user === null) {
            // Deliberately vague — do not reveal whether email exists
            self::setFlash('error', 'Invalid email or password. Please try again.');
            header('Location: ' . BASE_URL . '/login.php');
            exit;
        }

        // ── Write session ──────────────────────────────────────────────────
        session_regenerate_id(true); // Prevent session fixation

        $_SESSION['user_id']    = (int)    $user['id'];
        $_SESSION['user_name']  = (string) $user['name'];
        $_SESSION['user_email'] = (string) $user['email'];
        $_SESSION['role']       = (string) $user['role'];

        // ── Role-based redirect ────────────────────────────────────────────
        $this->redirectByRole($user['role']);
    }

    /**
     * Process the registration form (POST /register.php).
     * On success: creates account, logs the user in, redirects to /customer/dashboard.php.
     * On failure: writes a flash error and redirects back to register.php.
     */
    public function handleRegister(): void
    {
        if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
            return;
        }

        $name            = trim((string) filter_input(INPUT_POST, 'name',             FILTER_DEFAULT));
        $email           = trim((string) filter_input(INPUT_POST, 'email',            FILTER_SANITIZE_EMAIL));
        $password        = (string) ($_POST['password']         ?? '');
        $passwordConfirm = (string) ($_POST['password_confirm'] ?? '');

        // ── Validation ─────────────────────────────────────────────────────

        $errors = $this->validateRegistration($name, $email, $password, $passwordConfirm);

        if (!empty($errors)) {
            self::setFlash('error', implode(' ', $errors));
            // Preserve entered values so the form can repopulate
            $_SESSION['reg_old'] = compact('name', 'email');
            header('Location: ' . BASE_URL . '/register.php');
            exit;
        }

        // ── Email uniqueness ───────────────────────────────────────────────
        if ($this->userModel->emailExists($email)) {
            self::setFlash('error', 'An account with this email already exists. Please sign in.');
            $_SESSION['reg_old'] = compact('name', 'email');
            header('Location: ' . BASE_URL . '/register.php');
            exit;
        }

        // ── Create account ─────────────────────────────────────────────────
        $newUserId = $this->userModel->register($name, $email, $password);

        if ($newUserId === false) {
            self::setFlash('error', 'We could not create your account. Please try again.');
            header('Location: ' . BASE_URL . '/register.php');
            exit;
        }

        // ── Auto-login the new customer ────────────────────────────────────
        session_regenerate_id(true);

        $_SESSION['user_id']    = $newUserId;
        $_SESSION['user_name']  = $name;
        $_SESSION['user_email'] = $email;
        $_SESSION['role']       = 'customer';

        self::setFlash('success', 'Welcome to Venduxe, ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '.');

        header('Location: ' . BASE_URL . '/customer/dashboard.php');
        exit;
    }

    /**
     * Destroy the session and redirect to the login page (GET /logout.php).
     */
    public function handleLogout(): void
    {
        // Unset all session variables
        $_SESSION = [];

        // Destroy the session cookie
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $params['path'],
                $params['domain'],
                $params['secure'],
                $params['httponly']
            );
        }

        session_destroy();

        header('Location: ' . BASE_URL . '/login.php?signed_out=1');
        exit;
    }

    // =========================================================================
    // FLASH MESSAGES  (static — callable without an AuthController instance)
    // =========================================================================

    /**
     * Store a flash message in the session for display after a redirect.
     *
     * @param 'success'|'error'|'info' $type
     */
    public static function setFlash(string $type, string $message): void
    {
        $_SESSION['flash'] = [
            'type'    => $type,
            'message' => $message,
        ];
    }

    /**
     * Retrieve and immediately clear the flash message from the session.
     * Returns null if no flash is set.
     *
     * @return array{type:string,message:string}|null
     */
    public static function getFlash(): ?array
    {
        if (!empty($_SESSION['flash'])) {
            $flash = $_SESSION['flash'];
            unset($_SESSION['flash']);
            return $flash;
        }

        return null;
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    /**
     * Map a user role to its dashboard URL and redirect.
     */
    private function redirectByRole(string $role): void
    {
        $url = self::ROLE_REDIRECTS[$role] ?? '/index.php';
        header('Location: ' . $url);
        exit;
    }

    /**
     * Validate registration input fields.
     *
     * @return string[]  List of human-readable error messages.
     */
    private function validateRegistration(
        string $name,
        string $email,
        string $password,
        string $passwordConfirm
    ): array {
        $errors = [];

        if ($name === '') {
            $errors[] = 'Full name is required.';
        } elseif (mb_strlen($name) < 2) {
            $errors[] = 'Name must be at least 2 characters.';
        } elseif (mb_strlen($name) > 100) {
            $errors[] = 'Name may not exceed 100 characters.';
        }

        if ($email === '') {
            $errors[] = 'Email address is required.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Please enter a valid email address.';
        }

        if ($password === '') {
            $errors[] = 'Password is required.';
        } elseif (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters.';
        } elseif (!preg_match('/[A-Z]/', $password) || !preg_match('/[0-9]/', $password)) {
            $errors[] = 'Password must contain at least one uppercase letter and one number.';
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'Passwords do not match.';
        }

        return $errors;
    }
}

<?php
declare(strict_types=1);

/**
 * UserModel.php — Venduxe
 *
 * Handles all database operations for the `users` table.
 * Responsibilities: registration, authentication, profile updates,
 * role promotion/demotion, and account activation toggling (Admin use).
 *
 * All queries use mysqli prepared statements — zero raw SQL concatenation.
 */
class UserModel
{
    private mysqli $conn;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
    }

    // =========================================================================
    // REGISTRATION & LOOKUP
    // =========================================================================

    /**
     * Create a new customer account.
     * Role is always forced to 'customer' — only admin can promote.
     *
     * @return int|false  The new user's ID on success, false on failure.
     */
    public function register(string $name, string $email, string $plainPassword): int|false
    {
        $passwordHash = password_hash($plainPassword, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $this->conn->prepare(
            'INSERT INTO users (name, email, password_hash, role)
             VALUES (?, ?, ?, \'customer\')'
        );
        $stmt->bind_param('sss', $name, $email, $passwordHash);

        if (!$stmt->execute()) {
            $stmt->close();
            return false;
        }

        $newId = (int) $this->conn->insert_id;
        $stmt->close();
        return $newId;
    }

    /**
     * Find a user row by email address.
     * Used during login to retrieve hash for password_verify().
     *
     * @return array|null  Associative row or null if not found.
     */
    public function findByEmail(string $email): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, name, email, password_hash, role, is_active
             FROM users
             WHERE email = ?
             LIMIT 1'
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();

        $result = $stmt->get_result();
        $row    = $result->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Find a user row by their primary key ID.
     *
     * @return array|null
     */
    public function findById(int $id): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, name, email, role, shipping_address, is_active, created_at
             FROM users
             WHERE id = ?
             LIMIT 1'
        );
        $stmt->bind_param('i', $id);
        $stmt->execute();

        $result = $stmt->get_result();
        $row    = $result->fetch_assoc();
        $stmt->close();

        return $row ?: null;
    }

    /**
     * Check whether an email address is already registered.
     */
    public function emailExists(string $email): bool
    {
        $stmt = $this->conn->prepare(
            'SELECT 1 FROM users WHERE email = ? LIMIT 1'
        );
        $stmt->bind_param('s', $email);
        $stmt->execute();
        $stmt->store_result();
        $exists = $stmt->num_rows > 0;
        $stmt->close();

        return $exists;
    }

    // =========================================================================
    // AUTHENTICATION
    // =========================================================================

    /**
     * Attempt a login. Returns the user array on success, null on failure.
     * Checks: email exists → account active → password matches.
     *
     * @return array|null  User row (without password_hash) on success.
     */
    public function attemptLogin(string $email, string $plainPassword): ?array
    {
        $user = $this->findByEmail($email);

        if ($user === null) {
            return null; // Email not found
        }

        if ((int) $user['is_active'] !== 1) {
            return null; // Account deactivated
        }

        if (!password_verify($plainPassword, $user['password_hash'])) {
            return null; // Wrong password
        }

        // Return a safe subset — never expose the hash outside the model
        unset($user['password_hash']);
        return $user;
    }

    // =========================================================================
    // PROFILE UPDATES (Customer self-service)
    // =========================================================================

    /**
     * Update a user's display name and shipping address.
     */
    public function updateProfile(int $userId, string $name, string $shippingAddress): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE users
             SET name = ?, shipping_address = ?
             WHERE id = ?'
        );
        $stmt->bind_param('ssi', $name, $shippingAddress, $userId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Change a user's password after verifying the current one.
     */
    public function changePassword(int $userId, string $currentPlain, string $newPlain): bool
    {
        // Fetch existing hash
        $stmt = $this->conn->prepare(
            'SELECT password_hash FROM users WHERE id = ? LIMIT 1'
        );
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $result = $stmt->get_result();
        $row    = $result->fetch_assoc();
        $stmt->close();

        if (!$row || !password_verify($currentPlain, $row['password_hash'])) {
            return false;
        }

        $newHash = password_hash($newPlain, PASSWORD_BCRYPT, ['cost' => 12]);

        $stmt = $this->conn->prepare(
            'UPDATE users SET password_hash = ? WHERE id = ?'
        );
        $stmt->bind_param('si', $newHash, $userId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    // =========================================================================
    // ADMIN — USER MANAGEMENT
    // =========================================================================

    /**
     * Return all users ordered by registration date (newest first).
     * Excludes password hashes.
     *
     * @return array[]
     */
    public function getAllUsers(): array
    {
        $stmt = $this->conn->prepare(
            'SELECT id, name, email, role, is_active, created_at
             FROM users
             ORDER BY created_at DESC'
        );
        $stmt->execute();
        $result = $stmt->get_result();
        $rows   = $result->fetch_all(MYSQLI_ASSOC);
        $stmt->close();

        return $rows;
    }

    /**
     * Update a user's role. Admin only.
     * Allowed roles mirror the ENUM in the schema.
     */
    public function updateRole(int $userId, string $newRole): bool
    {
        $allowed = ['customer', 'stock_manager', 'staff', 'admin'];
        if (!in_array($newRole, $allowed, true)) {
            return false;
        }

        $stmt = $this->conn->prepare(
            'UPDATE users SET role = ? WHERE id = ?'
        );
        $stmt->bind_param('si', $newRole, $userId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Toggle a user's active status (1 → 0 or 0 → 1). Admin only.
     */
    public function toggleActive(int $userId): bool
    {
        $stmt = $this->conn->prepare(
            'UPDATE users
             SET is_active = IF(is_active = 1, 0, 1)
             WHERE id = ?'
        );
        $stmt->bind_param('i', $userId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Set a user's active status explicitly. Admin only.
     */
    public function setActive(int $userId, bool $active): bool
    {
        $flag = $active ? 1 : 0;
        $stmt = $this->conn->prepare(
            'UPDATE users SET is_active = ? WHERE id = ?'
        );
        $stmt->bind_param('ii', $flag, $userId);
        $ok = $stmt->execute();
        $stmt->close();

        return $ok;
    }

    /**
     * Count total registered users.
     */
    public function countAll(): int
    {
        $result = $this->conn->query('SELECT COUNT(*) FROM users');
        return (int) $result->fetch_row()[0];
    }
}

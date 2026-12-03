<?php
declare(strict_types=1);

namespace EFood;

use InvalidArgumentException;
use PDO;
use PDOException;
use RuntimeException;

/**
 * Handles user registration, authentication, and profile management.
 */
final class AuthService
{
    public function __construct(private readonly PDO $pdo)
    {
    }

    /**
     * Registers a new customer account and signs them in.
     *
     * @return array<string, mixed>
     */
    public function register(
        string $fullName,
        string $contact,
        string $password,
        string $confirmPassword
    ): array {
        $fullName = trim($fullName);
        $contact = trim($contact);

        if (mb_strlen($fullName, 'UTF-8') < 2 || mb_strlen($fullName, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Full name must be between 2 and 120 characters.');
        }

        if ($contact === '' || mb_strlen($contact, 'UTF-8') > 160) {
            throw new InvalidArgumentException('Please enter a valid email address or phone number.');
        }

        $isEmail = str_contains($contact, '@');
        $email = null;
        $phone = null;

        if ($isEmail) {
            if (filter_var($contact, FILTER_VALIDATE_EMAIL) === false) {
                throw new InvalidArgumentException('Please enter a valid email address.');
            }
            $email = mb_strtolower($contact, 'UTF-8');
        } else {
            $normalizedPhone = Security::normalizeIdentifier($contact);
            if (!preg_match('/^\+?[0-9]{7,15}$/', $normalizedPhone)) {
                throw new InvalidArgumentException('Please enter a valid email address or 7–15 digit phone number.');
            }
            $phone = $normalizedPhone;
        }

        if (mb_strlen($password, 'UTF-8') < 6) {
            throw new InvalidArgumentException('Password must be at least 6 characters long.');
        }

        if (!hash_equals($password, $confirmPassword)) {
            throw new InvalidArgumentException('Passwords do not match.');
        }

        $identifier = Security::normalizeIdentifier($contact);

        $existing = $this->pdo->prepare('SELECT id FROM users WHERE identifier = :identifier LIMIT 1');
        $existing->execute(['identifier' => $identifier]);
        if ($existing->fetchColumn() !== false) {
            throw new InvalidArgumentException('An account with that email or phone already exists.');
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        try {
            $insert = $this->pdo->prepare(
                'INSERT INTO users (full_name, identifier, email, phone, address, password_hash, role)
                 VALUES (:full_name, :identifier, :email, :phone, :address, :password_hash, :role)'
            );
            $insert->execute([
                'full_name' => $fullName,
                'identifier' => $identifier,
                'email' => $email,
                'phone' => $phone,
                'address' => '',
                'password_hash' => $hash,
                'role' => 'customer',
            ]);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') {
                throw new InvalidArgumentException('An account with that email or phone already exists.');
            }
            throw new RuntimeException('Unable to create account right now.', 0, $e);
        }

        $userId = (int) $this->pdo->lastInsertId();
        $this->establishSession($userId);

        $user = $this->findUserById($userId);
        if ($user === null) {
            throw new RuntimeException('Registered user could not be loaded.');
        }

        return $user;
    }

    /**
     * Authenticates a user by email/phone identifier and password.
     *
     * @return array<string, mixed>
     */
    public function login(string $contact, string $password): array
    {
        $identifier = Security::normalizeIdentifier($contact);
        if ($identifier === '' || $password === '') {
            throw new InvalidArgumentException('Email or phone and password are required.');
        }

        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, identifier, email, phone, address, password_hash, role, created_at
             FROM users
             WHERE identifier = :identifier OR email = :email OR phone = :phone
             LIMIT 1'
        );
        $stmt->execute([
            'identifier' => $identifier,
            'email' => mb_strtolower(trim($contact), 'UTF-8'),
            'phone' => $identifier,
        ]);

        $row = $stmt->fetch();
        if ($row === false || !password_verify($password, (string) $row['password_hash'])) {
            throw new InvalidArgumentException('Invalid email/phone or password.');
        }

        if (password_needs_rehash((string) $row['password_hash'], PASSWORD_DEFAULT)) {
            $rehash = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
            $rehash->execute([
                'hash' => password_hash($password, PASSWORD_DEFAULT),
                'id' => (int) $row['id'],
            ]);
        }

        $userId = (int) $row['id'];
        $this->establishSession($userId);

        $user = $this->findUserById($userId);
        if ($user === null) {
            throw new RuntimeException('User record could not be loaded.');
        }

        return $user;
    }

    /**
     * Logs the current user out and clears session cookie.
     */
    public function logout(): void
    {
        Security::startSession();
        $_SESSION = [];

        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                [
                    'expires' => time() - 42000,
                    'path' => $params['path'],
                    'domain' => $params['domain'],
                    'secure' => (bool) $params['secure'],
                    'httponly' => (bool) $params['httponly'],
                    'samesite' => $params['samesite'] ?: 'Lax',
                ]
            );
        }

        session_destroy();
    }

    /**
     * Returns the currently authenticated user DTO or null.
     *
     * @return array<string, mixed>|null
     */
    public function currentUser(): ?array
    {
        Security::startSession();
        $userId = $_SESSION['user_id'] ?? null;
        if (!is_int($userId) || $userId <= 0) {
            return null;
        }

        return $this->findUserById($userId);
    }

    /**
     * Fetches a sanitized user DTO by ID, including first-order promo eligibility.
     *
     * @return array<string, mixed>|null
     */
    public function findUserById(int $userId): ?array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, full_name, identifier, email, phone, address, role, created_at
             FROM users
             WHERE id = :id
             LIMIT 1'
        );
        $stmt->execute(['id' => $userId]);
        $user = $stmt->fetch();

        if ($user === false) {
            return null;
        }

        $orderCountStmt = $this->pdo->prepare(
            "SELECT COUNT(*) FROM orders WHERE user_id = :user_id AND status <> 'cancelled'"
        );
        $orderCountStmt->execute(['user_id' => $userId]);
        $activeOrdersCount = (int) $orderCountStmt->fetchColumn();

        return [
            'id' => (int) $user['id'],
            'full_name' => (string) $user['full_name'],
            'identifier' => (string) $user['identifier'],
            'email' => $user['email'] !== null ? (string) $user['email'] : null,
            'phone' => $user['phone'] !== null ? (string) $user['phone'] : null,
            'address' => (string) $user['address'],
            'role' => (string) $user['role'],
            'eligible_first_order_discount' => $activeOrdersCount === 0,
            'created_at' => (string) $user['created_at'],
        ];
    }

    /**
     * Updates user's profile name, phone, and default delivery address.
     *
     * @return array<string, mixed>
     */
    public function updateProfile(int $userId, string $fullName, string $phone, string $address): array
    {
        $fullName = trim($fullName);
        $phone = Security::normalizeIdentifier($phone);
        $address = trim($address);

        if (mb_strlen($fullName, 'UTF-8') < 2 || mb_strlen($fullName, 'UTF-8') > 120) {
            throw new InvalidArgumentException('Full name must be between 2 and 120 characters.');
        }

        if ($phone !== '' && !preg_match('/^\+?[0-9]{7,15}$/', $phone)) {
            throw new InvalidArgumentException('Phone number must be 7–15 digits.');
        }

        if (mb_strlen($address, 'UTF-8') > 255) {
            throw new InvalidArgumentException('Delivery address must be 255 characters or fewer.');
        }

        $stmt = $this->pdo->prepare(
            'UPDATE users SET full_name = :full_name, phone = :phone, address = :address WHERE id = :id'
        );
        $stmt->execute([
            'full_name' => $fullName,
            'phone' => $phone !== '' ? $phone : null,
            'address' => $address,
            'id' => $userId,
        ]);

        $user = $this->findUserById($userId);
        if ($user === null) {
            throw new RuntimeException('User record not found.');
        }

        return $user;
    }

    /**
     * Updates the authenticated user's password after verifying their current password.
     */
    public function changePassword(
        int $userId,
        string $currentPassword,
        string $newPassword,
        string $confirmPassword
    ): void {
        if (mb_strlen($newPassword, 'UTF-8') < 6) {
            throw new InvalidArgumentException('New password must be at least 6 characters.');
        }

        if (!hash_equals($newPassword, $confirmPassword)) {
            throw new InvalidArgumentException('New passwords do not match.');
        }

        $stmt = $this->pdo->prepare('SELECT password_hash FROM users WHERE id = :id LIMIT 1');
        $stmt->execute(['id' => $userId]);
        $hash = $stmt->fetchColumn();

        if (!is_string($hash) || !password_verify($currentPassword, $hash)) {
            throw new InvalidArgumentException('Current password is incorrect.');
        }

        $update = $this->pdo->prepare('UPDATE users SET password_hash = :hash WHERE id = :id');
        $update->execute([
            'hash' => password_hash($newPassword, PASSWORD_DEFAULT),
            'id' => $userId,
        ]);
    }

    private function establishSession(int $userId): void
    {
        Security::startSession();
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        // Refresh CSRF token on privilege change.
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
}

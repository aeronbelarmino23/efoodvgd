<?php
declare(strict_types=1);

namespace EFood;

/**
 * Centralized security, session, CSRF, validation, and JSON response utilities.
 */
final class Security
{
    /**
     * Starts an HTTP-only, SameSite=Lax PHP session if not already active.
     */
    public static function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';

        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'domain' => '',
            'secure' => $isHttps,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);

        session_name('EFOODSESSID');
        session_start();
    }

    /**
     * Returns the current session CSRF token, generating one if missing.
     */
    public static function csrfToken(): string
    {
        self::startSession();
        if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }

        return $_SESSION['csrf_token'];
    }

    /**
     * Verifies CSRF token from X-CSRF-Token header or request payload.
     */
    public static function verifyCsrf(?array $jsonBody = null): void
    {
        $expected = self::csrfToken();
        $provided = $_SERVER['HTTP_X_CSRF_TOKEN']
            ?? ($jsonBody['csrf_token'] ?? ($_POST['csrf_token'] ?? ''));

        if (!is_string($provided) || $provided === '' || !hash_equals($expected, $provided)) {
            self::jsonError('Invalid or missing security token. Please refresh and try again.', 403);
        }
    }

    /**
     * Sends standard security headers for API responses.
     */
    public static function sendApiHeaders(): void
    {
        header('Content-Type: application/json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: SAMEORIGIN');
        header('Cache-Control: no-store, no-cache, must-revalidate');
    }

    /**
     * Reads and validates a JSON request body.
     *
     * @return array<string, mixed>
     */
    public static function readJsonBody(): array
    {
        $raw = file_get_contents('php://input');
        if ($raw === false || trim($raw) === '') {
            return [];
        }

        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            self::jsonError('Invalid JSON request payload.', 400);
        }

        return $decoded;
    }

    /**
     * Requires a specific HTTP method for an endpoint.
     */
    public static function requireMethod(string ...$methods): string
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        if (!in_array($method, $methods, true)) {
            self::jsonError('Method not allowed.', 405);
        }

        return $method;
    }

    /**
     * Ensures a user is logged in and returns their user ID.
     */
    public static function requireAuthUserId(): int
    {
        self::startSession();
        $userId = $_SESSION['user_id'] ?? null;
        if (!is_int($userId) || $userId <= 0) {
            self::jsonError('Authentication required.', 401);
        }

        return $userId;
    }

    /**
     * Ensures the authenticated user has admin role.
     */
    public static function requireAdmin(array $user): void
    {
        if (($user['role'] ?? '') !== 'admin') {
            self::jsonError('Administrator privileges required.', 403);
        }
    }

    /**
     * Escapes text safely for HTML contexts.
     */
    public static function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    /**
     * Normalizes an email or phone login identifier for consistent uniqueness checks.
     */
    public static function normalizeIdentifier(string $raw): string
    {
        $trimmed = trim($raw);
        if (str_contains($trimmed, '@')) {
            return mb_strtolower($trimmed, 'UTF-8');
        }

        // Normalize phone numbers by stripping spaces, dashes, and parentheses.
        $digits = preg_replace('/[\s\-\(\)]+/', '', $trimmed);
        return $digits ?? $trimmed;
    }

    /**
     * Formats centavos as clean Philippine Peso display string (e.g. ₱99 or ₱89.10).
     */
    public static function formatPeso(int $centavos): string
    {
        $pesos = $centavos / 100;
        if ($centavos % 100 === 0) {
            return '₱' . number_format($pesos, 0);
        }

        return '₱' . number_format($pesos, 2);
    }

    /**
     * Outputs a JSON success envelope and terminates execution.
     *
     * @param mixed $data
     */
    public static function jsonSuccess($data = null, int $status = 200): never
    {
        self::sendApiHeaders();
        http_response_code($status);
        echo json_encode([
            'ok' => true,
            'data' => $data,
        ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }

    /**
     * Outputs a JSON error envelope and terminates execution.
     */
    public static function jsonError(string $message, int $status = 400, array $details = []): never
    {
        self::sendApiHeaders();
        http_response_code($status);
        $payload = [
            'ok' => false,
            'error' => $message,
        ];
        if ($details !== []) {
            $payload['details'] = $details;
        }
        echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        exit;
    }
}

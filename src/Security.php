<?php
declare(strict_types=1);

namespace Site;

final class Security
{
    public static function session(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        session_name('cm_session');
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => '/',
            'httponly' => true,
            'secure' => getenv('APP_ENV') === 'production' || (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off'),
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    public static function csrfToken(): string
    {
        if (!isset($_SESSION['csrf'])) {
            $_SESSION['csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['csrf'];
    }

    public static function assertCsrf(?string $submitted): void
    {
        if ($submitted === null || !hash_equals(self::csrfToken(), $submitted)) {
            http_response_code(403);
            exit('Invalid CSRF token.');
        }
    }

    public static function currentEditor(\PDO $db): array
    {
        if (!isset($_SESSION['admin_id']) || !is_int($_SESSION['admin_id'])) {
            header('Location: /admin/login', true, 303);
            exit;
        }
        $stmt = $db->prepare('SELECT id, role FROM users WHERE id = ? AND active = 1');
        $stmt->execute([$_SESSION['admin_id']]);
        $account = $stmt->fetch(\PDO::FETCH_ASSOC);
        if (!$account) {
            self::logout();
            header('Location: /admin/login', true, 303);
            exit;
        }
        return ['id' => (int) $account['id'], 'role' => $account['role']];
    }

    public static function authenticate(\PDO $db, string $email, string $password): bool
    {
        $stmt = $db->prepare('SELECT id, password_hash FROM users WHERE email = ? AND active = 1');
        $stmt->execute([trim(strtolower($email))]);
        $user = $stmt->fetch();
        if (!$user || !password_verify($password, $user['password_hash'])) {
            return false;
        }
        session_regenerate_id(true);
        $_SESSION['admin_id'] = (int) $user['id'];
        unset($_SESSION['csrf']);
        return true;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_regenerate_id(true);
    }
}

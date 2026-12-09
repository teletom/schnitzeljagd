<?php
declare(strict_types=1);

function start_admin_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
    session_name('AQUEST_ADMIN');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => base_path() ?: '/',
        'httponly' => true,
        'secure' => $isHttps,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function current_admin(): ?array
{
    start_admin_session();
    if (empty($_SESSION['admin_id'])) {
        return null;
    }
    $db = get_db();
    $stmt = $db->prepare('SELECT id, username, display_name, role, created_at FROM admins WHERE id = ?');
    $stmt->execute([(int) $_SESSION['admin_id']]);
    $admin = $stmt->fetch();
    if (!$admin) {
        unset($_SESSION['admin_id']);
        return null;
    }
    return $admin;
}

function login_admin(string $username, string $password): ?array
{
    start_admin_session();
    $db = get_db();
    $stmt = $db->prepare('SELECT * FROM admins WHERE username = ?');
    $stmt->execute([trim($username)]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($password, (string) $row['password_hash'])) {
        return null;
    }
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $row['id'];
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    unset($row['password_hash']);
    return $row;
}

function logout_admin(): void
{
    start_admin_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'] ?? '', (bool) $params['secure'], (bool) $params['httponly']);
    }
    session_destroy();
}

function csrf_token(): string
{
    start_admin_session();
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(24));
    }
    return (string) $_SESSION['csrf_token'];
}

function verify_csrf(): void
{
    start_admin_session();
    $provided = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['csrf_token'] ?? '');
    $expected = $_SESSION['csrf_token'] ?? '';
    if ($expected === '' || !is_string($provided) || !hash_equals($expected, $provided)) {
        json_response(['error' => 'Ungültiges CSRF-Token. Bitte Seite neu laden.'], 403);
    }
}

function require_admin_api(): array
{
    $admin = current_admin();
    if ($admin === null) {
        json_response(['error' => 'Admin-Anmeldung erforderlich.'], 401);
    }
    return $admin;
}

function require_admin_page(): array
{
    $admin = current_admin();
    if ($admin === null) {
        header('Location: ' . app_url('admin/index.php'));
        exit;
    }
    return $admin;
}

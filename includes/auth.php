<?php
declare(strict_types=1);

function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

function attempt_login(string $username, string $password): string
{
    $lockedUntil = (int) ($_SESSION['login_locked_until'] ?? 0);
    if ($lockedUntil > time()) {
        return 'Too many attempts. Try again in a few minutes.';
    }

    $stmt = db()->prepare('SELECT users.*, roles.slug, roles.name AS role_name FROM users INNER JOIN roles ON roles.id = users.role_id WHERE username = ? OR email = ? LIMIT 1');
    $stmt->execute([$username, $username]);
    $user = $stmt->fetch();

    $valid = $user && password_verify($password, (string) $user['password']);
    if (!$valid) {
        $_SESSION['login_attempts'] = (int) ($_SESSION['login_attempts'] ?? 0) + 1;
        if ($_SESSION['login_attempts'] >= 5) {
            $_SESSION['login_locked_until'] = time() + 300;
            $_SESSION['login_attempts'] = 0;
        }
        return 'Invalid username or password.';
    }

    if ($user['status'] !== 'active') {
        return 'This account is inactive. Ask an administrator to restore access.';
    }

    session_regenerate_id(true);
    unset($_SESSION['csrf_token'], $_SESSION['login_attempts'], $_SESSION['login_locked_until']);
    $_SESSION['user'] = [
        'id' => (int) $user['id'],
        'name' => $user['name'],
        'username' => $user['username'],
        'role' => $user['slug'],
        'role_name' => $user['role_name'],
    ];
    $_SESSION['last_activity'] = time();
    db()->prepare('UPDATE users SET last_login_at = NOW() WHERE id = ?')->execute([(int) $user['id']]);
    return '';
}

function require_login(): void
{
    $user = current_user();
    if ($user === null) {
        flash('warning', 'Please sign in to continue.');
        redirect('login.php');
    }
    $last = (int) ($_SESSION['last_activity'] ?? time());
    if (time() - $last > SESSION_IDLE_SECONDS) {
        $_SESSION = [];
        session_destroy();
        session_start();
        flash('warning', 'Your session expired. Please sign in again.');
        redirect('login.php');
    }
    $_SESSION['last_activity'] = time();
}

function require_role(array $roles): void
{
    require_login();
    $role = (string) (current_user()['role'] ?? '');
    if (!in_array($role, $roles, true)) {
        http_response_code(403);
        $pageTitle = 'Access denied';
        $activeNav = '';
        require __DIR__ . '/header.php';
        echo '<section class="panel empty-panel"><h1>Access denied</h1><p>Your role does not include this module.</p><a class="btn btn-primary" href="' . e(base_url('index.php')) . '">Back to dashboard</a></section>';
        require __DIR__ . '/footer.php';
        exit;
    }
}

function logout_user(): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
    }
    session_destroy();
}

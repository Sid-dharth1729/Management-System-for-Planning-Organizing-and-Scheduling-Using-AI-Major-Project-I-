<?php
/**
 * Authentication & Role-Based Authorization Helpers
 */

require_once __DIR__ . '/../config/config.php';

function is_logged_in(): bool
{
    return !empty($_SESSION['user_id']) && !empty($_SESSION['user_role']);
}

function current_user_id(): int
{
    return (int) ($_SESSION['user_id'] ?? 0);
}

function current_user_role(): string
{
    return (string) ($_SESSION['user_role'] ?? '');
}

function current_user_name(): string
{
    return (string) ($_SESSION['user_name'] ?? 'Guest');
}

function is_admin(): bool
{
    return is_logged_in() && current_user_role() === 'admin';
}

function is_member(): bool
{
    return is_logged_in() && current_user_role() === 'member';
}

function login_user_session(array $user): void
{
    session_regenerate_id(true);
    $_SESSION['user_id']    = (int) $user['id'];
    $_SESSION['user_name']  = $user['full_name'];
    $_SESSION['user_email'] = $user['email'];
    $_SESSION['user_role']  = $user['role'];
}

function logout_user_session(): void
{
    $_SESSION = [];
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
}

function redirect_to(string $relativePath): void
{
    header('Location: ' . app_url($relativePath));
    exit;
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Please log in to continue.');
        redirect_to('auth/login.php');
    }
}

function require_admin(): void
{
    require_login();
    if (!is_admin()) {
        set_flash('danger', 'Access denied. Administrator privileges are required.');
        redirect_to('member/dashboard.php');
    }
}

function require_member(): void
{
    require_login();
    if (!is_member()) {
        set_flash('info', 'Redirected to Administrator workspace.');
        redirect_to('admin/dashboard.php');
    }
}

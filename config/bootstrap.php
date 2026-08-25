<?php
/**
 * Shared bootstrap: session hardening, DB connection, security helpers.
 * Every page should start with:
 *   require_once __DIR__ . '/../config/bootstrap.php';
 * (adjust relative path for nested directories) INSTEAD of
 *   session_start() + config/connect.php
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

/* ---------------------------------------------------------------
 * Session configuration & hardening
 * --------------------------------------------------------------- */
if (session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'domain'   => '',
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

$now = time();

// Idle timeout: 30 minutes of inactivity destroys the session.
if (isset($_SESSION['_last_activity']) && ($now - (int)$_SESSION['_last_activity']) > 1800) {
    session_unset();
    session_destroy();
    session_start();
}
$_SESSION['_last_activity'] = $now;

// Absolute timeout: 8 hours max per session.
if (!isset($_SESSION['_created'])) {
    $_SESSION['_created'] = $now;
} elseif (($now - (int)$_SESSION['_created']) > 28800) {
    session_unset();
    session_destroy();
    session_start();
    $_SESSION['_created'] = $now;
}

/* Basic security headers */
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');

/* ---------------------------------------------------------------
 * Database connection
 * --------------------------------------------------------------- */
require_once __DIR__ . '/connect.php';

/* ---------------------------------------------------------------
 * Helpers
 * --------------------------------------------------------------- */

/** Escape output (XSS protection). */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/* ------------------------- CSRF ------------------------- */

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

/**
 * Validate the CSRF token sent with a state-changing request.
 * Accepts POST field "csrf_token" (preferred) or GET "csrf_token"
 * for legacy link-based actions.
 */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? $_GET['csrf_token'] ?? '';
    if (
        !is_string($sent) || $sent === '' ||
        empty($_SESSION['csrf_token']) ||
        !hash_equals($_SESSION['csrf_token'], $sent)
    ) {
        http_response_code(403);
        die('Invalid or missing CSRF token. Please go back and try again.');
    }
}

/** Call once after successful credential verification. */
function login_session_regenerate(): void
{
    session_regenerate_id(true);
}

/* ------------------------- Auth guards ------------------------- */

function current_user_role(): ?string
{
    return isset($_SESSION['role']) && is_string($_SESSION['role']) ? $_SESSION['role'] : null;
}

function is_logged_in_user(): bool
{
    return !empty($_SESSION['admin_id']) || !empty($_SESSION['staff_id']);
}

/**
 * Require an authenticated admin/staff account, optionally with one of
 * the given roles. Stops execution otherwise.
 */
function require_role(array $roles = ['admin', 'staff']): void
{
    if (!is_logged_in_user()) {
        header('Location: ../index.php');
        exit;
    }
    if ($roles !== [] && !in_array(current_user_role(), $roles, true)) {
        http_response_code(403);
        die('403 Forbidden - You do not have permission to access this page.');
    }
}

function require_admin(): void
{
    require_role(['admin']);
}

/** Require an authenticated student; redirects to student login. */
function require_student(): void
{
    if (empty($_SESSION['student_id'])) {
        header('Location: login_student.php');
        exit;
    }
}

function destroy_session_and_redirect(string $redirect = 'index.php'): void
{
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], (bool)$p['secure'], (bool)$p['httponly']);
    }
    session_destroy();
    header('Location: ' . $redirect);
    exit;
}

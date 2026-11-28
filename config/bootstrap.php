<?php
/**
 * Shared bootstrap: session hardening, DB connection, URL/asset helpers,
 * CSRF protection, auth guards, rate limiting, and output helpers.
 */

declare(strict_types=1);

date_default_timezone_set('Asia/Manila');

if (!defined('VOTING_TEST_MODE')) {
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
    if (!headers_sent()) {
        header('X-Frame-Options: DENY');
        header('X-Content-Type-Options: nosniff');
        header('Referrer-Policy: same-origin');
    }

    /* Database connection */
    require_once __DIR__ . '/connect.php';
} elseif (!isset($_SESSION)) {
    $_SESSION = [];
}

/* ---------------------------------------------------------------
 * URL & Asset Helpers
 * --------------------------------------------------------------- */

/**
 * Base web path pointing to public/ (e.g. "/votingsystem/public" or "").
 * Works whether hosted at root or inside an XAMPP subdirectory, and whether
 * invoked from public/*.php or public/admin/*.php.
 */
function app_base_url(): string
{
    $env = getenv('APP_BASE_URL');
    if ($env !== false && trim($env) !== '') {
        return rtrim(trim($env), '/');
    }

    $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '/public/index.php');
    $dir = rtrim(dirname($script), '/');
    if (substr($dir, -6) === '/admin') {
        $dir = substr($dir, 0, -6);
    }
    return $dir === '/' ? '' : $dir;
}

/** Build a web URL rooted at public/. */
function app_url(string $path = ''): string
{
    $base = app_base_url();
    $clean = ltrim($path, '/');
    return ($base === '' ? '' : $base) . '/' . $clean;
}

/** Normalize candidate photo or branding asset paths for any deployment root. */
function asset_url(?string $path, string $default = 'uploads/default.png'): string
{
    $raw = trim((string)($path ?? ''));
    if ($raw === '') {
        $raw = $default;
    }
    if (
        stripos($raw, 'http://') === 0 ||
        stripos($raw, 'https://') === 0 ||
        stripos($raw, 'data:') === 0 ||
        strpos($raw, '//') === 0
    ) {
        return $raw;
    }
    $clean = preg_replace('#^(\.\./|\./|/)+#', '', str_replace('\\', '/', $raw));
    if ($clean === '' || $clean === null) {
        $clean = ltrim($default, '/');
    }
    return app_url($clean);
}

/* ---------------------------------------------------------------
 * Output & CSV Helpers
 * --------------------------------------------------------------- */

/** Escape output (XSS protection). */
function e($value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/** Neutralize spreadsheet formula prefixes in exported CSV cells. */
function csv_safe_cell($value): string
{
    $str = (string)$value;
    if ($str !== '' && in_array($str[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $str;
    }
    return $str;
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
 * Validate the CSRF token sent with a state-changing POST request.
 * GET tokens are intentionally rejected so tokens never leak in URLs/logs.
 */
function verify_csrf(): void
{
    $sent = $_POST['csrf_token'] ?? '';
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
    if (session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/* ------------------------- Ballot HMAC ------------------------- */

function ballot_hmac_secret(): string
{
    $env = getenv('BALLOT_HMAC_SECRET');
    if ($env !== false && trim($env) !== '') {
        return trim($env);
    }
    $secretFile = __DIR__ . '/.hmac_secret';
    if (is_file($secretFile)) {
        $stored = trim((string)@file_get_contents($secretFile));
        if ($stored !== '') {
            return $stored;
        }
    }
    $generated = bin2hex(random_bytes(32));
    @file_put_contents($secretFile, $generated, LOCK_EX);
    return $generated;
}

/** Non-deterministic HMAC signature for ballot records. */
function ballot_signature_hash(string $studentId, int $electionId): string
{
    $nonce = bin2hex(random_bytes(16));
    $payload = $electionId . '|' . $studentId . '|' . $nonce . '|' . microtime(true);
    return hash_hmac('sha256', $payload, ballot_hmac_secret());
}

/* ------------------------- Login Rate Limiting ------------------------- */

function login_rate_limit_file(string $key): string
{
    $dir = __DIR__ . DIRECTORY_SEPARATOR . '.rate_limits';
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    return $dir . DIRECTORY_SEPARATOR . 'rl_' . hash('sha256', $key) . '.json';
}

/**
 * Returns remaining lockout seconds if rate-limited, or null if allowed.
 */
function login_rate_limit_check(string $key, int $maxAttempts = 5, int $windowSeconds = 600): ?int
{
    $file = login_rate_limit_file($key);
    if (!is_file($file)) {
        return null;
    }
    $raw = @file_get_contents($file);
    $attempts = json_decode((string)$raw, true);
    if (!is_array($attempts)) {
        return null;
    }
    $now = time();
    $recent = array_values(array_filter($attempts, static function ($ts) use ($now, $windowSeconds): bool {
        return is_int($ts) && ($now - $ts) < $windowSeconds;
    }));
    if (count($recent) >= $maxAttempts) {
        $oldest = (int)min($recent);
        return max(1, $windowSeconds - ($now - $oldest));
    }
    return null;
}

/** Record a failed login attempt or clear attempts on success. */
function login_rate_limit_record(string $key, bool $success, int $windowSeconds = 600): void
{
    $file = login_rate_limit_file($key);
    if ($success) {
        if (is_file($file)) {
            @unlink($file);
        }
        return;
    }
    $now = time();
    $attempts = [];
    if (is_file($file)) {
        $decoded = json_decode((string)@file_get_contents($file), true);
        if (is_array($decoded)) {
            foreach ($decoded as $ts) {
                if (is_int($ts) && ($now - $ts) < $windowSeconds) {
                    $attempts[] = $ts;
                }
            }
        }
    }
    $attempts[] = $now;
    @file_put_contents($file, json_encode($attempts), LOCK_EX);
}

/* ------------------------- Auth Guards ------------------------- */

function current_user_role(): ?string
{
    return isset($_SESSION['role']) && is_string($_SESSION['role']) ? $_SESSION['role'] : null;
}

function is_logged_in_user(): bool
{
    return !empty($_SESSION['admin_id']) || !empty($_SESSION['staff_id']);
}

/**
 * Require an authenticated admin/staff account, optionally with specific roles.
 * When $json is true, emits HTTP 401/403 JSON instead of redirecting.
 */
function require_role(array $roles = ['admin', 'staff'], bool $json = false): void
{
    if (!is_logged_in_user()) {
        if ($json) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Authentication required.']);
            exit;
        }
        header('Location: ' . app_url('index.php'));
        exit;
    }
    if ($roles !== [] && !in_array(current_user_role(), $roles, true)) {
        if ($json) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Forbidden.']);
            exit;
        }
        http_response_code(403);
        die('403 Forbidden - You do not have permission to access this page.');
    }
}

function require_admin(bool $json = false): void
{
    require_role(['admin'], $json);
}

/** Require an authenticated student; redirects to student login. */
function require_student(): void
{
    if (empty($_SESSION['student_id'])) {
        header('Location: ' . app_url('login_student.php'));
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
    $target = (stripos($redirect, 'http://') === 0 || stripos($redirect, 'https://') === 0 || strpos($redirect, '/') === 0)
        ? $redirect
        : app_url($redirect);
    header('Location: ' . $target);
    exit;
}

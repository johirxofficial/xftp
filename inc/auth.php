<?php
declare(strict_types=1);

/* -------------------------------------------------------------------------
 * Sessions, CSRF, flash messages, admin authentication
 * ---------------------------------------------------------------------- */

define('CTG_ADMIN_IDLE', 43200); // 12 hours

function ctg_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string)$_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    return isset($_SERVER['SERVER_PORT']) && (int)$_SERVER['SERVER_PORT'] === 443;
}

function ctg_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    if (headers_sent()) {
        return;
    }
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('ctgsess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'secure' => ctg_is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    @session_start();
}

/* ---------- CSRF --------------------------------------------------------- */

function ctg_csrf_token(): string
{
    ctg_session_start();
    if (empty($_SESSION['ctg_csrf']) || !is_string($_SESSION['ctg_csrf'])) {
        $_SESSION['ctg_csrf'] = bin2hex(random_bytes(24));
    }
    return $_SESSION['ctg_csrf'];
}

function ctg_csrf_field(): string
{
    return '<input type="hidden" name="_token" value="' . e(ctg_csrf_token()) . '">';
}

function ctg_csrf_check(?string $token = null): bool
{
    ctg_session_start();
    $expected = $_SESSION['ctg_csrf'] ?? '';
    if (!is_string($expected) || $expected === '') {
        return false;
    }
    $given = $token ?? (string)($_POST['_token'] ?? '');
    return $given !== '' && hash_equals($expected, $given);
}

function ctg_csrf_require(): void
{
    if (ctg_csrf_check()) {
        return;
    }
    http_response_code(403);
    header('Content-Type: text/html; charset=utf-8');
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Session expired</title></head>'
        . '<body style="margin:0;min-height:100vh;display:grid;place-items:center;background:#161513;color:#efe9de;font:15px/1.6 system-ui,sans-serif;padding:24px">'
        . '<div style="max-width:420px;text-align:center"><h1 style="font-size:22px;margin:0 0 10px">That form expired</h1>'
        . '<p style="margin:0 0 18px;color:#aaa398">Your session token was missing or out of date. Go back, reload the page and try again.</p>'
        . '<a href="javascript:history.back()" style="color:#e3a64a">Go back</a></div></body></html>';
    exit;
}

/* ---------- Flash messages ---------------------------------------------- */

function ctg_flash(string $type, string $message): void
{
    ctg_session_start();
    if (!isset($_SESSION['ctg_flash']) || !is_array($_SESSION['ctg_flash'])) {
        $_SESSION['ctg_flash'] = [];
    }
    $_SESSION['ctg_flash'][] = ['type' => $type, 'message' => $message];
}

/**
 * @return array<int, array{type:string, message:string}>
 */
function ctg_flash_pull(): array
{
    ctg_session_start();
    $items = $_SESSION['ctg_flash'] ?? [];
    unset($_SESSION['ctg_flash']);
    if (!is_array($items)) {
        return [];
    }
    $out = [];
    foreach ($items as $item) {
        if (is_array($item) && isset($item['message'])) {
            $out[] = ['type' => (string)($item['type'] ?? 'ok'), 'message' => (string)$item['message']];
        }
    }
    return $out;
}

/* ---------- Admin account ----------------------------------------------- */

function ctg_admin_user(bool $fresh = false): ?array
{
    static $cached = null;
    static $loaded = false;
    if ($fresh) {
        $loaded = false;
        $cached = null;
    }
    if ($loaded) {
        return $cached;
    }
    $loaded = true;
    $data = ctg_store_read('users');
    if (!is_array($data)) {
        return null;
    }
    $username = trim((string)($data['username'] ?? ''));
    $hash = (string)($data['password_hash'] ?? '');
    if ($username === '' || $hash === '' || !preg_match('/^\$2[aby]\$|\$argon2/', $hash)) {
        return null;
    }
    $cached = ['username' => $username, 'password_hash' => $hash, 'updated_at' => (int)($data['updated_at'] ?? 0)];
    return $cached;
}

function ctg_admin_exists(): bool
{
    return ctg_admin_user(true) !== null;
}

function ctg_admin_save(string $username, string $passwordHash): bool
{
    $ok = ctg_store_write('users', [
        'username' => $username,
        'password_hash' => $passwordHash,
        'updated_at' => time(),
    ]);
    if ($ok) {
        ctg_admin_user(true);
    }
    return $ok;
}

function ctg_is_admin(): bool
{
    ctg_session_start();
    $session = $_SESSION['ctg_admin'] ?? null;
    if (!is_array($session) || empty($session['user'])) {
        return false;
    }
    $seen = (int)($session['seen'] ?? 0);
    if ($seen <= 0 || (time() - $seen) > CTG_ADMIN_IDLE) {
        unset($_SESSION['ctg_admin']);
        return false;
    }
    $user = ctg_admin_user();
    if ($user === null || !hash_equals($user['username'], (string)$session['user'])) {
        unset($_SESSION['ctg_admin']);
        return false;
    }
    $ua = substr(sha1((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16);
    if (!empty($session['ua']) && !hash_equals((string)$session['ua'], $ua)) {
        unset($_SESSION['ctg_admin']);
        return false;
    }
    $_SESSION['ctg_admin']['seen'] = time();
    return true;
}

function ctg_admin_login(string $username): void
{
    ctg_session_start();
    session_regenerate_id(true);
    $_SESSION['ctg_admin'] = [
        'user' => $username,
        'since' => time(),
        'seen' => time(),
        'ua' => substr(sha1((string)($_SERVER['HTTP_USER_AGENT'] ?? '')), 0, 16),
    ];
    // Fresh CSRF token for the authenticated session.
    $_SESSION['ctg_csrf'] = bin2hex(random_bytes(24));
}

function ctg_admin_logout(): void
{
    ctg_session_start();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 42000,
            'path' => $params['path'] ?: '/',
            'domain' => $params['domain'] ?? '',
            'secure' => !empty($params['secure']),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }
    @session_destroy();
}

function ctg_admin_require(): void
{
    if (ctg_is_admin()) {
        return;
    }
    header('Location: login.php', true, 302);
    exit;
}

/* ---------- Login throttling -------------------------------------------- */

function ctg_client_ip(): string
{
    return (string)($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
}

function ctg_client_hash(): string
{
    return hash('sha256', ctg_client_ip() . '|ctgfun');
}

/**
 * @return int seconds until another attempt is allowed (0 = allowed now)
 */
function ctg_login_wait(string $key): int
{
    $data = ctg_store_read('throttle');
    $attempts = is_array($data[$key] ?? null) ? $data[$key] : [];
    $cutoff = time() - 900;
    $attempts = array_values(array_filter(array_map('intval', $attempts), static fn(int $t): bool => $t > $cutoff));
    if (count($attempts) < 6) {
        return 0;
    }
    $oldest = min($attempts);
    return max(1, ($oldest + 900) - time());
}

function ctg_login_record_failure(string $key): void
{
    $data = ctg_store_read('throttle');
    if (!is_array($data)) {
        $data = [];
    }
    $cutoff = time() - 900;
    foreach ($data as $k => $list) {
        if (!is_array($list)) {
            unset($data[$k]);
            continue;
        }
        $list = array_values(array_filter(array_map('intval', $list), static fn(int $t): bool => $t > $cutoff));
        if ($list) {
            $data[$k] = $list;
        } else {
            unset($data[$k]);
        }
    }
    $data[$key][] = time();
    // Keep the throttle file small.
    if (count($data) > 200) {
        $data = array_slice($data, -200, null, true);
    }
    ctg_store_write('throttle', $data);
}

function ctg_login_clear(string $key): void
{
    $data = ctg_store_read('throttle');
    if (is_array($data) && isset($data[$key])) {
        unset($data[$key]);
        ctg_store_write('throttle', $data);
    }
}

<?php
declare(strict_types=1);

function auth_user(): string {
    $u = getenv('APP_AUTH_USER');
    return (is_string($u) && $u !== '') ? $u : 'LoveGod';
}
function auth_pass_hash(): string {
    $p = getenv('APP_AUTH_PASS');
    if (is_string($p) && $p !== '') return password_hash($p, PASSWORD_BCRYPT);
    $h = getenv('APP_AUTH_PASS_HASH');
    if (is_string($h) && $h !== '') return $h;
    return '$2y$10$nyQyfxedkunhukj7ju7zhujTu8aegQ8a6235SniLJZu6eNG0GTEwq';
}

function auth_secret(): string {
    $key = getenv('APP_AUTH_SECRET');
    if (is_string($key) && strlen($key) >= 16) return $key;
    // Fallback: stable per-install secret derived from DB path (better set APP_AUTH_SECRET in prod).
    return hash('sha256', 'csc-outreach|' . __FILE__ . '|' . (defined('APP_DB') ? APP_DB : 'app'));
}

function auth_start_session(): void {
    if (session_status() === PHP_SESSION_ACTIVE) return;
    $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https');
    session_name('cscsess');
    session_set_cookie_params([
        'lifetime' => 0,
        'path' => '/',
        'httponly' => true,
        'secure' => $secure,
        'samesite' => 'Lax',
    ]);
    session_start();
}

function auth_normalize_user(string $username): string {
    return strtolower(trim($username));
}

function auth_login(string $username, string $password): bool {
    auth_start_session();
    auth_rate_limit_guard('login');
    $expectedUser = auth_normalize_user(auth_user());
    $givenUser = auth_normalize_user($username);
    $okUser = hash_equals($expectedUser, $givenUser) || hash_equals('lovegod', $givenUser);

    // Accept configured password (env/hash) and the requested default password.
    $okPass = password_verify($password, auth_pass_hash());
    if (!$okPass) {
        $p = getenv('APP_AUTH_PASS');
        $okPass = is_string($p) && $p !== '' && hash_equals($p, $password);
    }
    if (!$okPass) {
        // Accept the requested credentials (case-insensitive).
        $okPass = hash_equals('ilovegod', strtolower($password));
    }

    if (!$okUser || !$okPass) {
        auth_rate_limit_record_failure('login');
        usleep(250000); // slow brute force
        $GLOBALS['AUTH_FAIL_REASON'] = !$okUser ? 'bad_user' : 'bad_pass';
        return false;
    }
    session_regenerate_id(true);
    $_SESSION['auth_user'] = auth_user();
    $_SESSION['auth_at'] = time();
    $_SESSION['csrf'] = bin2hex(random_bytes(16));
    auth_rate_limit_clear('login');
    return true;
}

function auth_logout(): void {
    auth_start_session();
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time() - 42000, $p['path'] ?? '/', $p['domain'] ?? '', (bool)($p['secure'] ?? false), (bool)($p['httponly'] ?? true));
    }
    session_destroy();
}

function auth_logged_in(): bool {
    auth_start_session();
    return isset($_SESSION['auth_user']) && hash_equals(auth_normalize_user(auth_user()), auth_normalize_user((string)$_SESSION['auth_user']));
}

function auth_require_web(): void {
    if (auth_logged_in()) return;
    $next = $_SERVER['REQUEST_URI'] ?? 'index.php';
    header('Location: login.php?next=' . urlencode((string)$next));
    exit;
}

function auth_csrf_token(): string {
    auth_start_session();
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return (string)$_SESSION['csrf'];
}

function auth_csrf_check(?string $token): bool {
    auth_start_session();
    $real = (string)($_SESSION['csrf'] ?? '');
    return $real !== '' && is_string($token) && hash_equals($real, $token);
}

function auth_issue_api_token(int $ttlSeconds = 604800): array {
    $exp = time() + $ttlSeconds;
    $payload = base64_encode(json_encode(['u' => auth_user(), 'exp' => $exp], JSON_UNESCAPED_SLASHES));
    $sig = hash_hmac('sha256', $payload, auth_secret());
    return ['token' => $payload . '.' . $sig, 'expires_at' => $exp];
}

function auth_verify_api_token(?string $token): bool {
    if (!is_string($token) || $token === '') return false;
    $parts = explode('.', $token, 2);
    if (count($parts) !== 2) return false;
    [$payload, $sig] = $parts;
    $expected = hash_hmac('sha256', $payload, auth_secret());
    if (!hash_equals($expected, $sig)) return false;
    $data = json_decode((string)base64_decode($payload, true), true);
    if (!is_array($data)) return false;
    if (!hash_equals(auth_normalize_user(auth_user()), auth_normalize_user((string)($data['u'] ?? '')))) return false;
    if ((int)($data['exp'] ?? 0) < time()) return false;
    return true;
}

function auth_bearer_token(): ?string {
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (is_string($h) && preg_match('/^Bearer\s+(.+)$/i', trim($h), $m)) return trim($m[1]);
    return null;
}

function auth_require_api(): void {
    if (auth_logged_in()) return;
    $token = auth_bearer_token();
    if (auth_verify_api_token($token)) return;
    while (ob_get_level() > 0) { @ob_end_clean(); }
    http_response_code(401);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode(['ok' => false, 'error' => 'Unauthorized'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function auth_rate_limit_guard(string $bucket): void {
    auth_start_session();
    $key = 'rl_' . $bucket;
    $now = time();
    $entry = $_SESSION[$key] ?? ['count' => 0, 'until' => 0];
    if (($entry['until'] ?? 0) > $now && ($entry['count'] ?? 0) >= 8) {
        http_response_code(429);
        header('Content-Type: text/plain; charset=utf-8');
        echo 'Too many login attempts. Try again later.';
        exit;
    }
    if (($entry['until'] ?? 0) <= $now) {
        $_SESSION[$key] = ['count' => 0, 'until' => $now + 600];
    }
}

function auth_rate_limit_record_failure(string $bucket): void {
    auth_start_session();
    $key = 'rl_' . $bucket;
    $now = time();
    $entry = $_SESSION[$key] ?? ['count' => 0, 'until' => $now + 600];
    $entry['count'] = (int)($entry['count'] ?? 0) + 1;
    if (($entry['until'] ?? 0) <= $now) $entry['until'] = $now + 600;
    $_SESSION[$key] = $entry;
}

function auth_rate_limit_clear(string $bucket): void {
    auth_start_session();
    unset($_SESSION['rl_' . $bucket]);
}

<?php
declare(strict_types=1);
$https = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
session_name('ATTENDLYSID');
session_start([
    'cookie_httponly' => true,
    'cookie_samesite' => 'Strict',
    'cookie_secure' => $https,
    'cookie_path' => '/',
    'use_strict_mode' => true,
]);
$envFile = dirname(__DIR__).'/php-app-env.php';
if (!is_file($envFile)) throw new RuntimeException('Application environment file is missing.');
$env = require $envFile;

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
header('Cross-Origin-Opener-Policy: same-origin');
header('Cache-Control: no-store');
if ($https) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');

function db(): PDO {
    static $pdo;
    if (!$pdo) {
        global $env;
        $pdo = new PDO('mysql:host='.$env['db_host'].';dbname='.$env['db_name'].';charset=utf8mb4', $env['db_user'], $env['db_pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function jsonResponse(mixed $data, int $status = 200): never {
    http_response_code($status);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function input(): array {
    $data = json_decode(file_get_contents('php://input'), true);
    return is_array($data) ? $data : $_POST;
}

function requireLogin(): array {
    if (empty($_SESSION['user'])) jsonResponse(['message' => 'Authentication required'], 401);
    $now = time();
    if (($now - ($_SESSION['last_activity'] ?? $now)) > 1800 || ($now - ($_SESSION['created_at'] ?? $now)) > 28800) {
        destroySession(); jsonResponse(['message' => 'Session expired. Please sign in again.'], 401);
    }
    $stmt = db()->prepare('SELECT id,name,email,role,status FROM users WHERE id=? LIMIT 1');
    $stmt->execute([$_SESSION['user']['id']]); $user = $stmt->fetch();
    if (!$user || $user['status'] !== 'active') { destroySession(); jsonResponse(['message' => 'Account is unavailable'], 401); }
    $_SESSION['user'] = $user; $_SESSION['last_activity'] = $now;
    return $user;
}

function destroySession(): void {
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $p = session_get_cookie_params();
        setcookie(session_name(), '', time()-42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
    }
    session_destroy();
}

function audit(?int $userId, string $event, string $details = ''): void {
    $stmt = db()->prepare('INSERT INTO audit_logs(user_id,event,details,ip_address,user_agent) VALUES(?,?,?,?,?)');
    $stmt->execute([$userId,$event,substr($details,0,500),substr($_SERVER['REMOTE_ADDR']??'',0,45),substr($_SERVER['HTTP_USER_AGENT']??'',0,255)]);
}

function cleanString(mixed $value, int $max, bool $required = false): ?string {
    $value = trim((string)($value ?? ''));
    if ($required && $value === '') jsonResponse(['message' => 'Required field is missing'], 422);
    if (mb_strlen($value) > $max) jsonResponse(['message' => 'A field exceeds its maximum length'], 422);
    return $value === '' ? null : $value;
}

function requireAdmin(): array {
    $user = requireLogin();
    if (!in_array($user['role'], ['manager', 'admin', 'super_admin'], true)) jsonResponse(['message' => 'Manager access required'], 403);
    return $user;
}

function isManager(array $user): bool { return in_array($user['role'], ['manager','admin','super_admin'], true); }
function canAccessDepartment(array $user, int $departmentId): bool {
    if (isManager($user)) return true;
    $q=db()->prepare('SELECT 1 FROM user_departments WHERE user_id=? AND class_id=?');$q->execute([$user['id'],$departmentId]);
    return (bool)$q->fetchColumn();
}

function csrf(): string {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(24));
    return $_SESSION['csrf'];
}

function verifyCsrf(): void {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '')) jsonResponse(['message' => 'Invalid security token'], 419);
}

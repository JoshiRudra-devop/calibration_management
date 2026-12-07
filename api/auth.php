<?php
// Must be before require_once so session_start() warnings can't corrupt JSON output
ini_set('display_errors', '0');

// ============================================================
//  API: Auth  POST /api/auth.php?action=login|logout
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
require_once __DIR__ . '/../includes/audit.php';

header('Content-Type: application/json');
$allowedOrigin = APP_URL;
header('Access-Control-Allow-Origin: ' . $allowedOrigin);
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
header('Access-Control-Allow-Credentials: true');
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

$db = getDB();
ensureAdminSchema($db);
$action = $_GET['action'] ?? 'login';
$ip     = getClientIp();

if ($action === 'logout') {
    $uid = !empty($_SESSION['user_id']) ? (int)$_SESSION['user_id'] : null;
    if ($uid) {
        logAudit($uid, 'LOGOUT', 'users', $uid, ['ip' => $ip], "User #{$uid} logged out", $db);
    }

    // Clear session data, destroy session, and expire the cookie
    $_SESSION = [];
    if (ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(session_name(), '', time() - 3600,
            $params['path'], $params['domain'],
            $params['secure'], $params['httponly']
        );
    }
    session_destroy();

    // Redirect to login if normal browser request, otherwise return JSON
    if (isset($_SERVER['HTTP_X_REQUESTED_WITH']) || (isset($_SERVER['HTTP_ACCEPT']) && strpos($_SERVER['HTTP_ACCEPT'], 'application/json') !== false)) {
        jsonResponse(true, 'Logged out');
    } else {
        header('Location: ' . APP_URL . '/login.php');
        exit;
    }
}

if ($action === 'check') {
    jsonResponse(true, 'ok', [
        'logged_in' => !empty($_SESSION['user_id']),
        'user'      => $_SESSION['user'] ?? null,
    ]);
}

// LOGIN
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'POST required');
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true) ?? $_POST;

// Pass the already-decoded body token so verifyCsrf doesn't need to re-read php://input
verifyCsrf($body['csrf_token'] ?? null);

$phone    = clean($body['phone']    ?? '');
$password = $body['password'] ?? '';

if (!$phone || !$password) {
    jsonResponse(false, 'Phone and password required');
}

// ── Rate limiting: max 5 failed attempts per IP per 15 minutes ──
$rlKey     = 'rl_' . md5($ip);
$maxTries  = 5;
$windowSec = 900; // 15 minutes
$tzHint    = trim((string)($body['timezone'] ?? ''));

if (empty($_SESSION[$rlKey])) {
    $_SESSION[$rlKey] = ['count' => 0, 'first_at' => time()];
}

$rl = &$_SESSION[$rlKey];

// Reset window if expired
if (time() - $rl['first_at'] > $windowSec) {
    $rl = ['count' => 0, 'first_at' => time()];
}

if ($rl['count'] >= $maxTries) {
    $waitSec = $windowSec - (time() - $rl['first_at']);
    jsonResponse(false, "Too many failed attempts. Please wait " . ceil($waitSec / 60) . " minute(s) and try again.");
}

try {
    $stmt = $db->prepare("SELECT * FROM users WHERE phone = ? LIMIT 1");
    $stmt->execute([$phone]);
    $user = $stmt->fetch();
} catch (PDOException $e) {
    jsonResponse(false, 'Database error. Please contact support.');
}

if (!$user || !password_verify($password, $user['password_hash'])) {
    $rl['count']++;
    $remaining = $maxTries - $rl['count'];
    logAudit(
        $user ? (int)$user['id'] : null,
        'LOGIN_FAILED',
        'users',
        $user ? (int)$user['id'] : null,
        ['phone' => $phone],
        "Failed login attempt for phone '{$phone}'",
        $db,
        $tzHint
    );
    $msg = $remaining > 0
        ? "Invalid credentials. {$remaining} attempt(s) remaining."
        : "Invalid credentials. Account temporarily locked for 15 minutes.";
    jsonResponse(false, $msg);
}

if ((int)$user['active'] !== 1) {
    logAudit((int)$user['id'], 'LOGIN_BLOCKED', 'users', (int)$user['id'], ['phone' => $phone], "Blocked login for disabled User #{$user['id']}", $db, $tzHint);
    jsonResponse(false, 'Your account is disabled. Please contact the administrator.');
}

// Successful login — reset rate limit, regenerate session for security
unset($_SESSION[$rlKey]);

// Regenerate session ID to prevent session fixation attacks
session_regenerate_id(true);

$device   = parseDeviceInfo();
$location = resolveIpLocation($ip, $tzHint, true);
$now      = date('Y-m-d H:i:s');

$_SESSION['user_id'] = (int)$user['id'];
$_SESSION['user']    = [
    'id'       => (int)$user['id'],
    'name'     => $user['name'],
    'phone'    => $user['phone'],
    'email'    => $user['email'] ?? '',
    'role'     => $user['role'],
    'login_ip' => $ip,
];
$_SESSION['_last_seen_ping'] = time();

try {
    $db->prepare(
        "UPDATE users SET last_login_ip = ?, last_login_at = ?, last_login_device = ?, last_login_location = ?, last_seen_ip = ?, last_seen_at = ? WHERE id = ?"
    )->execute([$ip, $now, substr($device, 0, 180), substr($location, 0, 180), $ip, $now, (int)$user['id']]);
} catch (PDOException $e) {
    error_log('User login tracking update failed: ' . $e->getMessage());
}

logAudit(
    (int)$user['id'],
    'LOGIN_SUCCESS',
    'users',
    (int)$user['id'],
    ['phone' => $user['phone'], 'role' => $user['role'], 'device' => $device, 'location' => $location],
    "User #{$user['id']} ({$user['name']}) logged in",
    $db,
    $tzHint
);

jsonResponse(true, 'Login successful', ['user' => $_SESSION['user']]);
<?php
// Must be before require_once so session_start() warnings can't corrupt JSON output
ini_set('display_errors', '0');

// ============================================================
//  API: Auth  POST /api/auth.php?action=login|request_login_otp|verify_otp|resend_otp|cancel_otp|otp_status|logout|check
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/OtpService.php';

header('Content-Type: application/json');
$allowedOrigin = APP_URL;
header('Access-Control-Allow-Origin: ' . $allowedOrigin);
header('Access-Control-Allow-Methods: POST, GET, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
header('Access-Control-Allow-Credentials: true');
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

$db = getDB();
ensureAdminSchema($db);
ensureOtpSchema($db);

$action     = $_GET['action'] ?? 'login';
$ip         = getClientIp();
$userAgent  = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
$otpService = new OtpService($db);

/**
 * Completes a fully authenticated session and persists login tracking metadata.
 */
function establishFullLoginSession(PDO $db, array $user, string $ip, string $userAgent, string $tzHint, string $method): array
{
    unset($_SESSION['otp_pending'], $_SESSION['otp_session_expired']);
    session_regenerate_id(true);

    $device   = parseDeviceInfo($userAgent);
    $location = resolveIpLocation($ip, $tzHint, true);
    $now      = date('Y-m-d H:i:s');

    $_SESSION['user_id']         = (int)$user['id'];
    $_SESSION['auth_verified']   = true;
    $_SESSION['auth_method']     = $method;
    $_SESSION['user']            = [
        'id'       => (int)$user['id'],
        'name'     => $user['name'],
        'phone'    => $user['phone'],
        'email'    => $user['email'] ?? '',
        'role'     => $user['role'],
        'login_ip' => $ip,
    ];
    $_SESSION['_last_seen_ping'] = time();
    $_SESSION['last_activity']   = time();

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
        ['phone' => $user['phone'], 'role' => $user['role'], 'device' => $device, 'location' => $location, 'method' => $method],
        "User #{$user['id']} ({$user['name']}) logged in via {$method}",
        $db,
        $tzHint
    );

    $dest = ($user['role'] === 'admin') ? '/admin.php' : '/dashboard.php';
    return [
        'user'     => $_SESSION['user'],
        'redirect' => APP_URL . $dest,
    ];
}

if ($action === 'logout') {
    $uid = isFullyAuthenticated() ? (int)$_SESSION['user_id'] : null;
    if ($uid) {
        logAudit($uid, 'LOGOUT', 'users', $uid, ['ip' => $ip], "User #{$uid} logged out", $db);
    } elseif (!empty($_SESSION['otp_pending']['user_id']) && !empty($_SESSION['otp_pending']['challenge_id'])) {
        $otpService->invalidateChallenge((int)$_SESSION['otp_pending']['user_id'], (string)$_SESSION['otp_pending']['challenge_id']);
    }

    clearAuthSession(true);

    if (isApiRequest()) {
        jsonResponse(true, 'Logged out');
    } else {
        header('Location: ' . APP_URL . '/login.php');
        exit;
    }
}

if ($action === 'check') {
    $loggedIn = isFullyAuthenticated();
    jsonResponse(true, 'ok', [
        'logged_in'   => $loggedIn,
        'otp_pending' => !$loggedIn && hasPendingOtpSession(),
        'user'        => $loggedIn ? ($_SESSION['user'] ?? null) : null,
    ]);
}

if ($action === 'otp_status') {
    if (!hasPendingOtpSession()) {
        jsonResponse(false, 'Your verification session has expired. Please log in again.', [
            'code'     => 'SESSION_EXPIRED',
            'redirect' => APP_URL . '/login.php',
        ], 401);
    }

    $pending = $_SESSION['otp_pending'];
    $status  = $otpService->getChallengeStatus((int)$pending['user_id'], (string)$pending['challenge_id']);
    if (!$status) {
        unset($_SESSION['otp_pending']);
        jsonResponse(false, 'Verification challenge not found. Please log in again.', [
            'code'     => 'SESSION_EXPIRED',
            'redirect' => APP_URL . '/login.php',
        ], 401);
    }

    jsonResponse(true, 'ok', $status);
}

if ($action === 'cancel_otp') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'POST required', [], 405);
    }
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? $_POST;
    verifyCsrf($body['csrf_token'] ?? null);

    if (!empty($_SESSION['otp_pending']['user_id']) && !empty($_SESSION['otp_pending']['challenge_id'])) {
        $otpService->invalidateChallenge(
            (int)$_SESSION['otp_pending']['user_id'],
            (string)$_SESSION['otp_pending']['challenge_id']
        );
    }
    unset($_SESSION['otp_pending'], $_SESSION['otp_session_expired']);

    jsonResponse(true, 'Verification cancelled', [
        'redirect' => APP_URL . '/login.php?mode=otp',
    ]);
}

if ($action === 'resend_otp') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'POST required', [], 405);
    }
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? $_POST;
    verifyCsrf($body['csrf_token'] ?? null);

    if (!hasPendingOtpSession()) {
        jsonResponse(false, 'Your verification session has expired. Please log in again.', [
            'code'     => 'SESSION_EXPIRED',
            'redirect' => APP_URL . '/login.php?mode=otp',
        ], 401);
    }

    $pending = $_SESSION['otp_pending'];
    $userId  = (int)$pending['user_id'];

    try {
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        jsonResponse(false, 'Database error. Please contact support.', [], 500);
    }

    if (!$user || (int)$user['active'] !== 1) {
        clearAuthSession(false);
        jsonResponse(false, 'Your account is disabled or unavailable.', [
            'code'     => 'ACCOUNT_DISABLED',
            'redirect' => APP_URL . '/login.php',
        ], 403);
    }

    if ((int)($user['email_verified'] ?? 0) !== 1 || empty($user['email']) || !filter_var($user['email'], FILTER_VALIDATE_EMAIL)) {
        clearAuthSession(false);
        jsonResponse(false, 'Account email is not verified. Please contact the administrator.', [
            'code'     => 'EMAIL_UNVERIFIED',
            'redirect' => APP_URL . '/login.php',
        ], 403);
    }

    $res = $otpService->issueChallenge($user, $ip, $userAgent, true);
    if (empty($res['success'])) {
        $code   = $res['code'] ?? 'RESEND_FAILED';
        $status = match ($code) {
            'COOLDOWN_ACTIVE', 'ACCOUNT_RATE_LIMIT', 'IP_RATE_LIMIT' => 429,
            'DELIVERY_FAILED' => 422,
            'CONFIG_ERROR', 'MAILER_NOT_CONFIGURED' => 500,
            default => 400,
        };
        jsonResponse(false, $res['message'] ?? 'Unable to resend verification code.', [
            'code'        => $code,
            'retry_after' => $res['retry_after'] ?? null,
        ], $status);
    }

    $_SESSION['otp_pending']['challenge_id'] = $res['challenge_id'];
    $_SESSION['otp_pending']['masked_email'] = $res['masked_email'];
    $_SESSION['otp_pending']['expires_at']   = time() + OTP_PENDING_TTL;

    jsonResponse(true, 'A new verification code has been sent to your registered email.', [
        'masked_email'       => $res['masked_email'],
        'expires_in'         => $res['expires_in'],
        'resend_cooldown'    => $res['resend_cooldown'],
        'attempts_remaining' => $otpService->getMaxAttempts(),
    ]);
}

if ($action === 'verify_otp') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'POST required', [], 405);
    }
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? $_POST;
    verifyCsrf($body['csrf_token'] ?? null);

    if (!hasPendingOtpSession()) {
        jsonResponse(false, 'Your verification session has expired. Please log in again.', [
            'code'     => 'SESSION_EXPIRED',
            'redirect' => APP_URL . '/login.php?mode=otp',
        ], 401);
    }

    $pending     = $_SESSION['otp_pending'];
    $userId      = (int)$pending['user_id'];
    $challengeId = (string)$pending['challenge_id'];
    $tzHint      = (string)($pending['timezone'] ?? '');
    $otpInput    = (string)($body['otp'] ?? '');

    if ($otpInput === '' && !empty($body['otp_digits']) && is_array($body['otp_digits'])) {
        $otpInput = implode('', array_map('strval', $body['otp_digits']));
    }

    try {
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $stmt->execute([$userId]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        jsonResponse(false, 'Database error. Please contact support.', [], 500);
    }

    if (!$user || (int)$user['active'] !== 1) {
        clearAuthSession(false);
        jsonResponse(false, 'Your account is disabled or unavailable.', [
            'code'     => 'ACCOUNT_DISABLED',
            'redirect' => APP_URL . '/login.php',
        ], 403);
    }

    $verifyRes = $otpService->verifyChallenge($userId, $challengeId, $otpInput, $ip);
    if (empty($verifyRes['success'])) {
        $code = $verifyRes['code'] ?? 'INVALID_OTP';
        if ($code === 'INVALID_CHALLENGE') {
            unset($_SESSION['otp_pending']);
        }
        $httpStatus = match ($code) {
            'IP_RATE_LIMIT' => 429,
            'SYSTEM_ERROR', 'CONFIG_ERROR' => 500,
            default => 400,
        };
        jsonResponse(false, $verifyRes['message'] ?? 'Invalid verification code.', [
            'code'               => $code,
            'attempts_remaining' => $verifyRes['attempts_remaining'] ?? null,
            'retry_after'        => $verifyRes['retry_after'] ?? null,
            'redirect'           => ($code === 'INVALID_CHALLENGE') ? (APP_URL . '/login.php?mode=otp') : null,
        ], $httpStatus);
    }

    $sessionResult = establishFullLoginSession($db, $user, $ip, $userAgent, $tzHint, 'email_otp');
    jsonResponse(true, 'Login successful', $sessionResult);
}

// ── MODE 2: Passwordless Email OTP Login (Phone -> OTP -> verify_otp.php) ──
if ($action === 'request_login_otp') {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        jsonResponse(false, 'POST required', [], 405);
    }
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? $_POST;
    verifyCsrf($body['csrf_token'] ?? null);

    $phone  = clean((string)($body['phone'] ?? ''));
    $tzHint = trim((string)($body['timezone'] ?? ''));

    if (!preg_match('/^[0-9]{10}$/', $phone)) {
        jsonResponse(false, 'Please enter a valid 10-digit registered phone number.', [], 422);
    }

    // Persistent IP & phone rate limiting for OTP login requests
    $ipRl    = $otpService->checkRateLimit('otp_login:ip:' . $ip, 10, 900, true);
    $phoneRl = $otpService->checkRateLimit('otp_login:phone:' . $phone, 5, 900, true);
    if (!$ipRl['allowed'] || !$phoneRl['allowed']) {
        $waitSec = max($ipRl['retry_after'], $phoneRl['retry_after']);
        jsonResponse(false, 'Too many OTP login requests. Please wait ' . (int)ceil($waitSec / 60) . ' minute(s) and try again.', [], 429);
    }

    try {
        $stmt = $db->prepare("SELECT * FROM users WHERE phone = ? LIMIT 1");
        $stmt->execute([$phone]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        jsonResponse(false, 'Database error. Please contact support.', [], 500);
    }

    if (!$user) {
        logAudit(null, 'OTP_LOGIN_UNKNOWN_PHONE', 'users', null, ['phone' => $phone], "OTP login attempted for unrecognized phone '{$phone}'", $db, $tzHint);
        jsonResponse(false, 'No active account found for this phone number.', [], 401);
    }

    if ((int)$user['active'] !== 1) {
        logAudit((int)$user['id'], 'LOGIN_BLOCKED', 'users', (int)$user['id'], ['phone' => $phone, 'method' => 'email_otp'], "Blocked OTP login for disabled User #{$user['id']}", $db, $tzHint);
        jsonResponse(false, 'Your account is disabled. Please contact the administrator.', [], 403);
    }

    $registeredEmail = strtolower(trim((string)($user['email'] ?? '')));
    $isEmailVerified = (int)($user['email_verified'] ?? 0) === 1;
    if ($registeredEmail === '' || !filter_var($registeredEmail, FILTER_VALIDATE_EMAIL) || !$isEmailVerified) {
        logAudit(
            (int)$user['id'],
            'LOGIN_BLOCKED_UNVERIFIED_EMAIL',
            'users',
            (int)$user['id'],
            ['has_email' => $registeredEmail !== '', 'email_verified' => $isEmailVerified],
            "OTP login blocked for User #{$user['id']} due to missing or unverified email address",
            $db,
            $tzHint
        );
        jsonResponse(
            false,
            'Your account email address is missing or not verified for OTP login. Please sign in with Password or contact the administrator.',
            ['code' => 'EMAIL_UNVERIFIED'],
            403
        );
    }

    $otpResult = $otpService->issueChallenge($user, $ip, $userAgent, false);
    if (empty($otpResult['success'])) {
        $code = $otpResult['code'] ?? 'OTP_ISSUE_FAILED';
        $httpStatus = match ($code) {
            'COOLDOWN_ACTIVE', 'ACCOUNT_RATE_LIMIT', 'IP_RATE_LIMIT' => 429,
            'DELIVERY_FAILED' => 422,
            'CONFIG_ERROR', 'MAILER_NOT_CONFIGURED' => 500,
            default => 400,
        };
        jsonResponse(false, $otpResult['message'] ?? 'Unable to send verification code. Please try again.', [
            'code'        => $code,
            'retry_after' => $otpResult['retry_after'] ?? null,
        ], $httpStatus);
    }

    // Issue pending-authentication session ONLY (OTP required every login)
    clearAuthSession(false);
    session_regenerate_id(true);

    $_SESSION['otp_pending'] = [
        'user_id'      => (int)$user['id'],
        'challenge_id' => $otpResult['challenge_id'],
        'masked_email' => $otpResult['masked_email'],
        'role'         => $user['role'],
        'timezone'     => $tzHint,
        'created_at'   => time(),
        'expires_at'   => time() + OTP_PENDING_TTL,
    ];

    jsonResponse(true, 'Verification code sent to your registered email address.', [
        'otp_required'    => true,
        'redirect'        => APP_URL . '/verify_otp.php',
        'masked_email'    => $otpResult['masked_email'],
        'expires_in'      => $otpResult['expires_in'],
        'resend_cooldown' => $otpResult['resend_cooldown'],
    ]);
}

// ── MODE 1: Password Login (Phone + Password -> direct session until logout) ──
if ($action !== 'login' && $action !== 'login_password') {
    jsonResponse(false, 'Unknown auth action.', [], 404);
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'POST required', [], 405);
}

$raw  = file_get_contents('php://input');
$body = json_decode($raw, true) ?? $_POST;

verifyCsrf($body['csrf_token'] ?? null);

$phone    = clean((string)($body['phone'] ?? ''));
$password = (string)($body['password'] ?? '');
$tzHint   = trim((string)($body['timezone'] ?? ''));

if (!$phone || !$password) {
    jsonResponse(false, 'Phone and password required', [], 422);
}

// Persistent DB rate limiting: max 5 failed login attempts per IP & per phone per 15 minutes
$ipRl    = $otpService->checkRateLimit('login_fail:ip:' . $ip, 5, 900, false);
$phoneRl = $otpService->checkRateLimit('login_fail:phone:' . $phone, 5, 900, false);
if (!$ipRl['allowed'] || !$phoneRl['allowed']) {
    $waitSec = max($ipRl['retry_after'], $phoneRl['retry_after']);
    jsonResponse(false, 'Too many failed attempts. Please wait ' . (int)ceil($waitSec / 60) . ' minute(s) and try again.', [], 429);
}

try {
    $stmt = $db->prepare("SELECT * FROM users WHERE phone = ? LIMIT 1");
    $stmt->execute([$phone]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    jsonResponse(false, 'Database error. Please contact support.', [], 500);
}

if (!$user || !password_verify($password, (string)$user['password_hash'])) {
    $ipAfter    = $otpService->checkRateLimit('login_fail:ip:' . $ip, 5, 900, true);
    $phoneAfter = $otpService->checkRateLimit('login_fail:phone:' . $phone, 5, 900, true);
    $remaining  = min($ipAfter['remaining'], $phoneAfter['remaining']);

    logAudit(
        $user ? (int)$user['id'] : null,
        'LOGIN_FAILED',
        'users',
        $user ? (int)$user['id'] : null,
        ['phone' => $phone, 'method' => 'password'],
        "Failed password login attempt for phone '{$phone}'",
        $db,
        $tzHint
    );
    $msg = $remaining > 0
        ? "Invalid credentials. {$remaining} attempt(s) remaining."
        : 'Invalid credentials. Account temporarily locked for 15 minutes.';
    jsonResponse(false, $msg, [], 401);
}

if ((int)$user['active'] !== 1) {
    logAudit((int)$user['id'], 'LOGIN_BLOCKED', 'users', (int)$user['id'], ['phone' => $phone, 'method' => 'password'], "Blocked password login for disabled User #{$user['id']}", $db, $tzHint);
    jsonResponse(false, 'Your account is disabled. Please contact the administrator.', [], 403);
}

$otpService->resetRateLimit('login_fail:ip:' . $ip);
$otpService->resetRateLimit('login_fail:phone:' . $phone);

$sessionResult = establishFullLoginSession($db, $user, $ip, $userAgent, $tzHint, 'password');
jsonResponse(true, 'Login successful', array_merge(['otp_required' => false], $sessionResult));

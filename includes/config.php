<?php
// ============================================================
// Calibration Management System - Configuration File
// Edit these values to match your XAMPP / hosting environment
// ============================================================

require_once __DIR__ . '/error_page.php';

// --- Load .env (secrets override) ---
// Create a .env file in the project root (see .env.example).
// Values in .env take precedence over the defaults below.
$_envFile = __DIR__ . '/../.env';
$_env     = file_exists($_envFile) ? (parse_ini_file($_envFile) ?: []) : [];

// --- MySQL Environment Auto-Detection ---
$_httpHost = $_SERVER['HTTP_HOST'] ?? '';
$_isLocal  = in_array($_httpHost, ['localhost', '127.0.0.1', '::1']) 
             || str_contains($_httpHost, 'localhost') 
             || str_contains($_httpHost, '127.0.0.1')
             || str_contains(strtolower(__DIR__), 'xampp')
             || str_contains(strtolower($_SERVER['DOCUMENT_ROOT'] ?? ''), 'xampp')
             || preg_match('/^(192\.168\.|10\.|172\.(1[6-9]|2[0-9]|3[0-1])\.)/', $_httpHost)
             || str_ends_with(explode(':', $_httpHost)[0], '.local')
             || (php_sapi_name() === 'cli' && empty($_httpHost));

define('SHREEJI_DEBUG', $_isLocal);

define('DB_HOST',     $_isLocal ? '127.0.0.1' : ($_env['DB_HOST'] ?? 'localhost'));
define('DB_USER',     $_isLocal ? 'root'      : ($_env['DB_USER'] ?? 'root'));
define('DB_PASS',     $_isLocal ? ''          : ($_env['DB_PASS'] ?? ''));
define('DB_NAME',     !empty($_env['DB_NAME']) ? $_env['DB_NAME'] : 'shreeji_instruments');
define('DB_PORT',     (int)($_env['DB_PORT'] ?? 3306));

// --- Global Uncaught Exception Handler ---
set_exception_handler(function (Throwable $ex) {
    error_log('Uncaught Exception: ' . $ex->getMessage() . ' in ' . $ex->getFile() . ':' . $ex->getLine());
    if (function_exists('renderErrorPage')) {
        renderErrorPage(
            'System Error Occurred',
            'An unexpected error occurred while processing your request. Our team has been notified.',
            $ex,
            500
        );
    } else {
        http_response_code(500);
        die('System Error Occurred');
    }
});

// --- Cloudinary ---
define('CLOUDINARY_CLOUD_NAME',    $_env['CLOUDINARY_CLOUD_NAME']    ?? getenv('CLOUDINARY_CLOUD_NAME')    ?? '');
define('CLOUDINARY_API_KEY',       $_env['CLOUDINARY_API_KEY']       ?? getenv('CLOUDINARY_API_KEY')       ?? '');
define('CLOUDINARY_API_SECRET',    $_env['CLOUDINARY_API_SECRET']    ?? getenv('CLOUDINARY_API_SECRET')    ?? '');
define('CLOUDINARY_UPLOAD_PRESET', $_env['CLOUDINARY_UPLOAD_PRESET'] ?? getenv('CLOUDINARY_UPLOAD_PRESET') ?? '');

// --- App ---
define('APP_NAME',    $_env['APP_NAME']    ?? 'Calibration Management System');

// --- Email Delivery & OTP Security ---
define('MAIL_PROVIDER',        $_env['MAIL_PROVIDER']        ?? (getenv('MAIL_PROVIDER') ?: 'brevo'));
define('BREVO_API_KEY',        $_env['BREVO_API_KEY']        ?? (getenv('BREVO_API_KEY') ?: ''));
define('MAIL_FROM_EMAIL',      $_env['MAIL_FROM_EMAIL']      ?? (getenv('MAIL_FROM_EMAIL') ?: ''));
define('MAIL_FROM_NAME',       $_env['MAIL_FROM_NAME']       ?? (getenv('MAIL_FROM_NAME') ?: APP_NAME));
define('OTP_HMAC_SECRET',      $_env['OTP_HMAC_SECRET']      ?? (getenv('OTP_HMAC_SECRET') ?: ''));
define('OTP_EXPIRY_SECONDS',   max(60, (int)($_env['OTP_EXPIRY_SECONDS']   ?? (getenv('OTP_EXPIRY_SECONDS') ?: 300))));
define('OTP_MAX_ATTEMPTS',     max(1,  (int)($_env['OTP_MAX_ATTEMPTS']     ?? (getenv('OTP_MAX_ATTEMPTS') ?: 5))));
define('OTP_RESEND_COOLDOWN',  max(15, (int)($_env['OTP_RESEND_COOLDOWN']  ?? (getenv('OTP_RESEND_COOLDOWN') ?: 60))));
define('OTP_MAX_REQUESTS_15M', max(1,  (int)($_env['OTP_MAX_REQUESTS_15M'] ?? (getenv('OTP_MAX_REQUESTS_15M') ?: 5))));
define('OTP_PENDING_TTL',      max(60, (int)($_env['OTP_PENDING_TTL']      ?? (getenv('OTP_PENDING_TTL') ?: 900))));

// --- Support Contact (Error Pages) ---
define('SUPPORT_NAME',  $_env['SUPPORT_NAME']  ?? 'Shreeji Instruments Support');
define('SUPPORT_PHONE', $_env['SUPPORT_PHONE'] ?? '+91 99049 04610');
define('SUPPORT_EMAIL', $_env['SUPPORT_EMAIL'] ?? 'info@shreejiinstruments.com');

// Certificate Specific Config
define('CERT_COMPANY_NAME',     $_env['CERT_COMPANY_NAME']     ?? 'CALIBRATION MANAGEMENT SYSTEM');
define('CERT_COMPANY_TAGLINE',  $_env['CERT_COMPANY_TAGLINE']  ?? 'SALES • SERVICE • REPAIRING • CALIBRATIONS');
define('CERT_CALIBRATOR_NAME',  $_env['CERT_CALIBRATOR_NAME']  ?? 'YOGESH BHAI');
define('CERT_CALIBRATOR_TITLE', $_env['CERT_CALIBRATOR_TITLE'] ?? 'PROPRIETOR');
define('CERT_CALIB_ORG',        $_env['CERT_CALIB_ORG']        ?? 'NATIONAL COUNCIL FOR CEMENT AND BUILDING MATERIALS');

// Dynamically detect APP_URL based on the request to support different directories (e.g. directly under htdocs or nested)
$projectDir = str_replace('\\', '/', dirname(__DIR__));
$docRoot = str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? '');
if ($docRoot && strpos($projectDir, $docRoot) === 0) {
    $relativePath = substr($projectDir, strlen($docRoot));
} else {
    $relativePath = '/calibration certificate';
}
$relativePath = str_replace(' ', '%20', $relativePath);
$_isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
         || (strtolower((string)($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https')
         || ((string)($_SERVER['SERVER_PORT'] ?? '') === '443');
$protocol = $_isHttps ? "https://" : "http://";
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$dynamicAppUrl = rtrim($protocol . $host . $relativePath, '/');

define('APP_URL',     $dynamicAppUrl); // Dynamically detected URL without trailing slash
define('UPLOAD_DIR',  dirname(__DIR__) . '/uploads/');
define('TIMEZONE',    'Asia/Kolkata');

date_default_timezone_set(TIMEZONE);

// --- Session hardening (stay logged in until manual logout) ---
ini_set('session.gc_maxlifetime', '31536000');
ini_set('session.cookie_lifetime', '31536000');
session_set_cookie_params([
    'lifetime' => 31536000,                                // Expire in 1 year instead of browser close
    'path'     => '/',
    'secure'   => $_isHttps,
    'httponly' => true,                                    // Not accessible via JavaScript
    'samesite' => 'Strict',                               // Block cross-site requests
]);
session_start();

// --- Idle session timeout ---
// Removed: The user will now stay logged in until they explicitly click Logout.
if (!empty($_SESSION['user_id']) && !empty($_SESSION['auth_verified']) && empty($_SESSION['otp_pending'])) {
    $_SESSION['last_activity'] = time();
}

// --- HTTP Security Headers ---
if (!headers_sent()) {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: SAMEORIGIN');
    header('Referrer-Policy: strict-origin-when-cross-origin');
    header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
    header(
        "Content-Security-Policy: " .
        "default-src 'self'; " .
        "script-src 'self' 'unsafe-inline' cdnjs.cloudflare.com; " .
        "style-src 'self' 'unsafe-inline' fonts.googleapis.com cdnjs.cloudflare.com; " .
        "font-src 'self' fonts.gstatic.com cdnjs.cloudflare.com data:; " .
        "img-src 'self' data: blob: res.cloudinary.com *.cloudinary.com; " .
        "connect-src 'self' api.cloudinary.com res.cloudinary.com *.cloudinary.com blob: data:; " .
        "frame-src 'self' blob: data:; " .
        "object-src 'self' blob:; " .
        "base-uri 'self'; " .
        "form-action 'self';"
    );
}

// --- PDO Connection ---
function getDB(): PDO {
    static $pdo = null;
    if ($pdo === null) {
        $configsToTry = [
            [
                'host' => DB_HOST,
                'port' => DB_PORT,
                'user' => DB_USER,
                'pass' => DB_PASS,
                'name' => DB_NAME,
            ]
        ];

        // If primary config is not local XAMPP, add local XAMPP as a fallback
        if (DB_HOST !== '127.0.0.1' && DB_HOST !== 'localhost') {
            $configsToTry[] = [
                'host' => '127.0.0.1',
                'port' => 3306,
                'user' => 'root',
                'pass' => '',
                'name' => DB_NAME,
            ];
            $configsToTry[] = [
                'host' => 'localhost',
                'port' => 3306,
                'user' => 'root',
                'pass' => '',
                'name' => DB_NAME,
            ];
            if (DB_NAME !== 'shreeji_instruments') {
                $configsToTry[] = [
                    'host' => '127.0.0.1',
                    'port' => 3306,
                    'user' => 'root',
                    'pass' => '',
                    'name' => 'shreeji_instruments',
                ];
            }
        } elseif (DB_NAME !== 'shreeji_instruments') {
            // Local XAMPP fallback if default shreeji_instruments DB is used instead of .env DB_NAME
            $configsToTry[] = [
                'host' => DB_HOST,
                'port' => DB_PORT,
                'user' => DB_USER,
                'pass' => DB_PASS,
                'name' => 'shreeji_instruments',
            ];
        }

        $lastException = null;
        foreach ($configsToTry as $c) {
            try {
                $dsn = "mysql:host={$c['host']};port={$c['port']};dbname={$c['name']};charset=utf8mb4";
                $pdo = new PDO($dsn, $c['user'], $c['pass'], [
                    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES   => false,
                    PDO::ATTR_TIMEOUT            => 3,
                ]);
                try {
                    $pdo->exec("SET time_zone = '+05:30'");
                } catch (Throwable $tzEx) {
                    // Ignore if host restricts session time_zone
                }
                return $pdo;
            } catch (PDOException $e) {
                $lastException = $e;
            }
        }

        error_log('DB connection failed: ' . ($lastException ? $lastException->getMessage() : 'Unknown error'));
        if (function_exists('renderErrorPage')) {
            renderErrorPage(
                'Database Connection Failed',
                'Unable to establish a connection to the database server. Please check database server status or try again shortly.',
                $lastException,
                500
            );
        } else {
            http_response_code(500);
            die(json_encode(['success' => false, 'message' => 'Database connection failed. Please contact support.']));
        }
    }
    return $pdo;
}

// --- JSON response helper ---
function jsonResponse(bool $success, string $message, array $data = [], int $statusCode = 200): void {
    http_response_code($statusCode);
    header('Content-Type: application/json');
    echo json_encode(array_merge(['success' => $success, 'message' => $message], $data));
    exit;
}

// --- Client IP, Device & Reference Location Helpers ---
function getClientIp(): string {
    $candidates = [];
    if (!empty($_SERVER['HTTP_CF_CONNECTING_IP'])) {
        $candidates[] = trim((string)$_SERVER['HTTP_CF_CONNECTING_IP']);
    }
    if (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
        foreach (explode(',', (string)$_SERVER['HTTP_X_FORWARDED_FOR']) as $part) {
            $candidates[] = trim($part);
        }
    }
    if (!empty($_SERVER['REMOTE_ADDR'])) {
        $candidates[] = trim((string)$_SERVER['REMOTE_ADDR']);
    }
    foreach ($candidates as $ip) {
        if (str_starts_with($ip, '::ffff:')) {
            $ip = substr($ip, 7);
        }
        if (filter_var($ip, FILTER_VALIDATE_IP)) {
            return $ip;
        }
    }
    return '0.0.0.0';
}

function getForwardedFor(): ?string {
    $fwd = trim((string)($_SERVER['HTTP_X_FORWARDED_FOR'] ?? ''));
    return $fwd !== '' ? substr($fwd, 0, 255) : null;
}

function parseDeviceInfo(?string $userAgent = null): string {
    $ua = trim((string)($userAgent ?? ($_SERVER['HTTP_USER_AGENT'] ?? '')));
    if ($ua === '') {
        return 'Unknown Device';
    }

    $deviceType = 'Desktop';
    if (preg_match('/iPad|Tablet|PlayBook|Silk/i', $ua) || (preg_match('/Android/i', $ua) && !preg_match('/Mobile/i', $ua))) {
        $deviceType = 'Tablet';
    } elseif (preg_match('/Mobile|iPhone|iPod|Android.*Mobile|BlackBerry|IEMobile|Opera Mini/i', $ua)) {
        $deviceType = 'Mobile';
    } elseif (preg_match('/bot|crawl|spider|curl|wget|python|php/i', $ua)) {
        $deviceType = 'Automated / CLI';
    }

    $os = 'Unknown OS';
    if (preg_match('/iPhone/i', $ua)) {
        $os = 'iPhone (iOS)';
    } elseif (preg_match('/iPad/i', $ua)) {
        $os = 'iPad (iPadOS)';
    } elseif (preg_match('/Android\s*([0-9.]+)?/i', $ua, $m)) {
        $os = 'Android' . (!empty($m[1]) ? ' ' . $m[1] : '');
    } elseif (preg_match('/Windows NT 10\.0/i', $ua)) {
        $os = 'Windows 10/11';
    } elseif (preg_match('/Windows/i', $ua)) {
        $os = 'Windows';
    } elseif (preg_match('/Mac OS X/i', $ua)) {
        $os = 'macOS';
    } elseif (preg_match('/Linux/i', $ua)) {
        $os = 'Linux';
    }

    $browser = 'Browser';
    if (preg_match('/Edg(?:A|iOS)?\/([0-9.]+)/i', $ua)) {
        $browser = 'Edge';
    } elseif (preg_match('/OPR\/|Opera/i', $ua)) {
        $browser = 'Opera';
    } elseif (preg_match('/CriOS\/|Chrome\/([0-9.]+)/i', $ua) && !preg_match('/Edg/i', $ua)) {
        $browser = 'Chrome';
    } elseif (preg_match('/FxiOS\/|Firefox\//i', $ua)) {
        $browser = 'Firefox';
    } elseif (preg_match('/Safari\//i', $ua) && !preg_match('/Chrome|CriOS|Edg/i', $ua)) {
        $browser = 'Safari';
    } elseif (preg_match('/curl/i', $ua)) {
        $browser = 'cURL';
    }

    return "{$deviceType} • {$os} • {$browser}";
}

function resolveIpLocation(string $ip, ?string $tzHint = null, bool $allowNetwork = false): string {
    $tzSuffix = ($tzHint && preg_match('/^[A-Za-z0-9_\/+-]{2,60}$/', $tzHint)) ? " ({$tzHint})" : '';
    if ($ip === '' || $ip === '0.0.0.0' || filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
        return 'Localhost / Private Network' . $tzSuffix;
    }

    $cacheDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shreeji_geo';
    if (!is_dir($cacheDir)) {
        @mkdir($cacheDir, 0700, true);
    }
    $cacheFile = $cacheDir . DIRECTORY_SEPARATOR . md5($ip) . '.json';
    if (is_file($cacheFile)) {
        $cached = json_decode((string)@file_get_contents($cacheFile), true);
        $ttl = !empty($cached['failed']) ? 3600 : 604800;
        if (!empty($cached['label']) && (time() - @filemtime($cacheFile)) < $ttl) {
            return (string)$cached['label'] . ($tzSuffix && !str_contains((string)$cached['label'], (string)$tzHint) ? $tzSuffix : '');
        }
    }

    $label = '';
    $failed = false;
    if ($allowNetwork) {
        try {
            $url = 'http://ip-api.com/json/' . rawurlencode($ip) . '?fields=status,country,regionName,city,isp';
            $raw = null;
            if (function_exists('curl_init')) {
                $ch = curl_init($url);
                curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
                curl_setopt($ch, CURLOPT_NOSIGNAL, 1);
                curl_setopt($ch, CURLOPT_CONNECTTIMEOUT_MS, 500);
                curl_setopt($ch, CURLOPT_TIMEOUT_MS, 800);
                $raw = curl_exec($ch);
                curl_close($ch);
            }
            if ($raw) {
                $geo = json_decode((string)$raw, true);
                if (is_array($geo) && ($geo['status'] ?? '') === 'success') {
                    $parts = array_filter([
                        trim((string)($geo['city'] ?? '')),
                        trim((string)($geo['regionName'] ?? '')),
                        trim((string)($geo['country'] ?? '')),
                    ]);
                    $label = implode(', ', $parts);
                    if (!empty($geo['isp'])) {
                        $label .= ($label !== '' ? ' • ' : '') . trim((string)$geo['isp']);
                    }
                }
            } else {
                $failed = true;
            }
        } catch (Throwable $e) {
            $failed = true;
        }
    }

    if ($label === '' && !empty($_SERVER['HTTP_CF_IPCOUNTRY'])) {
        $label = 'Country: ' . clean((string)$_SERVER['HTTP_CF_IPCOUNTRY']);
    }
    if ($label === '') {
        $label = 'Public IP (' . $ip . ')';
    }

    if ($allowNetwork) {
        @file_put_contents($cacheFile, json_encode(['label' => $label, 'failed' => $failed, 'ts' => time()]));
    }
    return $label . ($tzSuffix && !str_contains($label, (string)$tzHint) ? $tzSuffix : '');
}

// --- Sanitize ---
function clean(string $val): string {
    return htmlspecialchars(strip_tags(trim($val)));
}

// --- Auth state helpers ---
function isApiRequest(): bool {
    return isset($_SERVER['HTTP_X_REQUESTED_WITH'])
        || isset($_SERVER['HTTP_X_CSRF_TOKEN'])
        || (isset($_SERVER['HTTP_ACCEPT']) && str_contains($_SERVER['HTTP_ACCEPT'], 'application/json'));
}

function isFullyAuthenticated(): bool {
    return !empty($_SESSION['user_id'])
        && !empty($_SESSION['auth_verified'])
        && $_SESSION['auth_verified'] === true
        && empty($_SESSION['otp_pending']);
}

function hasPendingOtpSession(): bool {
    if (empty($_SESSION['otp_pending']) || !is_array($_SESSION['otp_pending'])) {
        return false;
    }
    $pending = $_SESSION['otp_pending'];
    if (empty($pending['user_id']) || empty($pending['challenge_id']) || empty($pending['expires_at'])) {
        unset($_SESSION['otp_pending']);
        return false;
    }
    if ((int)$pending['expires_at'] < time()) {
        unset($_SESSION['otp_pending']);
        $_SESSION['otp_session_expired'] = true;
        return false;
    }
    return true;
}

function clearAuthSession(bool $destroySession = false): void {
    unset(
        $_SESSION['user_id'],
        $_SESSION['auth_verified'],
        $_SESSION['user'],
        $_SESSION['otp_pending'],
        $_SESSION['otp_session_expired'],
        $_SESSION['last_activity'],
        $_SESSION['_last_seen_ping']
    );
    if ($destroySession) {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 3600,
                $params['path'], $params['domain'],
                $params['secure'], $params['httponly']
            );
        }
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_destroy();
        }
    }
}

// --- Auth check ---
function requireLogin(): void {
    $isApiCall = isApiRequest();

    if (!isFullyAuthenticated()) {
        // Pending OTP session must never access protected pages or APIs
        if (hasPendingOtpSession()) {
            if ($isApiCall) {
                jsonResponse(false, 'OTP verification required.', ['otp_required' => true], 401);
            }
            header('Location: ' . APP_URL . '/verify_otp.php');
            exit;
        }
        // Clear any partial/legacy session keys without auth_verified
        unset($_SESSION['user_id'], $_SESSION['auth_verified'], $_SESSION['user']);
        if ($isApiCall) {
            jsonResponse(false, 'Unauthorised', [], 401);
        }
        header('Location: ' . APP_URL . '/login.php');
        exit;
    }

    $now = time();
    if (empty($_SESSION['_last_seen_ping']) || ($now - (int)$_SESSION['_last_seen_ping']) >= 60) {
        $_SESSION['_last_seen_ping'] = $now;
        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT id, name, phone, email, role, active FROM users WHERE id = ? LIMIT 1");
            $stmt->execute([(int)$_SESSION['user_id']]);
            $u = $stmt->fetch();
            if (!$u || (int)$u['active'] !== 1) {
                clearAuthSession(true);
                if ($isApiCall) {
                    jsonResponse(false, 'Account disabled or not found.', [], 401);
                }
                header('Location: ' . APP_URL . '/login.php');
                exit;
            }
            $_SESSION['user'] = [
                'id'       => (int)$u['id'],
                'name'     => $u['name'],
                'phone'    => $u['phone'],
                'email'    => $u['email'] ?? '',
                'role'     => $u['role'],
                'login_ip' => $_SESSION['user']['login_ip'] ?? getClientIp(),
            ];
            $ip = getClientIp();
            try {
                $db->prepare("UPDATE users SET last_seen_ip = ?, last_seen_at = ? WHERE id = ?")
                   ->execute([$ip, date('Y-m-d H:i:s'), (int)$u['id']]);
            } catch (PDOException $e) {
                // Schema columns may not exist before first migration
            }
        } catch (Throwable $e) {
            // Do not break requests on transient tracking error
        }
    }
}

// --- Role check (admin-only pages) ---
function requireRole(string $role): void {
    requireLogin();
    if (($_SESSION['user']['role'] ?? '') !== $role) {
        if (isApiRequest()) {
            jsonResponse(false, 'Forbidden', [], 403);
        }
        header('Location: ' . APP_URL . '/dashboard.php');
        exit;
    }
}

// --- CSRF helpers ---
function csrfToken(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function verifyCsrf(?string $bodyToken = null): void {
    // Priority: header → pre-decoded body token → re-read body → POST field
    $token = $_SERVER['HTTP_X_CSRF_TOKEN']
           ?? $bodyToken
           ?? (json_decode(file_get_contents('php://input'), true)['csrf_token'] ?? null)
           ?? ($_POST['csrf_token'] ?? '');

    $sessionToken = $_SESSION['csrf_token'] ?? '';
    if ($sessionToken === '' || !hash_equals($sessionToken, (string) $token)) {
        http_response_code(403);
        die(json_encode(['success' => false, 'message' => 'Invalid CSRF token']));
    }
}

// --- Persistent file-based rate limiter ---
// Counters survive page reloads and cookie clears (unlike the session-based login limiter).
// $identifier  — unique key, e.g. 'contact_127.0.0.1'
// $maxHits     — maximum allowed hits within the window
// $windowSec   — rolling window length in seconds
function rateLimitCheck(string $identifier, int $maxHits, int $windowSec): void {
    $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shreeji_rl';
    if (!is_dir($dir)) {
        @mkdir($dir, 0700, true);
    }

    $file = $dir . DIRECTORY_SEPARATOR . md5($identifier) . '.json';
    $fp   = @fopen($file, 'c+');
    if (!$fp) {
        return; // Fail open if filesystem is unavailable
    }

    flock($fp, LOCK_EX);

    $raw  = fread($fp, 512);
    $data = ($raw !== false && $raw !== '') ? (json_decode($raw, true) ?: []) : [];

    $now = time();
    if (empty($data['window_start']) || ($now - (int)$data['window_start']) > $windowSec) {
        $data = ['count' => 0, 'window_start' => $now];
    }

    $data['count']++;

    ftruncate($fp, 0);
    rewind($fp);
    fwrite($fp, json_encode($data));
    flock($fp, LOCK_UN);
    fclose($fp);

    if ($data['count'] > $maxHits) {
        http_response_code(429);
        header('Retry-After: ' . ($windowSec - ($now - (int)$data['window_start'])));
        die(json_encode(['success' => false, 'message' => 'Too many requests. Please slow down and try again later.']));
    }
}
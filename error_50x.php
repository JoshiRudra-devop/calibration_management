<?php
// ============================================================
// Shreeji Instruments - Standalone Error 50x Handler Page
// Zero-dependency error page for 500, 502, 503, 504 server errors
// ============================================================

$statusCode = http_response_code() ?: 500;
if ($statusCode < 400) {
    $statusCode = 500;
}

$titles = [
    500 => "Internal Server Error",
    502 => "Bad Gateway Error",
    503 => "Service Temporarily Unavailable",
    504 => "Gateway Timeout Error"
];

$messages = [
    500 => "The server encountered an unexpected error while processing your request.",
    502 => "The web server received an invalid response from the database or backend gateway.",
    503 => "The server is currently under maintenance or temporarily overloaded. Please try again shortly.",
    504 => "The server gateway timed out waiting for a response from the database."
];

$title = $titles[$statusCode] ?? "Server Connection Issue";
$message = $messages[$statusCode] ?? "We are experiencing a temporary server connection issue. Please retry.";

// Include the master error renderer if available
$errorPageFile = __DIR__ . '/includes/error_page.php';
if (file_exists($errorPageFile)) {
    require_once $errorPageFile;
    if (function_exists('renderErrorPage')) {
        renderErrorPage($title, $message, null, $statusCode);
    }
}

// Compute root-relative home URL for standalone fallback
$projectDir = str_replace('\\', '/', __DIR__);
$docRoot    = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
$homeUrl    = '/index.php';
if ($docRoot !== '' && strpos($projectDir, $docRoot) === 0) {
    $relativePath = str_replace(' ', '%20', substr($projectDir, strlen($docRoot)));
    $homeUrl = rtrim($relativePath, '/') . '/index.php';
}

// Fallback HTML if includes/error_page.php is not accessible
http_response_code($statusCode);
header('Content-Type: text/html; charset=UTF-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> — Shreeji Instruments</title>
    <style>
        body {
            background: #061a14;
            color: #f0fdf9;
            font-family: system-ui, -apple-system, sans-serif;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            margin: 0;
        }
        .card {
            background: rgba(15, 35, 30, 0.85);
            border: 1px solid rgba(0, 200, 150, 0.2);
            border-radius: 20px;
            padding: 2.5rem;
            max-width: 500px;
            text-align: center;
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5);
        }
        .icon {
            color: #ef4444;
            margin-bottom: 1rem;
            display: flex;
            justify-content: center;
        }
        h1 { font-size: 1.5rem; margin-bottom: 0.5rem; }
        p { color: #94a3b8; font-size: 0.95rem; margin-bottom: 1.5rem; line-height: 1.5; }
        .btn {
            background: #00e6a8;
            color: #041410;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 600;
            display: inline-block;
        }
    </style>
</head>
<body>
    <div class="card">
        <div class="icon" aria-hidden="true">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <path d="M10.29 3.86L1.82 18a2 2 0 0 0 1.71 3h16.94a2 2 0 0 0 1.71-3L13.71 3.86a2 2 0 0 0-3.42 0z"></path>
                <line x1="12" y1="9" x2="12" y2="13"></line>
                <line x1="12" y1="17" x2="12.01" y2="17"></line>
            </svg>
        </div>
        <h1><?= htmlspecialchars($title) ?> (Error <?= $statusCode ?>)</h1>
        <p><?= htmlspecialchars($message) ?></p>
        <a href="<?= htmlspecialchars($homeUrl) ?>" class="btn">Return to Home</a>
    </div>
</body>
</html>

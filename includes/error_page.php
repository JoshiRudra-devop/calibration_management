<?php
// ============================================================
// Shreeji Instruments - Global Custom Error Page Generator
// Handles database failures, 50x server errors & uncaught exceptions
// ============================================================

/**
 * Resolves the root index.php URL whether running from domain root,
 * a nested route, or a subfolder deployment.
 */
function resolveErrorHomeUrl(): string {
    if (defined('APP_URL') && APP_URL !== '') {
        return rtrim(APP_URL, '/') . '/index.php';
    }

    $projectDir = str_replace('\\', '/', dirname(__DIR__));
    $docRoot    = rtrim(str_replace('\\', '/', $_SERVER['DOCUMENT_ROOT'] ?? ''), '/');
    if ($docRoot !== '' && strpos($projectDir, $docRoot) === 0) {
        $relativePath = substr($projectDir, strlen($docRoot));
        $relativePath = str_replace(' ', '%20', $relativePath);
        return rtrim($relativePath, '/') . '/index.php';
    }

    return '/index.php';
}

function renderErrorPage(
    string $title = "Server Connection Interrupted",
    string $message = "We are unable to communicate with the database server right now. This is usually temporary.",
    ?Throwable $exception = null,
    int $statusCode = 500
): void {
    if (!headers_sent()) {
        http_response_code($statusCode);
        header('Content-Type: text/html; charset=UTF-8');
    }

    // If request expects JSON (AJAX/API request), output JSON response instead of HTML
    $isJsonRequest = (
        (!empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) === 'xmlhttprequest') ||
        (!empty($_SERVER['HTTP_ACCEPT']) && str_contains(strtolower($_SERVER['HTTP_ACCEPT']), 'application/json')) ||
        (isset($_GET['api']) || str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/'))
    );

    if ($isJsonRequest) {
        if (!headers_sent()) {
            header('Content-Type: application/json; charset=UTF-8');
        }
        echo json_encode([
            'success'   => false,
            'error'     => true,
            'code'      => $statusCode,
            'message'   => $message,
            'timestamp' => date('Y-m-d H:i:s'),
        ], JSON_PRETTY_PRINT);
        exit;
    }

    $appName      = defined('APP_NAME') ? APP_NAME : 'Shreeji Instruments';
    $homeUrl      = resolveErrorHomeUrl();
    $supportName  = defined('SUPPORT_NAME')  ? SUPPORT_NAME  : 'Shreeji Instruments Support';
    $supportPhone = defined('SUPPORT_PHONE') ? SUPPORT_PHONE : '+91 99049 04610';
    $supportEmail = defined('SUPPORT_EMAIL') ? SUPPORT_EMAIL : 'info@shreejiinstruments.com';
    $sanitizedDetail = ($exception && (defined('SHREEJI_DEBUG') && SHREEJI_DEBUG)) ? $exception->getMessage() : null;
    ?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= htmlspecialchars($title) ?> — <?= htmlspecialchars($appName) ?></title>
    <style>
        :root {
            --bg-start: #041410;
            --bg-end: #0a2620;
            --card-bg: rgba(15, 35, 30, 0.75);
            --card-border: rgba(0, 200, 150, 0.2);
            --accent: #00e6a8;
            --accent-glow: rgba(0, 230, 168, 0.35);
            --text-main: #f0fdf9;
            --text-muted: #94a3b8;
            --danger: #ef4444;
            --danger-glow: rgba(239, 68, 68, 0.3);
        }

        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
            font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }

        body {
            background: radial-gradient(circle at top, var(--bg-end), var(--bg-start));
            color: var(--text-main);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 1.5rem;
            overflow-x: hidden;
        }

        .error-card {
            background: var(--card-bg);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid var(--card-border);
            box-shadow: 0 20px 50px rgba(0, 0, 0, 0.5), 0 0 30px rgba(0, 200, 150, 0.08);
            border-radius: 20px;
            max-width: 540px;
            width: 100%;
            padding: 2.75rem 2.25rem;
            text-align: center;
            position: relative;
            animation: cardAppear 0.5s ease-out forwards;
        }

        @keyframes cardAppear {
            0% { opacity: 0; transform: translateY(20px) scale(0.97); }
            100% { opacity: 1; transform: translateY(0) scale(1); }
        }

        .icon-badge {
            width: 84px;
            height: 84px;
            background: rgba(239, 68, 68, 0.12);
            border: 2px solid var(--danger);
            box-shadow: 0 0 25px var(--danger-glow);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 1.75rem;
            color: var(--danger);
            animation: pulseGlow 2s infinite ease-in-out;
        }

        @keyframes pulseGlow {
            0%, 100% { transform: scale(1); box-shadow: 0 0 25px var(--danger-glow); }
            50% { transform: scale(1.05); box-shadow: 0 0 40px rgba(239, 68, 68, 0.5); }
        }

        @keyframes spin {
            to { transform: rotate(360deg); }
        }

        .spin {
            animation: spin 1.2s linear infinite;
        }

        .error-card h1 {
            font-size: 1.65rem;
            font-weight: 700;
            margin-bottom: 0.75rem;
            color: var(--text-main);
            letter-spacing: -0.02em;
        }

        .error-card p.description {
            font-size: 0.95rem;
            color: var(--text-muted);
            line-height: 1.6;
            margin-bottom: 2rem;
        }

        .auto-retry-container {
            background: rgba(0, 0, 0, 0.3);
            border-radius: 10px;
            padding: 0.85rem 1rem;
            margin-bottom: 2rem;
            border: 1px solid rgba(255, 255, 255, 0.05);
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 0.75rem;
            font-size: 0.85rem;
            color: var(--text-muted);
        }

        .retry-bar-outer {
            flex: 1;
            height: 4px;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 2px;
            overflow: hidden;
            position: relative;
        }

        .retry-bar-inner {
            height: 100%;
            background: var(--accent);
            width: 100%;
            transition: width 1s linear;
        }

        .btn-group {
            display: flex;
            gap: 1rem;
            justify-content: center;
            flex-wrap: wrap;
        }

        .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.75rem 1.5rem;
            border-radius: 10px;
            font-weight: 600;
            font-size: 0.9rem;
            cursor: pointer;
            text-decoration: none;
            transition: all 0.2s ease;
            border: none;
        }

        .btn-primary {
            background: var(--accent);
            color: #041410;
            box-shadow: 0 4px 15px var(--accent-glow);
        }

        .btn-primary:hover {
            background: #14ffbe;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(0, 230, 168, 0.5);
        }

        .btn-secondary {
            background: rgba(255, 255, 255, 0.08);
            color: var(--text-main);
            border: 1px solid rgba(255, 255, 255, 0.15);
        }

        .btn-secondary:hover {
            background: rgba(255, 255, 255, 0.15);
            transform: translateY(-2px);
        }

        .details-toggle {
            margin-top: 2rem;
            font-size: 0.8rem;
            color: var(--text-muted);
            cursor: pointer;
            text-decoration: underline;
            background: none;
            border: none;
        }

        .details-box {
            display: none;
            margin-top: 1rem;
            background: rgba(0, 0, 0, 0.5);
            padding: 1rem;
            border-radius: 8px;
            font-family: monospace;
            font-size: 0.75rem;
            color: #f87171;
            text-align: left;
            word-break: break-all;
            max-height: 150px;
            overflow-y: auto;
            border: 1px solid rgba(239, 68, 68, 0.2);
        }

        .support-info {
            margin-top: 2.25rem;
            padding-top: 1.25rem;
            border-top: 1px solid rgba(255, 255, 255, 0.08);
            font-size: 0.8rem;
            color: var(--text-muted);
        }

        .support-contacts {
            margin-top: 6px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-wrap: wrap;
            gap: 0.75rem;
        }

        .support-item {
            display: inline-flex;
            align-items: center;
            gap: 0.35rem;
        }
    </style>
</head>
<body>
    <div class="error-card">
        <div class="icon-badge" aria-hidden="true">
            <svg width="36" height="36" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <rect x="2" y="2" width="20" height="8" rx="2" ry="2"></rect>
                <rect x="2" y="14" width="20" height="8" rx="2" ry="2"></rect>
                <line x1="6" y1="6" x2="6.01" y2="6"></line>
                <line x1="6" y1="18" x2="6.01" y2="18"></line>
            </svg>
        </div>

        <h1><?= htmlspecialchars($title) ?></h1>
        <p class="description"><?= htmlspecialchars($message) ?></p>

        <div class="auto-retry-container" id="retryBox">
            <span id="retryLabel">Auto-retrying in <b id="countdownSec">10</b>s</span>
            <div class="retry-bar-outer" id="retryBarOuter">
                <div class="retry-bar-inner" id="retryProgress"></div>
            </div>
            <svg id="retrySpinner" class="spin" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="var(--accent)" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                <path d="M21 12a9 9 0 1 1-6.219-8.56"></path>
            </svg>
        </div>

        <div class="btn-group">
            <button type="button" onclick="manualRetry()" class="btn btn-primary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <polyline points="23 4 23 10 17 10"></polyline>
                    <polyline points="1 20 1 14 7 14"></polyline>
                    <path d="M3.51 9a9 9 0 0 1 14.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0 0 20.49 15"></path>
                </svg>
                Try Again Now
            </button>
            <a href="<?= htmlspecialchars($homeUrl) ?>" class="btn btn-secondary">
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                    <path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path>
                    <polyline points="9 22 9 12 15 12 15 22"></polyline>
                </svg>
                Home Dashboard
            </a>
        </div>

        <?php if ($sanitizedDetail): ?>
            <button type="button" onclick="toggleDetails()" class="details-toggle">View Technical Details</button>
            <div id="detailsBox" class="details-box">
                <?= htmlspecialchars($sanitizedDetail) ?>
            </div>
        <?php endif; ?>

        <div class="support-info">
            <p>Need urgent assistance? Contact <b><?= htmlspecialchars($supportName) ?></b></p>
            <?php if ($supportPhone !== '' || $supportEmail !== ''): ?>
                <div class="support-contacts">
                    <?php if ($supportPhone !== ''): ?>
                        <span class="support-item">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72 12.84 12.84 0 0 0 .7 2.81 2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45 12.84 12.84 0 0 0 2.81.7A2 2 0 0 1 22 16.92z"></path>
                            </svg>
                            <?= htmlspecialchars($supportPhone) ?>
                        </span>
                    <?php endif; ?>
                    <?php if ($supportEmail !== ''): ?>
                        <span class="support-item">
                            <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                <path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"></path>
                                <polyline points="22,6 12,13 2,6"></polyline>
                            </svg>
                            <?= htmlspecialchars($supportEmail) ?>
                        </span>
                    <?php endif; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <script>
        (function () {
            const DELAYS = [10, 20, 40];
            const RETRY_TTL_MS = 5 * 60 * 1000;
            const STORAGE_KEY = 'shreeji_err_retries_' + window.location.pathname;

            const retryLabel = document.getElementById('retryLabel');
            const retryBarOuter = document.getElementById('retryBarOuter');
            const retrySpinner = document.getElementById('retrySpinner');
            const progressEl = document.getElementById('retryProgress');

            function getRetryState() {
                try {
                    const raw = sessionStorage.getItem(STORAGE_KEY);
                    if (!raw) return { count: 0, ts: Date.now() };
                    const parsed = JSON.parse(raw);
                    if (!parsed || (Date.now() - parsed.ts) > RETRY_TTL_MS) {
                        return { count: 0, ts: Date.now() };
                    }
                    return parsed;
                } catch (e) {
                    return { count: 0, ts: Date.now() };
                }
            }

            function saveRetryCount(count) {
                try {
                    sessionStorage.setItem(STORAGE_KEY, JSON.stringify({ count: count, ts: Date.now() }));
                } catch (e) {}
            }

            window.manualRetry = function () {
                try {
                    sessionStorage.removeItem(STORAGE_KEY);
                } catch (e) {}
                window.location.reload();
            };

            const state = getRetryState();
            if (state.count >= DELAYS.length) {
                if (retryLabel) retryLabel.textContent = 'Auto-retry paused after ' + DELAYS.length + ' attempts. Click Try Again Now.';
                if (retryBarOuter) retryBarOuter.style.display = 'none';
                if (retrySpinner) retrySpinner.style.display = 'none';
                return;
            }

            const totalSeconds = DELAYS[state.count];
            let secondsLeft = totalSeconds;
            const countdownEl = document.getElementById('countdownSec');
            if (countdownEl) countdownEl.textContent = secondsLeft;

            const timer = setInterval(function () {
                if (document.hidden) return;
                secondsLeft--;
                if (countdownEl) countdownEl.textContent = Math.max(0, secondsLeft);
                if (progressEl) progressEl.style.width = Math.max(0, (secondsLeft / totalSeconds) * 100) + '%';

                if (secondsLeft <= 0) {
                    clearInterval(timer);
                    saveRetryCount(state.count + 1);
                    window.location.reload();
                }
            }, 1000);
        })();

        function toggleDetails() {
            const box = document.getElementById('detailsBox');
            if (box) box.style.display = box.style.display === 'block' ? 'none' : 'block';
        }
    </script>
</body>
</html>
    <?php
    exit;
}

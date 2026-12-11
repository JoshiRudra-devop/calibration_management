<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/schema.php';
require_once __DIR__ . '/includes/audit.php';
require_once __DIR__ . '/includes/OtpService.php';

// Already fully authenticated -> go to role dashboard
if (isFullyAuthenticated()) {
    $dest = (($_SESSION['user']['role'] ?? '') === 'admin') ? '/admin.php' : '/dashboard.php';
    header('Location: ' . APP_URL . $dest);
    exit;
}

// Require a valid pending-authentication session
if (!hasPendingOtpSession()) {
    header('Location: ' . APP_URL . '/login.php');
    exit;
}

$db         = getDB();
$otpService = new OtpService($db);
$pending    = $_SESSION['otp_pending'];
$userId     = (int)$pending['user_id'];
$challengeId = (string)$pending['challenge_id'];

$status = $otpService->getChallengeStatus($userId, $challengeId);
if (!$status) {
    unset($_SESSION['otp_pending']);
    $_SESSION['otp_session_expired'] = true;
    header('Location: ' . APP_URL . '/login.php');
    exit;
}

// Progressive-enhancement non-JS POST handlers
$serverAlertType = 'info';
$serverAlertMsg  = 'A 6-digit verification code has been sent to your registered email address.';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf($_POST['csrf_token'] ?? null);
    $postAction = $_POST['form_action'] ?? 'verify_otp';
    $ip         = getClientIp();
    $userAgent  = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');

    if ($postAction === 'cancel_otp') {
        $otpService->invalidateChallenge($userId, $challengeId);
        unset($_SESSION['otp_pending'], $_SESSION['otp_session_expired']);
        header('Location: ' . APP_URL . '/login.php?mode=otp');
        exit;
    }

    if ($postAction === 'resend_otp') {
        $uStmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $uStmt->execute([$userId]);
        $userRow = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$userRow || (int)$userRow['active'] !== 1 || (int)($userRow['email_verified'] ?? 0) !== 1) {
            clearAuthSession(false);
            header('Location: ' . APP_URL . '/login.php');
            exit;
        }

        $resendRes = $otpService->issueChallenge($userRow, $ip, $userAgent, true);
        if (!empty($resendRes['success'])) {
            $_SESSION['otp_pending']['challenge_id'] = $resendRes['challenge_id'];
            $_SESSION['otp_pending']['masked_email'] = $resendRes['masked_email'];
            $_SESSION['otp_pending']['expires_at']   = time() + OTP_PENDING_TTL;
            $challengeId = $resendRes['challenge_id'];
            $status = $otpService->getChallengeStatus($userId, $challengeId) ?? $status;
            $serverAlertType = 'success';
            $serverAlertMsg  = 'A new verification code has been sent to ' . $resendRes['masked_email'] . '.';
        } else {
            $serverAlertType = 'error';
            $serverAlertMsg  = $resendRes['message'] ?? 'Could not resend verification code.';
        }
    }

    if ($postAction === 'verify_otp') {
        $digits = $_POST['otp_digits'] ?? [];
        $otpStr = is_array($digits) ? implode('', array_map('strval', $digits)) : (string)($_POST['otp'] ?? '');

        $uStmt = $db->prepare("SELECT * FROM users WHERE id = ? LIMIT 1");
        $uStmt->execute([$userId]);
        $userRow = $uStmt->fetch(PDO::FETCH_ASSOC);

        if (!$userRow || (int)$userRow['active'] !== 1) {
            clearAuthSession(false);
            header('Location: ' . APP_URL . '/login.php');
            exit;
        }

        $verifyRes = $otpService->verifyChallenge($userId, $challengeId, $otpStr, $ip);
        if (!empty($verifyRes['success'])) {
            $tzHint   = (string)($pending['timezone'] ?? '');
            $device   = parseDeviceInfo($userAgent);
            $location = resolveIpLocation($ip, $tzHint, true);
            $now      = date('Y-m-d H:i:s');

            unset($_SESSION['otp_pending'], $_SESSION['otp_session_expired']);
            session_regenerate_id(true);

            $_SESSION['user_id']         = (int)$userRow['id'];
            $_SESSION['auth_verified']   = true;
            $_SESSION['user']            = [
                'id'       => (int)$userRow['id'],
                'name'     => $userRow['name'],
                'phone'    => $userRow['phone'],
                'email'    => $userRow['email'] ?? '',
                'role'     => $userRow['role'],
                'login_ip' => $ip,
            ];
            $_SESSION['_last_seen_ping'] = time();
            $_SESSION['last_activity']   = time();

            try {
                $db->prepare(
                    "UPDATE users SET last_login_ip = ?, last_login_at = ?, last_login_device = ?, last_login_location = ?, last_seen_ip = ?, last_seen_at = ? WHERE id = ?"
                )->execute([$ip, $now, substr($device, 0, 180), substr($location, 0, 180), $ip, $now, (int)$userRow['id']]);
            } catch (PDOException $e) {
                error_log('User login tracking update failed: ' . $e->getMessage());
            }

            logAudit(
                (int)$userRow['id'],
                'LOGIN_SUCCESS',
                'users',
                (int)$userRow['id'],
                ['phone' => $userRow['phone'], 'role' => $userRow['role'], 'device' => $device, 'location' => $location, 'mfa' => 'email_otp'],
                "User #{$userRow['id']} ({$userRow['name']}) logged in with Email OTP",
                $db,
                $tzHint
            );

            $dest = ($userRow['role'] === 'admin') ? '/admin.php' : '/dashboard.php';
            header('Location: ' . APP_URL . $dest);
            exit;
        } else {
            $status = $otpService->getChallengeStatus($userId, $challengeId) ?? $status;
            $serverAlertType = 'error';
            $serverAlertMsg  = $verifyRes['message'] ?? 'Invalid verification code.';
        }
    }
}

$maskedEmail    = $status['masked_email'] ?? ($pending['masked_email'] ?? '***');
$expiresIn      = (int)($status['expires_in'] ?? 0);
$resendCooldown = (int)($status['resend_cooldown'] ?? 0);
$attemptsLeft   = (int)($status['attempts_remaining'] ?? 5);
$isBlocked      = !empty($status['is_expired']) || !empty($status['is_invalidated']) || !empty($status['is_consumed']) || $attemptsLeft <= 0;

$pageTitle  = 'Verify Your Identity';
$activePage = 'login';
include __DIR__ . '/includes/header.php';
?>

<style>
  .otp-shell {
    max-width: 440px;
    margin: 3.5rem auto;
    padding: 0 1rem;
  }
  .otp-card {
    background: var(--surface);
    border: 1.5px solid var(--border);
    border-radius: var(--radius-lg) !important;
    box-shadow: 0 4px 20px -2px rgba(0, 121, 107, 0.08);
    padding: 2rem 1.85rem 1.6rem;
    cursor: default;
  }
  .otp-brand-row {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
    margin-bottom: 1.25rem;
  }
  .otp-brand-logo {
    width: 52px;
    height: 52px;
    object-fit: cover;
    border: 2px solid var(--border);
    border-radius: 50% !important;
    background: #fff;
    margin-bottom: 0.75rem;
  }
  .otp-icon-badge {
    width: 48px;
    height: 48px;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, var(--primary) 0%, var(--accent) 100%);
    color: #fff;
    font-size: 1.25rem;
    border-radius: 10px !important;
    margin-bottom: 0.75rem;
    box-shadow: 0 4px 12px rgba(0, 121, 107, 0.18);
  }
  .otp-heading {
    color: var(--primary-dk);
    font-size: 1.3rem;
    font-weight: 700;
    margin: 0 0 0.35rem 0;
  }
  .otp-subtext {
    color: var(--text-lt);
    font-size: 12.5px;
    line-height: 1.5;
    margin: 0;
  }
  .otp-email-pill {
    display: inline-flex;
    align-items: center;
    gap: 0.45rem;
    margin-top: 0.65rem;
    padding: 0.35rem 0.75rem;
    background: var(--accent-lt);
    border: 1px solid var(--border);
    color: var(--primary-dk);
    font-size: 12.5px;
    font-weight: 600;
  }
  .otp-status-banner {
    padding: 0.72rem 0.9rem;
    border-radius: 6px !important;
    font-size: 12.5px;
    font-weight: 500;
    margin-bottom: 1.1rem;
    display: flex;
    align-items: flex-start;
    gap: 0.55rem;
    line-height: 1.45;
  }
  .otp-status-banner i { margin-top: 2px; flex-shrink: 0; }
  .otp-status-info    { background: #e0f2f1; color: #004d40; border: 1px solid #b2dfdb; }
  .otp-status-success { background: #dcfce7; color: #15803d; border: 1px solid #86efac; }
  .otp-status-error   { background: #fee2e2; color: #991b1b; border: 1px solid #fca5a5; }
  .otp-status-warn    { background: #fef3c7; color: #7c4f00; border: 1px solid #f59e0b; }

  .otp-digits-row {
    display: grid;
    grid-template-columns: repeat(6, 1fr);
    gap: 0.55rem;
    margin: 0.5rem 0 0.85rem;
  }
  .otp-digit-box {
    width: 100%;
    height: 50px;
    text-align: center;
    font-size: 1.35rem;
    font-weight: 700;
    color: var(--primary-dk);
    background: #ffffff;
    border: 1.5px solid var(--border);
    border-radius: 6px !important;
    outline: none;
    transition: border-color 0.15s, box-shadow 0.15s, background 0.15s;
    font-family: 'Inter', monospace, sans-serif;
  }
  .otp-digit-box:focus {
    border-color: var(--primary);
    box-shadow: 0 0 0 3px rgba(0, 121, 107, 0.16);
    background: #f8fcfb;
  }
  .otp-digit-box.filled {
    border-color: var(--primary);
    background: #f0f7f6;
  }
  .otp-digit-box.has-error {
    border-color: var(--danger);
    box-shadow: 0 0 0 3px rgba(229, 57, 53, 0.12);
  }
  .otp-meta-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 12px;
    color: var(--text-lt);
    margin-bottom: 1.15rem;
    gap: 0.5rem;
    flex-wrap: wrap;
  }
  .otp-countdown {
    font-weight: 600;
    color: var(--primary-dk);
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
  }
  .otp-countdown.expired { color: var(--danger); }
  .otp-verify-btn {
    width: 100%;
    padding: 0.72rem 1rem;
    background: var(--primary-dk);
    color: #fff;
    border: none;
    border-radius: 6px !important;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    transition: background 0.2s, opacity 0.2s;
  }
  .otp-verify-btn:hover:not(:disabled) { background: var(--primary); }
  .otp-verify-btn:disabled { opacity: 0.55; cursor: not-allowed; }

  .otp-actions-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 1.1rem;
    padding-top: 1rem;
    border-top: 1px solid #e0f2f1;
    border-radius: 0 !important;
    gap: 0.75rem;
    flex-wrap: wrap;
  }
  .otp-link-btn {
    background: none;
    border: none;
    padding: 0.25rem 0.4rem;
    font-size: 12.5px;
    font-weight: 600;
    color: var(--primary);
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    gap: 0.35rem;
  }
  .otp-link-btn:hover:not(:disabled) { color: var(--primary-dk); text-decoration: underline; }
  .otp-link-btn:disabled { color: var(--text-lt); cursor: not-allowed; text-decoration: none; }
  .otp-back-btn {
    color: var(--text-lt);
    font-weight: 600;
  }
  .otp-back-btn:hover { color: var(--danger); }
  .otp-card-footer {
    margin-top: 1.15rem;
    text-align: center;
    font-size: 11px;
    color: var(--text-lt);
  }
  @media (max-width: 420px) {
    .otp-card { padding: 1.5rem 1.15rem; }
    .otp-digits-row { gap: 0.4rem; }
    .otp-digit-box { height: 44px; font-size: 1.15rem; }
  }
</style>

<div class="page-wrapper" style="min-height: calc(100vh - 60px); padding-bottom: 2.5rem !important;">
  <div class="otp-shell">
    <div class="card otp-card">

      <div class="otp-brand-row">
        <img
          src="<?= APP_URL ?>/assets/images/brand-logo.png?v=<?= filemtime(__DIR__ . '/assets/images/brand-logo.png') ?>"
          alt="Calibration Management System"
          class="otp-brand-logo"
        >
        <div class="otp-icon-badge" aria-hidden="true">
          <i class="fas fa-shield-alt"></i>
        </div>
        <h2 class="otp-heading">Verify Your Identity</h2>
        <p class="otp-subtext">
          Enter the six-digit verification code sent to your registered email address:
        </p>
        <div class="otp-email-pill" id="otpMaskedEmail">
          <i class="fas fa-envelope"></i>
          <span><?= htmlspecialchars($maskedEmail) ?></span>
        </div>
      </div>

      <div
        id="otpStatusBanner"
        class="otp-status-banner otp-status-<?= htmlspecialchars($serverAlertType) ?>"
        role="alert"
        aria-live="polite"
      >
        <i class="fas <?= $serverAlertType === 'error' ? 'fa-exclamation-circle' : ($serverAlertType === 'success' ? 'fa-check-circle' : 'fa-info-circle') ?>"></i>
        <span id="otpStatusText"><?= htmlspecialchars($serverAlertMsg) ?></span>
      </div>

      <form id="otpVerifyForm" method="POST" action="<?= APP_URL ?>/verify_otp.php" novalidate>
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
        <input type="hidden" name="form_action" value="verify_otp">

        <label for="otpBox0" style="display:block; font-size:12px; font-weight:600; color:var(--text-mid); margin-bottom:0.35rem;">
          6-Digit Verification Code
        </label>

        <div class="otp-digits-row" id="otpDigitsGroup" role="group" aria-label="6-digit verification code">
          <?php for ($i = 0; $i < 6; $i++): ?>
            <input
              type="text"
              id="otpBox<?= $i ?>"
              name="otp_digits[]"
              class="otp-digit-box"
              inputmode="numeric"
              pattern="[0-9]"
              maxlength="1"
              <?= $i === 0 ? 'autocomplete="one-time-code" autofocus' : 'autocomplete="off"' ?>
              aria-label="Digit <?= $i + 1 ?> of 6"
              required
            >
          <?php endfor; ?>
        </div>

        <div class="otp-meta-row">
          <span class="otp-countdown <?= $expiresIn <= 0 ? 'expired' : '' ?>" id="otpExpiryCountdown">
            <i class="fas fa-hourglass-half"></i>
            <span id="otpExpiryLabel"><?= $expiresIn > 0 ? 'Code expires in ' . sprintf('%02d:%02d', intdiv($expiresIn, 60), $expiresIn % 60) : 'Code expired' ?></span>
          </span>
          <span id="otpAttemptsLabel">
            <?= $attemptsLeft ?> attempt(s) left
          </span>
        </div>

        <button type="submit" id="verifyOtpBtn" class="otp-verify-btn">
          <i class="fas fa-check-circle"></i>
          <span id="verifyBtnLabel">Verify &amp; Login</span>
        </button>
      </form>

      <div class="otp-actions-row">
        <form id="resendOtpForm" method="POST" action="<?= APP_URL ?>/verify_otp.php" style="margin:0;">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
          <input type="hidden" name="form_action" value="resend_otp">
          <button type="submit" id="resendOtpBtn" class="otp-link-btn" <?= $resendCooldown > 0 ? 'disabled' : '' ?>>
            <i class="fas fa-redo"></i>
            <span id="resendBtnLabel"><?= $resendCooldown > 0 ? "Resend OTP ({$resendCooldown}s)" : 'Resend OTP' ?></span>
          </button>
        </form>

        <form id="cancelOtpForm" method="POST" action="<?= APP_URL ?>/verify_otp.php" style="margin:0;">
          <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
          <input type="hidden" name="form_action" value="cancel_otp">
          <button type="submit" id="backToLoginBtn" class="otp-link-btn otp-back-btn">
            <i class="fas fa-arrow-left"></i>
            <span>Back to Login</span>
          </button>
        </form>
      </div>

      <div class="otp-card-footer">
        &copy; <?= date('Y') ?> Calibration Management System &bull; Secure Email Verification
      </div>
    </div>
  </div>
</div>

<script>
(function() {
  const boxes        = Array.from(document.querySelectorAll('.otp-digit-box'));
  const verifyForm   = document.getElementById('otpVerifyForm');
  const verifyBtn    = document.getElementById('verifyOtpBtn');
  const verifyLabel  = document.getElementById('verifyBtnLabel');
  const resendForm   = document.getElementById('resendOtpForm');
  const resendBtn    = document.getElementById('resendOtpBtn');
  const resendLabel  = document.getElementById('resendBtnLabel');
  const cancelForm   = document.getElementById('cancelOtpForm');
  const statusBanner = document.getElementById('otpStatusBanner');
  const statusText   = document.getElementById('otpStatusText');
  const expiryEl     = document.getElementById('otpExpiryCountdown');
  const expiryLabel  = document.getElementById('otpExpiryLabel');
  const attemptsEl   = document.getElementById('otpAttemptsLabel');

  let expiresIn      = <?= (int)$expiresIn ?>;
  let resendWait     = <?= (int)$resendCooldown ?>;
  let attemptsLeft   = <?= (int)$attemptsLeft ?>;
  let isChallengeBlocked = <?= $isBlocked ? 'true' : 'false' ?>;
  let isVerifying    = false;
  let isResending    = false;

  function setStatus(type, msg) {
    const iconMap = {
      info: 'fa-info-circle',
      success: 'fa-check-circle',
      error: 'fa-exclamation-circle',
      warn: 'fa-exclamation-triangle'
    };
    statusBanner.className = 'otp-status-banner otp-status-' + (type || 'info');
    const iconEl = statusBanner.querySelector('i');
    if (iconEl) iconEl.className = 'fas ' + (iconMap[type] || iconMap.info);
    statusText.textContent = msg;
  }

  function getCode() {
    return boxes.map(b => b.value).join('');
  }

  function clearBoxes(markError) {
    boxes.forEach(b => {
      b.value = '';
      b.classList.remove('filled');
      b.classList.toggle('has-error', Boolean(markError));
    });
    if (boxes[0]) boxes[0].focus();
  }

  function updateVerifyButtonState() {
    const ready = getCode().length === 6 && !isVerifying && !isChallengeBlocked && expiresIn > 0;
    verifyBtn.disabled = !ready;
  }

  function formatMMSS(sec) {
    const s = Math.max(0, sec);
    const m = Math.floor(s / 60);
    const r = s % 60;
    return String(m).padStart(2, '0') + ':' + String(r).padStart(2, '0');
  }

  function renderTimers() {
    if (expiresIn > 0) {
      expiryEl.classList.remove('expired');
      expiryLabel.textContent = 'Code expires in ' + formatMMSS(expiresIn);
    } else {
      expiryEl.classList.add('expired');
      expiryLabel.textContent = 'Code expired';
      isChallengeBlocked = true;
      setStatus('warn', 'Your verification code has expired. Click Resend OTP to receive a new code.');
    }

    if (resendWait > 0) {
      resendBtn.disabled = true;
      resendLabel.textContent = 'Resend OTP (' + resendWait + 's)';
    } else {
      resendBtn.disabled = isResending;
      resendLabel.textContent = 'Resend OTP';
    }

    attemptsEl.textContent = Math.max(0, attemptsLeft) + ' attempt(s) left';
    updateVerifyButtonState();
  }

  // Tick countdown timers once per second
  setInterval(() => {
    if (expiresIn > 0) expiresIn--;
    if (resendWait > 0) resendWait--;
    renderTimers();
  }, 1000);

  // Handle OTP input box UX
  boxes.forEach((box, idx) => {
    box.addEventListener('input', (e) => {
      boxes.forEach(b => b.classList.remove('has-error'));
      const digits = (box.value || '').replace(/\D/g, '');
      if (!digits) {
        box.value = '';
        box.classList.remove('filled');
        updateVerifyButtonState();
        return;
      }

      // Support OS autofill or multi-char paste into single box
      if (digits.length > 1) {
        for (let i = 0; i < digits.length && (idx + i) < boxes.length; i++) {
          boxes[idx + i].value = digits[i];
          boxes[idx + i].classList.add('filled');
        }
        const nextIdx = Math.min(boxes.length - 1, idx + digits.length);
        boxes[nextIdx].focus();
      } else {
        box.value = digits;
        box.classList.add('filled');
        if (idx < boxes.length - 1) {
          boxes[idx + 1].focus();
        }
      }
      updateVerifyButtonState();
    });

    box.addEventListener('keydown', (e) => {
      if (e.key === 'Backspace') {
        if (box.value === '' && idx > 0) {
          e.preventDefault();
          boxes[idx - 1].value = '';
          boxes[idx - 1].classList.remove('filled');
          boxes[idx - 1].focus();
          updateVerifyButtonState();
        } else {
          setTimeout(() => {
            box.classList.toggle('filled', box.value !== '');
            updateVerifyButtonState();
          }, 0);
        }
      } else if (e.key === 'ArrowLeft' && idx > 0) {
        e.preventDefault();
        boxes[idx - 1].focus();
      } else if (e.key === 'ArrowRight' && idx < boxes.length - 1) {
        e.preventDefault();
        boxes[idx + 1].focus();
      }
    });

    box.addEventListener('paste', (e) => {
      e.preventDefault();
      const text = (e.clipboardData || window.clipboardData).getData('text') || '';
      const digits = text.replace(/\D/g, '').slice(0, 6);
      if (!digits) return;
      boxes.forEach((b, i) => {
        b.classList.remove('has-error');
        if (i < digits.length) {
          b.value = digits[i];
          b.classList.add('filled');
        } else {
          b.value = '';
          b.classList.remove('filled');
        }
      });
      const focusIdx = Math.min(boxes.length - 1, digits.length);
      boxes[focusIdx].focus();
      updateVerifyButtonState();
    });

    box.addEventListener('focus', () => box.select());
  });

  verifyForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (isVerifying) return;

    const code = getCode();
    if (!/^\d{6}$/.test(code)) {
      setStatus('error', 'Please enter all 6 digits of your verification code.');
      boxes.forEach(b => { if (!b.value) b.classList.add('has-error'); });
      return;
    }

    isVerifying = true;
    verifyLabel.textContent = 'Verifying…';
    updateVerifyButtonState();
    setStatus('info', 'Verifying your code…');
    Loader.show('Verifying code…');

    try {
      const res = await fetch(SHREEJI_CONFIG.apiBase + '/auth.php?action=verify_otp', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SHREEJI_CONFIG.csrfToken },
        body: JSON.stringify({ otp: code, csrf_token: SHREEJI_CONFIG.csrfToken })
      });
      const rawText = await res.text();
      const data = JSON.parse(rawText);

      if (data.success) {
        setStatus('success', 'Verification successful! Redirecting to your dashboard…');
        Loader.success('Verified! Welcome back ✨', 1200);
        setTimeout(() => {
          window.location.href = data.redirect || (SHREEJI_CONFIG.appUrl + '/dashboard.php');
        }, 700);
        return;
      }

      Loader.hide();
      isVerifying = false;
      verifyLabel.textContent = 'Verify & Login';

      if (typeof data.attempts_remaining === 'number') {
        attemptsLeft = data.attempts_remaining;
      }

      if (data.code === 'SESSION_EXPIRED' || data.code === 'INVALID_CHALLENGE') {
        setStatus('warn', data.message || 'Session expired. Redirecting to login…');
        setTimeout(() => {
          window.location.href = data.redirect || (SHREEJI_CONFIG.appUrl + '/login.php');
        }, 1200);
        return;
      }

      if (data.code === 'MAX_ATTEMPTS' || data.code === 'EXPIRED' || data.code === 'ALREADY_USED' || data.code === 'INVALIDATED') {
        isChallengeBlocked = true;
        clearBoxes(true);
      } else {
        clearBoxes(true);
      }

      setStatus('error', data.message || 'Verification failed.');
      renderTimers();
    } catch (err) {
      Loader.hide();
      isVerifying = false;
      verifyLabel.textContent = 'Verify & Login';
      setStatus('error', 'Network error while verifying. Please try again.');
      updateVerifyButtonState();
    }
  });

  resendForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    if (isResending || resendWait > 0) return;

    isResending = true;
    resendBtn.disabled = true;
    resendLabel.textContent = 'Sending…';
    Loader.show('Sending a new verification code…');

    try {
      const res = await fetch(SHREEJI_CONFIG.apiBase + '/auth.php?action=resend_otp', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SHREEJI_CONFIG.csrfToken },
        body: JSON.stringify({ csrf_token: SHREEJI_CONFIG.csrfToken })
      });
      const rawText = await res.text();
      const data = JSON.parse(rawText);
      Loader.hide();
      isResending = false;

      if (data.success) {
        expiresIn = Number(data.expires_in || 300);
        resendWait = Number(data.resend_cooldown || 60);
        attemptsLeft = Number(data.attempts_remaining || 5);
        isChallengeBlocked = false;
        clearBoxes(false);
        setStatus('success', data.message || 'A new verification code has been sent to your email.');
        Toast.success('New OTP sent!');
        renderTimers();
        return;
      }

      if (data.code === 'SESSION_EXPIRED') {
        setStatus('warn', data.message || 'Session expired. Redirecting to login…');
        setTimeout(() => {
          window.location.href = data.redirect || (SHREEJI_CONFIG.appUrl + '/login.php');
        }, 1200);
        return;
      }

      if (typeof data.retry_after === 'number' && data.retry_after > 0) {
        resendWait = data.retry_after;
      }
      setStatus('error', data.message || 'Unable to resend verification code.');
      renderTimers();
    } catch (err) {
      Loader.hide();
      isResending = false;
      setStatus('error', 'Network error while resending code.');
      renderTimers();
    }
  });

  cancelForm.addEventListener('submit', async (e) => {
    e.preventDefault();
    try {
      const res = await fetch(SHREEJI_CONFIG.apiBase + '/auth.php?action=cancel_otp', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SHREEJI_CONFIG.csrfToken },
        body: JSON.stringify({ csrf_token: SHREEJI_CONFIG.csrfToken })
      });
      const rawText = await res.text();
      const data = JSON.parse(rawText);
      window.location.href = (data && data.redirect) ? data.redirect : (SHREEJI_CONFIG.appUrl + '/login.php');
    } catch (err) {
      window.location.href = SHREEJI_CONFIG.appUrl + '/login.php';
    }
  });

  renderTimers();
  if (boxes[0]) boxes[0].focus();
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

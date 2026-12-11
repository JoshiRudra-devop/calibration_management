<?php
require_once __DIR__ . '/includes/config.php';

// Redirect already-authenticated users to their role dashboard
if (isFullyAuthenticated()) {
    $dest = (($_SESSION['user']['role'] ?? '') === 'admin') ? '/admin.php' : '/dashboard.php';
    header('Location: ' . APP_URL . $dest);
    exit;
}

// Resume pending OTP challenge if still valid
if (hasPendingOtpSession()) {
    header('Location: ' . APP_URL . '/verify_otp.php');
    exit;
}

$expiredNotice = '';
if (!empty($_SESSION['otp_session_expired'])) {
    unset($_SESSION['otp_session_expired']);
    $expiredNotice = 'Your verification session expired. Please sign in again to receive a new code.';
}

$initialMode = (($_GET['mode'] ?? '') === 'otp') ? 'otp' : 'password';

$pageTitle  = 'Login';
$activePage = 'login';
include __DIR__ . '/includes/header.php';
?>

<style>
  .auth-toggle-divider {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    margin: 1.25rem 0 0.9rem;
    color: var(--text-lt);
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.06em;
  }
  .auth-toggle-divider::before,
  .auth-toggle-divider::after {
    content: '';
    flex: 1;
    height: 1px;
    background: #e0f2f1;
    border-radius: 0 !important;
  }
  .auth-mode-switch-btn {
    width: 100%;
    padding: 0.68rem 0.9rem;
    background: var(--accent-lt);
    color: var(--primary-dk);
    border: 1.5px solid var(--border);
    border-radius: 6px !important;
    font-weight: 600;
    font-size: 12.5px;
    cursor: pointer;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 0.5rem;
    text-decoration: none;
    transition: background 0.18s, border-color 0.18s;
  }
  .auth-mode-switch-btn:hover {
    background: #ccebe8;
    border-color: var(--primary);
    color: var(--primary-dk);
  }
</style>

<div class="page-wrapper" style="min-height: calc(100vh - 60px); padding-bottom: 2.5rem !important;">
  <div style="max-width: 420px; margin: 3.5rem auto; padding: 0 1rem;">
    
    <div class="card" style="padding: 2rem; border-radius: var(--radius-lg); box-shadow: 0 4px 20px -2px rgba(0, 121, 107, 0.08); border: 1.5px solid var(--border); background: white; cursor: default;">
      <div style="text-align: center; margin-bottom: 1.25rem;">
        <img
          src="<?= APP_URL ?>/assets/images/brand-logo.png?v=<?= filemtime(__DIR__ . '/assets/images/brand-logo.png') ?>"
          alt="Calibration Management System"
          style="width: 56px; height: 56px; object-fit: cover; margin: 0 auto 0.75rem; border: 2px solid var(--border); border-radius: 50% !important; background: #fff;"
        >
        <h2 style="text-align: center; margin-bottom: 0.25rem; color: var(--primary); font-size: 1.35rem; font-weight: 700;">Staff Login</h2>
        <p id="loginSubtitle" style="font-size: 12px; color: var(--text-lt); margin: 0;">
          <?= $initialMode === 'otp'
              ? 'Enter your registered phone number to receive a 6-digit email OTP'
              : 'Sign in with your registered phone number and password' ?>
        </p>
      </div>

      <?php if ($expiredNotice !== ''): ?>
        <div class="alert alert-warn" role="alert" style="font-size: 12.5px; margin-bottom: 1rem;">
          <i class="fas fa-clock"></i> <?= htmlspecialchars($expiredNotice) ?>
        </div>
      <?php endif; ?>

      <div id="loginAlert" role="alert" style="display: none; font-size: 12.5px; margin-bottom: 1rem;"></div>
      
      <form id="loginForm" method="POST" action="<?= APP_URL ?>/api/auth.php?action=<?= $initialMode === 'otp' ? 'request_login_otp' : 'login' ?>">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">

        <div class="form-group" style="margin-bottom: 1rem;">
          <label for="phone" style="display: block; margin-bottom: 0.45rem; font-weight: 600; font-size: 12px; color: var(--text-mid);">Phone Number</label>
          <input 
            type="tel" 
            id="phone" 
            name="phone" 
            placeholder="e.g., 9999999999"
            pattern="[0-9]{10}"
            inputmode="numeric"
            autocomplete="username"
            required
            style="width: 100%; padding: 0.65rem 0.8rem; border: 1.5px solid var(--border); border-radius: 6px; font-size: 13px; color: var(--text); background: white;"
          >
        </div>
 
        <div class="form-group" id="passwordGroup" style="margin-bottom: 1.4rem; <?= $initialMode === 'otp' ? 'display: none;' : '' ?>">
          <label for="password" style="display: block; margin-bottom: 0.45rem; font-weight: 600; font-size: 12px; color: var(--text-mid);">Password</label>
          <input 
            type="password" 
            id="password" 
            name="password" 
            placeholder="Enter password"
            autocomplete="current-password"
            <?= $initialMode === 'otp' ? '' : 'required' ?>
            style="width: 100%; padding: 0.65rem 0.8rem; border: 1.5px solid var(--border); border-radius: 6px; font-size: 13px; color: var(--text); background: white;"
          >
        </div>

        <div id="otpModeHint" style="margin-bottom: 1.25rem; padding: 0.65rem 0.8rem; background: #f0f7f6; border: 1px solid var(--border); border-radius: 6px; font-size: 12px; color: var(--text-mid); <?= $initialMode === 'otp' ? '' : 'display: none;' ?>">
          <i class="fas fa-envelope" style="color: var(--primary);"></i>
          We will send a one-time 6-digit code to your verified account email.
        </div>
 
        <button 
          type="submit"
          id="loginSubmitBtn"
          style="width: 100%; padding: 0.72rem 0.9rem; background: var(--primary-dk); color: white; border: none; border-radius: 6px; font-weight: 600; cursor: pointer; font-size: 13px; transition: background 0.2s; display: inline-flex; align-items: center; justify-content: center; gap: 0.5rem;"
        >
          <i class="fas <?= $initialMode === 'otp' ? 'fa-paper-plane' : 'fa-sign-in-alt' ?>" id="loginSubmitIcon"></i>
          <span id="loginSubmitLabel"><?= $initialMode === 'otp' ? 'Send Verification OTP' : 'Sign in with Password' ?></span>
        </button>
      </form>

      <div class="auth-toggle-divider"><span>or</span></div>

      <button type="button" id="toggleLoginModeBtn" class="auth-mode-switch-btn">
        <i class="fas <?= $initialMode === 'otp' ? 'fa-key' : 'fa-envelope-open-text' ?>" id="toggleModeIcon"></i>
        <span id="toggleModeLabel"><?= $initialMode === 'otp' ? 'Sign in with Password' : 'Sign in with OTP' ?></span>
      </button>

      <div style="margin-top: 1.25rem; padding-top: 1rem; border-top: 1px solid #e0f2f1; border-radius: 0 !important; text-align: center; font-size: 11.5px; color: var(--text-lt);">
        <i class="fas fa-shield-alt" style="color: var(--primary);"></i>
        Session stays signed in until you manually log out
      </div>
    </div>

  </div>
</div>

<script>
(function() {
  const form            = document.getElementById('loginForm');
  const submitBtn       = document.getElementById('loginSubmitBtn');
  const submitIcon      = document.getElementById('loginSubmitIcon');
  const submitLabel     = document.getElementById('loginSubmitLabel');
  const toggleBtn       = document.getElementById('toggleLoginModeBtn');
  const toggleIcon      = document.getElementById('toggleModeIcon');
  const toggleLabel     = document.getElementById('toggleModeLabel');
  const passwordGroup   = document.getElementById('passwordGroup');
  const passwordInput   = document.getElementById('password');
  const otpModeHint     = document.getElementById('otpModeHint');
  const subtitleEl      = document.getElementById('loginSubtitle');
  const alertBox        = document.getElementById('loginAlert');

  let authMode   = <?= json_encode($initialMode) ?>;
  let submitting = false;

  function showInlineAlert(msg, type) {
    if (!alertBox) return;
    alertBox.className = 'alert ' + (type === 'success' ? 'alert-success' : 'alert-error');
    alertBox.innerHTML = '<i class="fas ' + (type === 'success' ? 'fa-check-circle' : 'fa-exclamation-circle') + '"></i> ' +
      String(msg).replace(/[&<>"']/g, c => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#39;'}[c]));
    alertBox.style.display = 'block';
  }

  function applyMode(mode) {
    authMode = mode === 'otp' ? 'otp' : 'password';
    if (alertBox) alertBox.style.display = 'none';

    if (authMode === 'otp') {
      passwordGroup.style.display = 'none';
      passwordInput.required = false;
      otpModeHint.style.display = 'block';
      subtitleEl.textContent = 'Enter your registered phone number to receive a 6-digit email OTP';
      submitIcon.className = 'fas fa-paper-plane';
      submitLabel.textContent = 'Send Verification OTP';
      toggleIcon.className = 'fas fa-key';
      toggleLabel.textContent = 'Sign in with Password';
      form.action = SHREEJI_CONFIG.apiBase + '/auth.php?action=request_login_otp';
    } else {
      passwordGroup.style.display = 'block';
      passwordInput.required = true;
      otpModeHint.style.display = 'none';
      subtitleEl.textContent = 'Sign in with your registered phone number and password';
      submitIcon.className = 'fas fa-sign-in-alt';
      submitLabel.textContent = 'Sign in with Password';
      toggleIcon.className = 'fas fa-envelope-open-text';
      toggleLabel.textContent = 'Sign in with OTP';
      form.action = SHREEJI_CONFIG.apiBase + '/auth.php?action=login';
    }
  }

  toggleBtn.addEventListener('click', function() {
    if (submitting) return;
    applyMode(authMode === 'password' ? 'otp' : 'password');
    document.getElementById('phone').focus();
  });

  form.addEventListener('submit', async function(e) {
    e.preventDefault();
    if (submitting) return;

    const phone = document.getElementById('phone').value.trim();
    const password = passwordInput.value;

    submitting = true;
    submitBtn.disabled = true;
    submitBtn.style.opacity = '0.7';
    if (alertBox) alertBox.style.display = 'none';
    Loader.show(authMode === 'otp' ? 'Sending verification OTP…' : 'Logging in…');

    try {
      let tz = '';
      try { tz = Intl.DateTimeFormat().resolvedOptions().timeZone || ''; } catch (err) {}

      const endpoint = authMode === 'otp'
        ? '/auth.php?action=request_login_otp'
        : '/auth.php?action=login';

      const payload = authMode === 'otp'
        ? { phone, timezone: tz, csrf_token: SHREEJI_CONFIG.csrfToken }
        : { phone, password, timezone: tz, csrf_token: SHREEJI_CONFIG.csrfToken };

      const response = await fetch(SHREEJI_CONFIG.apiBase + endpoint, {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'X-CSRF-Token': SHREEJI_CONFIG.csrfToken },
        body: JSON.stringify(payload)
      });

      const rawText = await response.text();
      let data;
      try {
        data = JSON.parse(rawText);
      } catch (parseErr) {
        throw new Error('Server returned an unexpected response (HTTP ' + response.status + ').');
      }

      if (data.success && data.otp_required) {
        const msg = 'Verification code sent to ' + (data.masked_email || 'your registered email') + '!';
        Loader.success(msg, 1200);
        showInlineAlert(msg, 'success');
        setTimeout(() => {
          window.location.href = data.redirect || (SHREEJI_CONFIG.appUrl + '/verify_otp.php');
        }, 700);
      } else if (data.success) {
        Loader.success('Login successful! ✨', 1000);
        const dest = (data.user && data.user.role === 'admin') ? '/admin.php' : '/dashboard.php';
        setTimeout(() => {
          window.location.href = data.redirect || (SHREEJI_CONFIG.appUrl + dest);
        }, 650);
      } else {
        Loader.hide();
        showInlineAlert(data.message || 'Login failed', 'error');
        submitting = false;
        submitBtn.disabled = false;
        submitBtn.style.opacity = '1';
      }
    } catch (error) {
      Loader.hide();
      showInlineAlert('Network error: ' + error.message, 'error');
      submitting = false;
      submitBtn.disabled = false;
      submitBtn.style.opacity = '1';
    }
  });
})();
</script>

<?php include __DIR__ . '/includes/footer.php'; ?>

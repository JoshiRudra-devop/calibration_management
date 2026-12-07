<?php
require_once __DIR__ . '/includes/config.php';
require_once __DIR__ . '/includes/audit.php';
requireRole('admin');
$pdo = getDB();

$message = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verifyCsrf();
    $newPhone = preg_replace('/\D+/', '', (string)($_POST['phone'] ?? ''));
    $newPass  = (string)($_POST['password'] ?? '');

    if (preg_match('/^[0-9]{10}$/', $newPhone) && strlen($newPass) >= 8 && preg_match('/[0-9]/', $newPass)) {
        $hash = password_hash($newPass, PASSWORD_BCRYPT, ['cost' => 12]);
        
        try {
            $stmt = $pdo->prepare("UPDATE users SET phone = ?, password_hash = ? WHERE id = ?");
            $stmt->execute([$newPhone, $hash, (int)$_SESSION['user_id']]);
            logAudit((int)$_SESSION['user_id'], 'ADMIN_CREDENTIALS_CHANGE', 'users', (int)$_SESSION['user_id'], ['phone' => $newPhone], 'Admin updated credentials via change_credentials.php', $pdo);
            $message = "<div style='color:green;'>Success! Your login credentials have been updated.</div>";
        } catch (Exception $e) {
            $message = "<div style='color:red;'>Error updating database: " . htmlspecialchars($e->getMessage()) . "</div>";
        }
    } else {
        $message = "<div style='color:red;'>Please enter a valid 10-digit phone number and password (min 8 chars + 1 number).</div>";
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Change Admin Credentials</title>
    <style>
        body { font-family: sans-serif; max-width: 400px; margin: 50px auto; padding: 20px; border: 1px solid #ccc; border-radius: 8px; }
        input { display: block; width: 100%; margin-bottom: 15px; padding: 10px; box-sizing: border-box; }
        button { padding: 10px 20px; background: #004d40; color: white; border: none; border-radius: 4px; cursor: pointer; }
    </style>
</head>
<body>
    <h2>Change Admin Login</h2>
    <?= $message ?>
    <form method="POST">
        <input type="hidden" name="csrf_token" value="<?= htmlspecialchars(csrfToken()) ?>">
        <label>New Login ID (10-digit Phone):</label>
        <input type="text" name="phone" pattern="[0-9]{10}" maxlength="10" required placeholder="Enter new 10-digit phone">
        
        <label>New Password (min 8 chars + 1 number):</label>
        <input type="password" name="password" minlength="8" required placeholder="Enter new password">
        
        <button type="submit">Update Credentials</button>
    </form>
</body>
</html>

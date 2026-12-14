<?php
ini_set('display_errors', '0');

// ============================================================
//  API: Admin Control Center (Role: admin)
//  GET/POST /api/admin.php?action=...
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/company_service.php';

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: ' . APP_URL);
header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
header('Access-Control-Allow-Credentials: true');
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }

requireRole('admin');

$db = getDB();
ensureAdminSchema($db);

$action  = $_GET['action'] ?? 'overview';
$adminId = (int)$_SESSION['user_id'];

$body = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true) ?? $_POST;
    verifyCsrf($body['csrf_token'] ?? null);
}

// ── 1. OVERVIEW ─────────────────────────────────────────────
if ($action === 'overview') {
    $stats = $db->query("
        SELECT
            (SELECT COUNT(*) FROM users) AS total_users,
            (SELECT COUNT(*) FROM users WHERE active = 1) AS active_users,
            (SELECT COUNT(*) FROM certificates) AS total_certs,
            (SELECT COUNT(*) FROM certificates WHERE next_due_date < CURDATE()) AS overdue_certs,
            (SELECT COUNT(*) FROM certificate_versions) AS total_versions,
            (SELECT COUNT(*) FROM certificate_versions WHERE event_type = 'before_delete') AS deleted_versions,
            (SELECT COUNT(*) FROM certificate_versions WHERE event_type = 'before_update') AS modified_versions,
            (SELECT COUNT(*) FROM parties WHERE is_merged = 0) AS total_parties,
            (SELECT COUNT(*) FROM audit_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS audit_24h,
            (SELECT COUNT(*) FROM audit_logs WHERE action = 'LOGIN_SUCCESS' AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS logins_24h,
            (SELECT COUNT(DISTINCT ip_address) FROM audit_logs WHERE created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)) AS unique_ips_24h
    ")->fetch(PDO::FETCH_ASSOC);

    $companyStats = getAdminCompanyStats($db);
    unset($companyStats['flagged_company_ids']);

    $recentLogins = $db->query("
        SELECT id, user_id, user_label, ip_address, device_info, location_ref, action, summary, created_at
        FROM audit_logs
        WHERE action IN ('LOGIN_SUCCESS', 'LOGIN_FAILED', 'LOGIN_BLOCKED', 'LOGOUT')
        ORDER BY id DESC
        LIMIT 20
    ")->fetchAll();

    $recentLogs = $db->query("
        SELECT id, user_id, user_label, ip_address, device_info, location_ref, action, entity_type, entity_id, summary, created_at
        FROM audit_logs
        ORDER BY id DESC
        LIMIT 20
    ")->fetchAll();

    jsonResponse(true, 'ok', [
        'stats'         => $stats,
        'company_stats' => $companyStats,
        'recent_logins' => $recentLogins,
        'recent_logs'   => $recentLogs,
    ]);
}

// ── 2. ACTIVITY AUDIT LOGS (filters + CSV export) ───────────
if ($action === 'audit_logs') {
    $where  = [];
    $params = [];

    $userId = trim((string)($_GET['user_id'] ?? ''));
    $ip     = trim((string)($_GET['ip'] ?? ''));
    $act    = trim((string)($_GET['action_filter'] ?? ''));
    $entity = trim((string)($_GET['entity_type'] ?? ''));
    $from   = trim((string)($_GET['date_from'] ?? ''));
    $to     = trim((string)($_GET['date_to'] ?? ''));
    $q      = trim((string)($_GET['q'] ?? ''));

    if ($userId !== '' && ctype_digit($userId)) {
        $where[]  = "user_id = ?";
        $params[] = (int)$userId;
    }
    if ($ip !== '') {
        $where[]  = "ip_address LIKE ?";
        $params[] = '%' . $ip . '%';
    }
    if ($act !== '') {
        $where[]  = "action = ?";
        $params[] = $act;
    }
    if ($entity !== '') {
        $where[]  = "entity_type = ?";
        $params[] = $entity;
    }
    if ($from !== '') {
        $where[]  = "created_at >= ?";
        $params[] = $from . ' 00:00:00';
    }
    if ($to !== '') {
        $where[]  = "created_at <= ?";
        $params[] = $to . ' 23:59:59';
    }
    if ($q !== '') {
        $where[]  = "(summary LIKE ? OR user_label LIKE ? OR ip_address LIKE ? OR device_info LIKE ? OR location_ref LIKE ? OR entity_id LIKE ? OR details LIKE ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like, $like, $like, $like);
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    if (($_GET['export'] ?? '') === 'csv') {
        $stmt = $db->prepare("SELECT id, created_at, user_id, user_label, ip_address, device_info, location_ref, action, entity_type, entity_id, summary FROM audit_logs {$whereSql} ORDER BY id DESC LIMIT 5000");
        $stmt->execute($params);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="activity_logs_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Timestamp', 'User ID', 'User', 'IP Address', 'Device', 'Reference Location', 'Action', 'Entity', 'Entity ID', 'Summary']);
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            fputcsv($out, $row);
        }
        fclose($out);
        exit;
    }

    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = max(10, min(100, (int)($_GET['limit'] ?? 40)));
    $offset = ($page - 1) * $limit;

    $cntStmt = $db->prepare("SELECT COUNT(*) FROM audit_logs {$whereSql}");
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $stmt = $db->prepare("SELECT * FROM audit_logs {$whereSql} ORDER BY id DESC LIMIT {$limit} OFFSET {$offset}");
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    $actionsList  = $db->query("SELECT DISTINCT action FROM audit_logs ORDER BY action ASC")->fetchAll(PDO::FETCH_COLUMN);
    $entitiesList = $db->query("SELECT DISTINCT entity_type FROM audit_logs WHERE entity_type IS NOT NULL ORDER BY entity_type ASC")->fetchAll(PDO::FETCH_COLUMN);

    jsonResponse(true, 'ok', [
        'logs'         => $rows,
        'total'        => $total,
        'page'         => $page,
        'limit'        => $limit,
        'actions'      => $actionsList,
        'entity_types' => $entitiesList,
    ]);
}

// ── 3. CERTIFICATE VERSIONS & ROLLBACK ──────────────────────
if ($action === 'versions') {
    $q      = trim((string)($_GET['q'] ?? ''));
    $event  = trim((string)($_GET['event_type'] ?? ''));
    $certId = (int)($_GET['certificate_id'] ?? 0);
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = 25;
    $offset = ($page - 1) * $limit;

    $where  = [];
    $params = [];
    if ($certId > 0) {
        $where[]  = "cv.certificate_id = ?";
        $params[] = $certId;
    }
    if (in_array($event, ['before_update', 'before_delete', 'before_rollback'], true)) {
        $where[]  = "cv.event_type = ?";
        $params[] = $event;
    }
    if ($q !== '') {
        $where[] = "(cv.cert_number LIKE ? OR cv.party_name LIKE ? OR cv.instrument_label LIKE ? OR cv.changed_by_label LIKE ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $cntStmt = $db->prepare("SELECT COUNT(*) FROM certificate_versions cv {$whereSql}");
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $sql = "
        SELECT cv.id, cv.certificate_id, cv.cert_number, cv.party_name, cv.instrument_label,
               cv.event_type, cv.changed_by, cv.changed_by_label, cv.ip_address,
               cv.device_info, cv.location_ref, cv.created_at, cv.snapshot_json,
               (SELECT COUNT(*) FROM certificates c WHERE c.id = cv.certificate_id) AS exists_by_id,
               (SELECT COUNT(*) FROM certificates c2 WHERE c2.cert_number = cv.cert_number) AS exists_by_no
        FROM certificate_versions cv
        {$whereSql}
        ORDER BY cv.id DESC
        LIMIT {$limit} OFFSET {$offset}
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    jsonResponse(true, 'ok', [
        'versions' => $rows,
        'total'    => $total,
        'page'     => $page,
        'limit'    => $limit,
    ]);
}

if ($action === 'rollback_version' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $versionId = (int)($body['version_id'] ?? 0);
    if ($versionId <= 0) {
        jsonResponse(false, 'Invalid version ID.');
    }

    $vStmt = $db->prepare("SELECT * FROM certificate_versions WHERE id = ? LIMIT 1");
    $vStmt->execute([$versionId]);
    $ver = $vStmt->fetch(PDO::FETCH_ASSOC);
    if (!$ver) {
        jsonResponse(false, 'Version snapshot not found.');
    }

    $snap = json_decode((string)$ver['snapshot_json'], true);
    if (!is_array($snap) || empty($snap['certificate'])) {
        jsonResponse(false, 'Corrupted snapshot JSON.');
    }

    $c    = $snap['certificate'];
    $ctm  = is_array($snap['ctm_readings'] ?? null) ? $snap['ctm_readings'] : [];
    $cube = is_array($snap['cube_serials'] ?? null) ? $snap['cube_serials'] : [];
    $now  = date('Y-m-d H:i:s');

    try {
        $db->beginTransaction();

        // Validate foreign keys so restore never fails if party or creator was deleted
        $partyId = !empty($c['party_id']) ? (int)$c['party_id'] : null;
        if ($partyId !== null) {
            $pCheck = $db->prepare("SELECT id FROM parties WHERE id = ? LIMIT 1");
            $pCheck->execute([$partyId]);
            if (!$pCheck->fetch()) {
                $partyId = null;
            }
        }
        $createdBy = !empty($c['created_by']) ? (int)$c['created_by'] : null;
        if ($createdBy !== null) {
            $uCheck = $db->prepare("SELECT id FROM users WHERE id = ? LIMIT 1");
            $uCheck->execute([$createdBy]);
            if (!$uCheck->fetch()) {
                $createdBy = null;
            }
        }

        // Check if certificate currently exists by ID or cert_number
        $exStmt = $db->prepare("SELECT id FROM certificates WHERE id = ? LIMIT 1");
        $exStmt->execute([(int)$c['id']]);
        $existing = $exStmt->fetch(PDO::FETCH_ASSOC);
        if (!$existing && !empty($c['cert_number'])) {
            $exStmt2 = $db->prepare("SELECT id FROM certificates WHERE cert_number = ? LIMIT 1");
            $exStmt2->execute([$c['cert_number']]);
            $existing = $exStmt2->fetch(PDO::FETCH_ASSOC);
        }

        $restoredMode = 'restored';
        if ($existing) {
            $targetId = (int)$existing['id'];
            $restoredMode = 'rolled_back';
            // Save current state before overwriting with rollback
            saveCertificateVersion($db, $targetId, 'before_rollback', $adminId);

            $db->prepare("
                UPDATE certificates SET
                  instrument_type_id = ?, party_id = ?, party_name = ?, site_location = ?,
                  calibration_date = ?, next_due_date = ?, make = ?, model_no = ?, serial_no = ?,
                  capacity = ?, size_val = ?, quantity = ?, operated_type = ?, ring_type = ?,
                  pdf_public_id = ?, pdf_url = ?, form_data = ?,
                  created_at = COALESCE(?, created_at), updated_at = ?
                WHERE id = ?
            ")->execute([
                (int)$c['instrument_type_id'],
                $partyId,
                $c['party_name'],
                $c['site_location'] ?? '',
                $c['calibration_date'],
                $c['next_due_date'],
                $c['make'] ?? '',
                $c['model_no'] ?? '',
                $c['serial_no'] ?? '',
                $c['capacity'] ?? '',
                $c['size_val'] ?? '',
                (int)($c['quantity'] ?? 0),
                $c['operated_type'] ?? '',
                $c['ring_type'] ?? '',
                $c['pdf_public_id'] ?? null,
                $c['pdf_url'] ?? null,
                $c['form_data'] ?? null,
                $c['created_at'] ?? $now,
                $now,
                $targetId,
            ]);

            $db->prepare("DELETE FROM ctm_readings WHERE certificate_id = ?")->execute([$targetId]);
            $db->prepare("DELETE FROM cube_serials WHERE certificate_id = ?")->execute([$targetId]);
        } else {
            // Deleted certificate: restore with original ID if unused
            $origId = (int)$c['id'];
            $db->prepare("
                INSERT INTO certificates
                  (id, cert_number, instrument_type_id, party_id, party_name, site_location,
                   calibration_date, next_due_date, make, model_no, serial_no,
                   capacity, size_val, quantity, operated_type, ring_type,
                   pdf_public_id, pdf_url, created_by, form_data, created_at, updated_at)
                VALUES (?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?, ?,?)
            ")->execute([
                $origId,
                $c['cert_number'],
                (int)$c['instrument_type_id'],
                $partyId,
                $c['party_name'],
                $c['site_location'] ?? '',
                $c['calibration_date'],
                $c['next_due_date'],
                $c['make'] ?? '',
                $c['model_no'] ?? '',
                $c['serial_no'] ?? '',
                $c['capacity'] ?? '',
                $c['size_val'] ?? '',
                (int)($c['quantity'] ?? 0),
                $c['operated_type'] ?? '',
                $c['ring_type'] ?? '',
                $c['pdf_public_id'] ?? null,
                $c['pdf_url'] ?? null,
                $createdBy,
                $c['form_data'] ?? null,
                $c['created_at'] ?? $now,
                $now,
            ]);
            $targetId = $origId;
        }

        if (!empty($ctm)) {
            $insCtm = $db->prepare("INSERT INTO ctm_readings (certificate_id, ring_type, load_kn, deflection, reading_set1, reading_set2, reading_set3, average_kn) VALUES (?,?,?,?,?,?,?,?)");
            foreach ($ctm as $r) {
                $insCtm->execute([
                    $targetId,
                    $r['ring_type'] ?? '',
                    (int)($r['load_kn'] ?? 0),
                    (float)($r['deflection'] ?? 0),
                    (float)($r['reading_set1'] ?? 0),
                    (float)($r['reading_set2'] ?? 0),
                    (float)($r['reading_set3'] ?? 0),
                    (float)($r['average_kn'] ?? 0),
                ]);
            }
        }

        if (!empty($cube)) {
            $insCube = $db->prepare("INSERT INTO cube_serials (certificate_id, sr_no, serial_no) VALUES (?,?,?)");
            foreach ($cube as $cb) {
                $insCube->execute([$targetId, (int)($cb['sr_no'] ?? 0), $cb['serial_no'] ?? '']);
            }
        }

        $db->commit();

        $auditAction = $restoredMode === 'rolled_back' ? 'CERT_ROLLBACK' : 'CERT_RESTORE';
        logAudit(
            $adminId,
            $auditAction,
            'certificates',
            $targetId,
            ['version_id' => $versionId, 'cert_number' => $c['cert_number'], 'from_event' => $ver['event_type']],
            "Admin {$restoredMode} certificate {$c['cert_number']} (#{$targetId}) from version #{$versionId}",
            $db
        );

        jsonResponse(true, "Certificate {$c['cert_number']} successfully " . ($restoredMode === 'rolled_back' ? 'rolled back' : 'restored') . '.', [
            'certificate_id' => $targetId,
            'cert_number'    => $c['cert_number'],
            'mode'           => $restoredMode,
        ]);
    } catch (Throwable $e) {
        if ($db->inTransaction()) {
            $db->rollBack();
        }
        error_log('rollback_version failed: ' . $e->getMessage());
        jsonResponse(false, 'Rollback failed: ' . $e->getMessage(), [], 500);
    }
}

// ── 4. CERTIFICATES MANAGEMENT (with Timestamps) ────────────
if ($action === 'certificates') {
    $q      = trim((string)($_GET['q'] ?? ''));
    $typeId = (int)($_GET['type_id'] ?? 0);
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = 25;
    $offset = ($page - 1) * $limit;

    $where  = [];
    $params = [];
    if ($q !== '') {
        $where[] = "(c.cert_number LIKE ? OR c.party_name LIKE ? OR c.site_location LIKE ? OR c.serial_no LIKE ?)";
        $like = '%' . $q . '%';
        array_push($params, $like, $like, $like, $like);
    }
    if ($typeId > 0) {
        $where[]  = "c.instrument_type_id = ?";
        $params[] = $typeId;
    }
    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $cntStmt = $db->prepare("SELECT COUNT(*) FROM certificates c {$whereSql}");
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $sql = "
        SELECT c.id, c.cert_number, c.party_name, c.site_location, c.calibration_date,
               c.next_due_date, c.pdf_url, c.created_by, c.created_at, c.updated_at,
               it.label AS instrument_label, it.slug AS instrument_slug,
               u.name AS creator_name,
               (SELECT COUNT(*) FROM certificate_versions cv WHERE cv.certificate_id = c.id) AS version_count
        FROM certificates c
        JOIN instrument_types it ON it.id = c.instrument_type_id
        LEFT JOIN users u ON u.id = c.created_by
        {$whereSql}
        ORDER BY COALESCE(c.updated_at, c.created_at) DESC
        LIMIT {$limit} OFFSET {$offset}
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);

    $types = $db->query("SELECT id, label FROM instrument_types ORDER BY label ASC")->fetchAll();
    jsonResponse(true, 'ok', [
        'certificates' => $stmt->fetchAll(),
        'total'        => $total,
        'page'         => $page,
        'limit'        => $limit,
        'types'        => $types,
    ]);
}

if ($action === 'delete_certificate' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $certId = (int)($body['id'] ?? 0);
    if ($certId <= 0) jsonResponse(false, 'Invalid certificate ID.');

    $stmt = $db->prepare("SELECT id, cert_number, party_name FROM certificates WHERE id = ?");
    $stmt->execute([$certId]);
    $cert = $stmt->fetch();
    if (!$cert) jsonResponse(false, 'Certificate not found.');

    // Always capture full version snapshot before deletion so it can be restored
    saveCertificateVersion($db, $certId, 'before_delete', $adminId);

    $db->prepare("DELETE FROM certificates WHERE id = ?")->execute([$certId]);
    logAudit($adminId, 'CERT_DELETE', 'certificates', $certId, $cert, "Admin deleted certificate {$cert['cert_number']} (#{$certId})", $db);
    jsonResponse(true, "Certificate {$cert['cert_number']} deleted (version snapshot saved for restore).");
}

// ── 5. USERS & LOGIN DEVICES / LOCATIONS ────────────────────
if ($action === 'users') {
    $q = trim((string)($_GET['q'] ?? ''));
    $whereSql = '';
    $params = [];
    if ($q !== '') {
        $whereSql = "WHERE u.name LIKE ? OR u.phone LIKE ? OR u.email LIKE ? OR CAST(u.id AS CHAR) = ?";
        $like = '%' . $q . '%';
        $params = [$like, $like, $like, $q];
    }

    $sql = "
        SELECT u.id, u.name, u.phone, u.email, u.email_verified, u.two_factor_enabled, u.role, u.active,
               u.last_login_ip, u.last_login_at, u.last_login_device, u.last_login_location,
               u.last_seen_ip, u.last_seen_at, u.created_at,
               (SELECT COUNT(*) FROM audit_logs al WHERE al.user_id = u.id) AS event_count
        FROM users u
        {$whereSql}
        ORDER BY u.id DESC
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    jsonResponse(true, 'ok', ['users' => $stmt->fetchAll()]);
}

if ($action === 'create_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $name     = clean((string)($body['name'] ?? ''));
    $phone    = preg_replace('/\D+/', '', (string)($body['phone'] ?? ''));
    $email    = strtolower(trim((string)($body['email'] ?? '')));
    $password = (string)($body['password'] ?? '');
    $role     = ($body['role'] ?? 'operator') === 'admin' ? 'admin' : 'operator';
    $active   = !empty($body['active']) ? 1 : 0;
    $emailVerified = ($email !== '' && !empty($body['email_verified'])) ? 1 : 0;

    if ($name === '' || !preg_match('/^[0-9]{10}$/', $phone)) {
        jsonResponse(false, 'Valid name and 10-digit phone are required.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(false, 'Invalid email address.');
    }
    if (strlen($password) < 8 || !preg_match('/[0-9]/', $password)) {
        jsonResponse(false, 'Password must be at least 8 characters and include at least one number.');
    }

    $dup = $db->prepare("SELECT id FROM users WHERE phone = ? LIMIT 1");
    $dup->execute([$phone]);
    if ($dup->fetch()) {
        jsonResponse(false, 'Phone number already exists.');
    }
    if ($email !== '') {
        $dupEmail = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
        $dupEmail->execute([$email]);
        if ($dupEmail->fetch()) {
            jsonResponse(false, 'Email address is already used by another user.');
        }
    }

    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $db->prepare("INSERT INTO users (name, phone, email, email_verified, password_hash, role, active) VALUES (?, ?, ?, ?, ?, ?, ?)")
       ->execute([$name, $phone, $email !== '' ? $email : null, $emailVerified, $hash, $role, $active]);

    $newId = (int)$db->lastInsertId();
    logAudit($adminId, 'USER_CREATE', 'users', $newId, ['name' => $name, 'phone' => $phone, 'role' => $role, 'active' => $active], "Admin created User #{$newId} ({$name})", $db);
    jsonResponse(true, "User #{$newId} created successfully.", ['id' => $newId]);
}

if ($action === 'update_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid    = (int)($body['id'] ?? 0);
    $name   = clean((string)($body['name'] ?? ''));
    $phone  = preg_replace('/\D+/', '', (string)($body['phone'] ?? ''));
    $email  = strtolower(trim((string)($body['email'] ?? '')));
    $role   = ($body['role'] ?? 'operator') === 'admin' ? 'admin' : 'operator';
    $active = !empty($body['active']) ? 1 : 0;
    $emailVerified = ($email !== '' && !empty($body['email_verified'])) ? 1 : 0;

    if ($uid <= 0 || $name === '' || !preg_match('/^[0-9]{10}$/', $phone)) {
        jsonResponse(false, 'Valid User ID, name, and 10-digit phone are required.');
    }
    if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
        jsonResponse(false, 'Invalid email address.');
    }
    if ($uid === $adminId && ($active === 0 || $role !== 'admin')) {
        jsonResponse(false, 'You cannot disable or demote your own currently logged-in admin account.');
    }

    $dup = $db->prepare("SELECT id FROM users WHERE phone = ? AND id != ? LIMIT 1");
    $dup->execute([$phone, $uid]);
    if ($dup->fetch()) {
        jsonResponse(false, 'Phone number is already used by another user.');
    }
    if ($email !== '') {
        $dupEmail = $db->prepare("SELECT id FROM users WHERE email = ? AND id != ? LIMIT 1");
        $dupEmail->execute([$email, $uid]);
        if ($dupEmail->fetch()) {
            jsonResponse(false, 'Email address is already used by another user.');
        }
    }

    $db->prepare("UPDATE users SET name = ?, phone = ?, email = ?, email_verified = ?, role = ?, active = ? WHERE id = ?")
       ->execute([$name, $phone, $email !== '' ? $email : null, $emailVerified, $role, $active, $uid]);

    logAudit($adminId, 'USER_UPDATE', 'users', $uid, ['name' => $name, 'phone' => $phone, 'role' => $role, 'active' => $active], "Admin updated User #{$uid} ({$name})", $db);
    jsonResponse(true, "User #{$uid} updated.");
}

if ($action === 'reset_user_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid      = (int)($body['id'] ?? 0);
    $password = (string)($body['password'] ?? '');
    if ($uid <= 0 || strlen($password) < 8 || !preg_match('/[0-9]/', $password)) {
        jsonResponse(false, 'Password must be at least 8 characters and include at least one number.');
    }
    $hash = password_hash($password, PASSWORD_BCRYPT, ['cost' => 12]);
    $db->prepare("UPDATE users SET password_hash = ? WHERE id = ?")->execute([$hash, $uid]);
    logAudit($adminId, 'USER_PASSWORD_RESET', 'users', $uid, null, "Admin reset password for User #{$uid}", $db);
    jsonResponse(true, "Password updated for User #{$uid}.");
}

if ($action === 'delete_user' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $uid = (int)($body['id'] ?? 0);
    if ($uid <= 0) jsonResponse(false, 'Invalid user ID.');
    if ($uid === $adminId) jsonResponse(false, 'You cannot delete your own logged-in admin account.');

    $uStmt = $db->prepare("SELECT id, name, phone FROM users WHERE id = ?");
    $uStmt->execute([$uid]);
    $u = $uStmt->fetch();
    if (!$u) jsonResponse(false, 'User not found.');

    $db->prepare("DELETE FROM users WHERE id = ?")->execute([$uid]);
    logAudit($adminId, 'USER_DELETE', 'users', $uid, $u, "Admin deleted User #{$uid} ({$u['name']})", $db);
    jsonResponse(true, "User #{$uid} deleted.");
}

// ── 6. LIGHTWEIGHT COMPRESSED BACKUP & SEARCHABLE INDEX ─────
if ($action === 'backup_export') {
    $mode  = $_GET['mode'] ?? 'full_gz';
    $since = trim((string)($_GET['since'] ?? ''));

    if ($mode === 'index_csv') {
        $rows = $db->query("
            SELECT c.id, c.cert_number, c.party_name, c.site_location,
                   it.label AS instrument, c.calibration_date, c.next_due_date,
                   c.created_at, c.updated_at, c.pdf_url
            FROM certificates c
            LEFT JOIN instrument_types it ON it.id = c.instrument_type_id
            ORDER BY c.id DESC
        ")->fetchAll(PDO::FETCH_ASSOC);

        logAudit($adminId, 'BACKUP_EXPORT', 'backup', null, ['mode' => 'index_csv', 'count' => count($rows)], "Admin exported searchable certificate index CSV (" . count($rows) . " rows)", $db);

        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="certificates_index_' . date('Ymd_His') . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['ID', 'Cert No', 'Party Name', 'Site Location', 'Instrument', 'Calibration Date', 'Next Due Date', 'Created At', 'Last Modified', 'Cloudinary PDF URL']);
        foreach ($rows as $r) {
            fputcsv($out, $r);
        }
        fclose($out);
        exit;
    }

    $payload = [
        'exported_at' => date('c'),
        'mode'        => $mode,
        'app'         => defined('APP_NAME') ? APP_NAME : 'Calibration Management System',
    ];

    if ($mode === 'incremental_gz' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $since)) {
        $sinceTs = $since . ' 00:00:00';
        $cStmt = $db->prepare("SELECT * FROM certificates WHERE created_at >= ? OR updated_at >= ? ORDER BY id ASC");
        $cStmt->execute([$sinceTs, $sinceTs]);
        $certs = $cStmt->fetchAll(PDO::FETCH_ASSOC);
        $ids = array_column($certs, 'id');

        $ctmRows = [];
        $cubeRows = [];
        if (!empty($ids)) {
            $ph = implode(',', array_fill(0, count($ids), '?'));
            $st1 = $db->prepare("SELECT * FROM ctm_readings WHERE certificate_id IN ({$ph})");
            $st1->execute($ids);
            $ctmRows = $st1->fetchAll(PDO::FETCH_ASSOC);

            $st2 = $db->prepare("SELECT * FROM cube_serials WHERE certificate_id IN ({$ph})");
            $st2->execute($ids);
            $cubeRows = $st2->fetchAll(PDO::FETCH_ASSOC);
        }

        $vStmt = $db->prepare("SELECT * FROM certificate_versions WHERE created_at >= ? ORDER BY id ASC");
        $vStmt->execute([$sinceTs]);

        $payload['since'] = $since;
        $payload['tables'] = [
            'certificates'         => $certs,
            'ctm_readings'         => $ctmRows,
            'cube_serials'         => $cubeRows,
            'certificate_versions' => $vStmt->fetchAll(PDO::FETCH_ASSOC),
        ];
    } else {
        $payload['tables'] = [
            'instrument_types'     => $db->query("SELECT * FROM instrument_types ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'certificate_counter'  => $db->query("SELECT * FROM certificate_counter ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'parties'              => $db->query("SELECT * FROM parties ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'master_instruments'   => $db->query("SELECT * FROM master_instruments ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'certificates'         => $db->query("SELECT * FROM certificates ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'ctm_readings'         => $db->query("SELECT * FROM ctm_readings ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'cube_serials'         => $db->query("SELECT * FROM cube_serials ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'certificate_versions' => $db->query("SELECT * FROM certificate_versions ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'users'                => $db->query("SELECT id, name, phone, email, role, active, last_login_ip, last_login_at, last_login_device, last_login_location, created_at FROM users ORDER BY id ASC")->fetchAll(PDO::FETCH_ASSOC),
            'audit_logs'           => $db->query("SELECT * FROM audit_logs ORDER BY id DESC LIMIT 10000")->fetchAll(PDO::FETCH_ASSOC),
        ];
    }

    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    logAudit($adminId, 'BACKUP_EXPORT', 'backup', null, ['mode' => $mode, 'raw_bytes' => strlen((string)$json)], "Admin downloaded {$mode} backup", $db);

    if (function_exists('gzencode')) {
        $gz = gzencode((string)$json, 9);
        header('Content-Type: application/gzip');
        header('Content-Disposition: attachment; filename="shreeji_backup_' . $mode . '_' . date('Ymd_His') . '.json.gz"');
        header('Content-Length: ' . strlen((string)$gz));
        echo $gz;
        exit;
    }

    header('Content-Type: application/json; charset=UTF-8');
    header('Content-Disposition: attachment; filename="shreeji_backup_' . $mode . '_' . date('Ymd_His') . '.json"');
    echo $json;
    exit;
}

jsonResponse(false, 'Unknown admin action', [], 400);

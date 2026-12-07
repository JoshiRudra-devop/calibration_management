<?php
// ============================================================
//  Unified Audit Log & Certificate Version History Helper
// ============================================================

require_once __DIR__ . '/schema.php';

function resolveAuditUserLabel(PDO $db, ?int $userId): ?string {
    if ($userId === null || $userId <= 0) {
        return null;
    }
    if (!empty($_SESSION['user']) && (int)($_SESSION['user']['id'] ?? 0) === $userId) {
        $u = $_SESSION['user'];
        $contact = $u['phone'] ?? ($u['email'] ?? '');
        return '#' . $userId . ' ' . ($u['name'] ?? 'User') . ($contact ? " ({$contact})" : '');
    }
    $uStmt = $db->prepare("SELECT id, name, phone, email FROM users WHERE id = ? LIMIT 1");
    $uStmt->execute([$userId]);
    if ($uRow = $uStmt->fetch()) {
        $contact = $uRow['phone'] ?: ($uRow['email'] ?? '');
        return '#' . $uRow['id'] . ' ' . $uRow['name'] . ($contact ? " ({$contact})" : '');
    }
    return '#' . $userId;
}

/**
 * Records any authentication, admin, or data mutation event into `audit_logs`.
 */
function logAudit(
    ?int $userId,
    string $action,
    string $entityType = '',
    string|int|null $entityId = null,
    array|string|null $details = null,
    ?string $summary = null,
    ?PDO $db = null,
    ?string $tzHint = null
): void {
    try {
        $db = $db ?: getDB();
        ensureAdminSchema($db);

        $ip       = function_exists('getClientIp') ? getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $fwd      = function_exists('getForwardedFor') ? getForwardedFor() : null;
        $ua       = substr((string)($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 255);
        $device   = function_exists('parseDeviceInfo') ? parseDeviceInfo($ua) : '';
        $location = function_exists('resolveIpLocation') ? resolveIpLocation($ip, $tzHint) : '';

        $userIdVal = ($userId !== null && $userId > 0) ? $userId : null;
        $userLabel = resolveAuditUserLabel($db, $userIdVal);

        if (is_array($details)) {
            $detailsJson = json_encode($details, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } elseif (is_string($details) && $details !== '') {
            $detailsJson = $details;
        } else {
            $detailsJson = null;
        }

        if ($summary === null) {
            $target = trim($entityType . ($entityId !== null && $entityId !== '' ? ' #' . $entityId : ''));
            $summary = $target !== '' ? ($action . ' on ' . $target) : $action;
        }

        $db->prepare(
            "INSERT INTO audit_logs
             (user_id, user_label, ip_address, forwarded_for, user_agent, device_info, location_ref, action, entity_type, entity_id, summary, details, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)"
        )->execute([
            $userIdVal,
            $userLabel ? substr($userLabel, 0, 180) : null,
            substr($ip, 0, 45),
            $fwd ? substr($fwd, 0, 255) : null,
            $ua !== '' ? $ua : null,
            $device !== '' ? substr($device, 0, 180) : null,
            $location !== '' ? substr($location, 0, 180) : null,
            substr($action, 0, 80),
            $entityType !== '' ? substr($entityType, 0, 50) : null,
            ($entityId !== null && $entityId !== '') ? substr((string)$entityId, 0, 60) : null,
            substr($summary, 0, 255),
            $detailsJson,
            date('Y-m-d H:i:s'),
        ]);
    } catch (\Throwable $e) {
        error_log('Audit log failed: ' . $e->getMessage());
    }
}

/**
 * Captures a complete, self-contained snapshot of a certificate and its child rows.
 */
function captureCertificateSnapshot(PDO $db, int $certId): ?array {
    $stmt = $db->prepare("
        SELECT c.*, it.slug AS instrument_slug, it.label AS instrument_label
        FROM certificates c
        LEFT JOIN instrument_types it ON it.id = c.instrument_type_id
        WHERE c.id = ? LIMIT 1
    ");
    $stmt->execute([$certId]);
    $cert = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$cert) {
        return null;
    }

    $ctmStmt = $db->prepare("SELECT ring_type, load_kn, deflection, reading_set1, reading_set2, reading_set3, average_kn FROM ctm_readings WHERE certificate_id = ? ORDER BY id ASC");
    $ctmStmt->execute([$certId]);
    $ctmReadings = $ctmStmt->fetchAll(PDO::FETCH_ASSOC);

    $cubeStmt = $db->prepare("SELECT sr_no, serial_no FROM cube_serials WHERE certificate_id = ? ORDER BY sr_no ASC");
    $cubeStmt->execute([$certId]);
    $cubeSerials = $cubeStmt->fetchAll(PDO::FETCH_ASSOC);

    return [
        'certificate'  => $cert,
        'ctm_readings' => $ctmReadings,
        'cube_serials' => $cubeSerials,
    ];
}

/**
 * Saves a rollback-ready version snapshot into `certificate_versions` before update/delete/rollback.
 */
function saveCertificateVersion(
    PDO $db,
    int $certId,
    string $eventType,
    ?int $userId = null,
    ?array $preCapturedSnapshot = null
): ?int {
    try {
        ensureAdminSchema($db);
        $snapshot = $preCapturedSnapshot ?: captureCertificateSnapshot($db, $certId);
        if (!$snapshot || empty($snapshot['certificate'])) {
            return null;
        }

        $cert = $snapshot['certificate'];
        $ip       = function_exists('getClientIp') ? getClientIp() : ($_SERVER['REMOTE_ADDR'] ?? '0.0.0.0');
        $ua       = (string)($_SERVER['HTTP_USER_AGENT'] ?? '');
        $device   = function_exists('parseDeviceInfo') ? parseDeviceInfo($ua) : '';
        $location = function_exists('resolveIpLocation') ? resolveIpLocation($ip) : '';
        $userIdVal = ($userId !== null && $userId > 0) ? $userId : null;
        $userLabel = resolveAuditUserLabel($db, $userIdVal);

        $json = json_encode($snapshot, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $db->prepare("
            INSERT INTO certificate_versions
              (certificate_id, cert_number, party_name, instrument_label, event_type, snapshot_json,
               changed_by, changed_by_label, ip_address, device_info, location_ref, created_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
        ")->execute([
            $certId,
            substr((string)($cert['cert_number'] ?? ''), 0, 30),
            substr((string)($cert['party_name'] ?? ''), 0, 200),
            substr((string)($cert['instrument_label'] ?? ''), 0, 150),
            $eventType,
            $json,
            $userIdVal,
            $userLabel ? substr($userLabel, 0, 180) : null,
            substr($ip, 0, 45),
            $device !== '' ? substr($device, 0, 180) : null,
            $location !== '' ? substr($location, 0, 180) : null,
            date('Y-m-d H:i:s'),
        ]);

        return (int)$db->lastInsertId();
    } catch (\Throwable $e) {
        error_log('saveCertificateVersion failed: ' . $e->getMessage());
        return null;
    }
}

/**
 * Backwards-compatible certificate audit helper.
 */
function logCertificateAudit(PDO $db, int $certId, string $action, ?int $userId, ?array $snapshot = null): void {
    try {
        $db->prepare(
            "INSERT INTO certificate_audit_log (certificate_id, action, changed_by, snapshot)
             VALUES (?, ?, ?, ?)"
        )->execute([
            $certId,
            $action,
            $userId,
            $snapshot ? json_encode($snapshot) : null,
        ]);
    } catch (\Throwable $e) {
        error_log('certificate_audit_log insert skipped: ' . $e->getMessage());
    }

    $actionMap = [
        'create'   => 'CERT_CREATE',
        'update'   => 'CERT_UPDATE',
        'delete'   => 'CERT_DELETE',
        'restore'  => 'CERT_RESTORE',
        'rollback' => 'CERT_ROLLBACK',
    ];
    $mappedAction = $actionMap[strtolower($action)] ?? ('CERT_' . strtoupper($action));
    $certNo = is_array($snapshot) ? ($snapshot['cert_number'] ?? ($snapshot['certificate']['cert_number'] ?? null)) : null;
    $summary = $certNo
        ? ucfirst($action) . " certificate {$certNo} (#{$certId})"
        : ucfirst($action) . " certificate #{$certId}";

    logAudit($userId, $mappedAction, 'certificates', $certId, $snapshot, $summary, $db);
}

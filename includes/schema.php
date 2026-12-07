<?php
// ============================================================
//  Auto-Bootstrap Schema for Admin Activity Logs, Device/Location
//  Tracking, and Certificate Version History / Rollback
// ============================================================

function createTableWithFkFallback(PDO $db, string $sqlWithFk, string $sqlWithoutFk): void {
    try {
        $db->exec($sqlWithFk);
    } catch (PDOException $e) {
        $db->exec($sqlWithoutFk);
    }
}

function ensureAdminSchema(PDO $db): void {
    static $done = false;
    if ($done || !empty($_SESSION['_schema_v4_done'])) {
        $done = true;
        return;
    }

    $markerFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shreeji_schema_v4_' . md5(DB_HOST . '_' . DB_NAME) . '.lock';
    if (@file_exists($markerFile)) {
        $done = true;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_schema_v4_done'] = true;
        }
        return;
    }

    try {
        // 1. Ensure login / IP / device / location tracking columns on `users`
        $userCols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        $userAlter = [];
        $neededUserCols = [
            'last_login_ip'       => "ADD COLUMN last_login_ip VARCHAR(45) NULL",
            'last_login_at'       => "ADD COLUMN last_login_at DATETIME NULL DEFAULT NULL",
            'last_login_device'   => "ADD COLUMN last_login_device VARCHAR(180) NULL",
            'last_login_location' => "ADD COLUMN last_login_location VARCHAR(180) NULL",
            'last_seen_ip'        => "ADD COLUMN last_seen_ip VARCHAR(45) NULL",
            'last_seen_at'        => "ADD COLUMN last_seen_at DATETIME NULL DEFAULT NULL",
        ];
        foreach ($neededUserCols as $col => $sqlPart) {
            if (!in_array($col, $userCols, true)) {
                $userAlter[] = $sqlPart;
            }
        }
        if (!empty($userAlter)) {
            $db->exec("ALTER TABLE users " . implode(', ', $userAlter));
        }

        // 2. Ensure `audit_logs` table exists and includes `device_info` & `location_ref`
        createTableWithFkFallback(
            $db,
            "CREATE TABLE IF NOT EXISTS audit_logs (
              id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              user_id       INT UNSIGNED NULL,
              user_label    VARCHAR(180) NULL,
              ip_address    VARCHAR(45) NOT NULL,
              forwarded_for VARCHAR(255) NULL,
              user_agent    VARCHAR(255) NULL,
              device_info   VARCHAR(180) NULL,
              location_ref  VARCHAR(180) NULL,
              action        VARCHAR(80) NOT NULL,
              entity_type   VARCHAR(50) NULL,
              entity_id     VARCHAR(60) NULL,
              summary       VARCHAR(255) NULL,
              details       LONGTEXT NULL,
              created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
              INDEX idx_audit_user (user_id),
              INDEX idx_audit_ip (ip_address),
              INDEX idx_audit_action (action),
              INDEX idx_audit_entity (entity_type, entity_id),
              INDEX idx_audit_created (created_at)
            ) ENGINE=InnoDB",
            "CREATE TABLE IF NOT EXISTS audit_logs (
              id            BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              user_id       INT UNSIGNED NULL,
              user_label    VARCHAR(180) NULL,
              ip_address    VARCHAR(45) NOT NULL,
              forwarded_for VARCHAR(255) NULL,
              user_agent    VARCHAR(255) NULL,
              device_info   VARCHAR(180) NULL,
              location_ref  VARCHAR(180) NULL,
              action        VARCHAR(80) NOT NULL,
              entity_type   VARCHAR(50) NULL,
              entity_id     VARCHAR(60) NULL,
              summary       VARCHAR(255) NULL,
              details       LONGTEXT NULL,
              created_at    TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
              INDEX idx_audit_user (user_id),
              INDEX idx_audit_ip (ip_address),
              INDEX idx_audit_action (action),
              INDEX idx_audit_entity (entity_type, entity_id),
              INDEX idx_audit_created (created_at)
            )"
        );

        $auditCols = $db->query("SHOW COLUMNS FROM audit_logs")->fetchAll(PDO::FETCH_COLUMN);
        $auditAlter = [];
        if (!in_array('device_info', $auditCols, true)) {
            $auditAlter[] = "ADD COLUMN device_info VARCHAR(180) NULL AFTER user_agent";
        }
        if (!in_array('location_ref', $auditCols, true)) {
            $auditAlter[] = "ADD COLUMN location_ref VARCHAR(180) NULL AFTER device_info";
        }
        if (!empty($auditAlter)) {
            $db->exec("ALTER TABLE audit_logs " . implode(', ', $auditAlter));
        }

        // 3. Certificate version history table (NO cascade delete — survives certificate deletion!)
        $db->exec("
            CREATE TABLE IF NOT EXISTS certificate_versions (
              id               BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              certificate_id   INT UNSIGNED NOT NULL,
              cert_number      VARCHAR(30) NOT NULL,
              party_name       VARCHAR(200) NULL,
              instrument_label VARCHAR(150) NULL,
              event_type       ENUM('before_update','before_delete','before_rollback') NOT NULL,
              snapshot_json    LONGTEXT NOT NULL,
              changed_by       INT UNSIGNED NULL,
              changed_by_label VARCHAR(180) NULL,
              ip_address       VARCHAR(45) NOT NULL,
              device_info      VARCHAR(180) NULL,
              location_ref     VARCHAR(180) NULL,
              created_at       DATETIME NOT NULL,
              INDEX idx_cv_cert_id (certificate_id),
              INDEX idx_cv_cert_no (cert_number),
              INDEX idx_cv_event (event_type),
              INDEX idx_cv_created (created_at)
            ) ENGINE=InnoDB
        ");

        @file_put_contents($markerFile, date('c'));
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_schema_v4_done'] = true;
        }
        $done = true;
    } catch (Throwable $e) {
        error_log('ensureAdminSchema warning: ' . $e->getMessage());
    }
}

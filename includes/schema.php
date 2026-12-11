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

function ensureInstrumentTypesSeeded(PDO $db): void {
    static $seeded = false;
    if ($seeded || !empty($_SESSION['_instruments_v6_done'])) {
        $seeded = true;
        return;
    }

    $markerFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shreeji_instr_v6_' . md5(DB_HOST . '_' . DB_NAME) . '.lock';
    if (@file_exists($markerFile)) {
        $seeded = true;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_instruments_v6_done'] = true;
        }
        return;
    }

    $newInstruments = [
        ['slug' => 'measuring_jug', 'label' => 'Measuring Jug',       'has_make' => 0, 'has_serial' => 1, 'has_model' => 0, 'has_capacity' => 0, 'has_size' => 1, 'has_quantity' => 0, 'prefix' => 'MJ'],
        ['slug' => 'hot_plate',     'label' => 'Electrical Hot Plate', 'has_make' => 1, 'has_serial' => 1, 'has_model' => 0, 'has_capacity' => 1, 'has_size' => 0, 'has_quantity' => 0, 'prefix' => 'HP'],
        ['slug' => 'proctor_mould', 'label' => 'Proctor Mould',        'has_make' => 0, 'has_serial' => 1, 'has_model' => 0, 'has_capacity' => 0, 'has_size' => 1, 'has_quantity' => 0, 'prefix' => 'PM'],
        ['slug' => 'cbr_mould',     'label' => 'CBR Mould',            'has_make' => 0, 'has_serial' => 0, 'has_model' => 0, 'has_capacity' => 0, 'has_size' => 1, 'has_quantity' => 1, 'prefix' => 'CBR'],
        ['slug' => 'proving_ring',  'label' => 'Proving Ring',         'has_make' => 1, 'has_serial' => 1, 'has_model' => 0, 'has_capacity' => 1, 'has_size' => 0, 'has_quantity' => 0, 'prefix' => 'PR'],
        ['slug' => 'tds_meter',     'label' => 'TDS Meter',            'has_make' => 1, 'has_serial' => 1, 'has_model' => 0, 'has_capacity' => 1, 'has_size' => 0, 'has_quantity' => 0, 'prefix' => 'TDS'],
    ];

    try {
        $findTypeStmt = $db->prepare("SELECT id FROM instrument_types WHERE slug = ? LIMIT 1");
        $insTypeStmt = $db->prepare("INSERT INTO instrument_types (slug, label, has_make, has_serial, has_model, has_capacity, has_size, has_quantity, sort_order) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $findCounterStmt = $db->prepare("SELECT id FROM certificate_counter WHERE instrument_type_id = ? LIMIT 1");
        $insCounterStmt = $db->prepare("INSERT INTO certificate_counter (instrument_type_id, prefix, current_no, current_year, current_month) VALUES (?, ?, 0, ?, ?)");

        $maxSort = (int) $db->query("SELECT COALESCE(MAX(sort_order), 0) FROM instrument_types WHERE slug <> 'full_lab'")->fetchColumn();
        $year = (int) date('Y');
        $month = (int) date('n');

        foreach ($newInstruments as $item) {
            $findTypeStmt->execute([$item['slug']]);
            $typeId = $findTypeStmt->fetchColumn();
            if (!$typeId) {
                $maxSort++;
                $insTypeStmt->execute([
                    $item['slug'],
                    $item['label'],
                    $item['has_make'],
                    $item['has_serial'],
                    $item['has_model'],
                    $item['has_capacity'],
                    $item['has_size'],
                    $item['has_quantity'],
                    $maxSort
                ]);
                $typeId = (int) $db->lastInsertId();
            } else {
                $typeId = (int) $typeId;
            }

            $findCounterStmt->execute([$typeId]);
            if (!$findCounterStmt->fetchColumn()) {
                $insCounterStmt->execute([$typeId, $item['prefix'], $year, $month]);
            }
        }

        @file_put_contents($markerFile, date('c'));
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_instruments_v6_done'] = true;
        }
        $seeded = true;
    } catch (Throwable $e) {
        error_log('ensureInstrumentTypesSeeded warning: ' . $e->getMessage());
    }
}

function ensureAdminSchema(PDO $db): void {
    ensureInstrumentTypesSeeded($db);

    static $done = false;
    if ($done || !empty($_SESSION['_schema_v5_done'])) {
        $done = true;
        return;
    }

    $markerFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shreeji_schema_v5_' . md5(DB_HOST . '_' . DB_NAME) . '.lock';
    if (@file_exists($markerFile)) {
        $done = true;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_schema_v5_done'] = true;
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
            $_SESSION['_schema_v5_done'] = true;
        }
        $done = true;
    } catch (Throwable $e) {
        error_log('ensureAdminSchema warning: ' . $e->getMessage());
    }
}

/**
 * Ensures OTP authentication tables and user email-verification flags exist.
 */
function ensureOtpSchema(PDO $db): void {
    static $done = false;
    if ($done || !empty($_SESSION['_otp_schema_v1_done'])) {
        $done = true;
        return;
    }

    $markerFile = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'shreeji_otp_v1_' . md5(DB_HOST . '_' . DB_NAME) . '.lock';
    if (@file_exists($markerFile)) {
        $done = true;
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_otp_schema_v1_done'] = true;
        }
        return;
    }

    try {
        $userCols = $db->query("SHOW COLUMNS FROM users")->fetchAll(PDO::FETCH_COLUMN);
        $alter = [];
        if (!in_array('email_verified', $userCols, true)) {
            $alter[] = "ADD COLUMN email_verified TINYINT(1) NOT NULL DEFAULT 0 AFTER email";
        }
        if (!in_array('two_factor_enabled', $userCols, true)) {
            $alter[] = "ADD COLUMN two_factor_enabled TINYINT(1) NOT NULL DEFAULT 1 AFTER email_verified";
        }
        if (!empty($alter)) {
            $db->exec("ALTER TABLE users " . implode(', ', $alter));
        }

        createTableWithFkFallback(
            $db,
            "CREATE TABLE IF NOT EXISTS otp_challenges (
              id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              user_id        INT UNSIGNED NOT NULL,
              challenge_id   CHAR(64) NOT NULL,
              email          VARCHAR(150) NOT NULL,
              otp_hash       CHAR(64) NOT NULL,
              ip_address     VARCHAR(45) NOT NULL,
              user_agent     VARCHAR(255) NULL,
              expires_at     DATETIME NOT NULL,
              attempts       TINYINT UNSIGNED NOT NULL DEFAULT 0,
              max_attempts   TINYINT UNSIGNED NOT NULL DEFAULT 5,
              last_resent_at DATETIME NULL DEFAULT NULL,
              resend_count   TINYINT UNSIGNED NOT NULL DEFAULT 0,
              consumed_at    DATETIME NULL DEFAULT NULL,
              invalidated_at DATETIME NULL DEFAULT NULL,
              created_at     DATETIME NOT NULL,
              UNIQUE KEY uk_otp_challenge_id (challenge_id),
              INDEX idx_otp_user_active (user_id, consumed_at, invalidated_at, expires_at),
              INDEX idx_otp_expires (expires_at),
              INDEX idx_otp_created (created_at),
              INDEX idx_otp_ip_created (ip_address, created_at),
              CONSTRAINT fk_otp_challenges_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci",
            "CREATE TABLE IF NOT EXISTS otp_challenges (
              id             BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              user_id        INT UNSIGNED NOT NULL,
              challenge_id   CHAR(64) NOT NULL,
              email          VARCHAR(150) NOT NULL,
              otp_hash       CHAR(64) NOT NULL,
              ip_address     VARCHAR(45) NOT NULL,
              user_agent     VARCHAR(255) NULL,
              expires_at     DATETIME NOT NULL,
              attempts       TINYINT UNSIGNED NOT NULL DEFAULT 0,
              max_attempts   TINYINT UNSIGNED NOT NULL DEFAULT 5,
              last_resent_at DATETIME NULL DEFAULT NULL,
              resend_count   TINYINT UNSIGNED NOT NULL DEFAULT 0,
              consumed_at    DATETIME NULL DEFAULT NULL,
              invalidated_at DATETIME NULL DEFAULT NULL,
              created_at     DATETIME NOT NULL,
              UNIQUE KEY uk_otp_challenge_id (challenge_id),
              INDEX idx_otp_user_active (user_id, consumed_at, invalidated_at, expires_at),
              INDEX idx_otp_expires (expires_at),
              INDEX idx_otp_created (created_at),
              INDEX idx_otp_ip_created (ip_address, created_at)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci"
        );

        $db->exec("
            CREATE TABLE IF NOT EXISTS otp_rate_limits (
              id           BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
              rl_key       VARCHAR(128) NOT NULL,
              hits         INT UNSIGNED NOT NULL DEFAULT 0,
              window_start DATETIME NOT NULL,
              locked_until DATETIME NULL DEFAULT NULL,
              updated_at   DATETIME NOT NULL,
              UNIQUE KEY uk_otp_rl_key (rl_key),
              INDEX idx_otp_rl_window (window_start),
              INDEX idx_otp_rl_locked (locked_until)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci
        ");

        @file_put_contents($markerFile, date('c'));
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION['_otp_schema_v1_done'] = true;
        }
        $done = true;
    } catch (Throwable $e) {
        error_log('ensureOtpSchema warning: ' . $e->getMessage());
    }
}

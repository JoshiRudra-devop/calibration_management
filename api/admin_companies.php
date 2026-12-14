<?php
ini_set('display_errors', '0');

// ============================================================
//  API: Admin-Only Company Management, Duplicate Detection & Safe Merge
//  GET/POST /api/admin_companies.php?action=...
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

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    exit;
}

// Strict server-side admin-only enforcement (returns 401/403 for non-admins)
requireRole('admin');

$db = getDB();
ensureAdminSchema($db);

$action  = trim((string)($_GET['action'] ?? 'list'));
$adminId = (int)($_SESSION['user_id'] ?? 0);

$body = [];
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        $body = $_POST;
    }
    verifyCsrf($body['csrf_token'] ?? null);
}

// ── 1. Company Dashboard Stats ──────────────────────────────
if ($action === 'stats') {
    $stats = getAdminCompanyStats($db);
    unset($stats['flagged_company_ids']);
    jsonResponse(true, 'ok', ['stats' => $stats]);
}

// ── 2. List Companies (Search, Filter, Sort, Server-Side Pagination) ──
if ($action === 'list') {
    $q      = trim((string)($_GET['q'] ?? ''));
    $filter = trim((string)($_GET['filter'] ?? 'all'));
    $sort   = trim((string)($_GET['sort'] ?? 'name'));
    $dir    = strtolower(trim((string)($_GET['dir'] ?? 'asc'))) === 'desc' ? 'DESC' : 'ASC';
    $page   = max(1, (int)($_GET['page'] ?? 1));
    $limit  = max(10, min(100, (int)($_GET['limit'] ?? 20)));
    $offset = ($page - 1) * $limit;

    $stats = getAdminCompanyStats($db);
    $flaggedIds = array_map('intval', $stats['flagged_company_ids'] ?? []);
    $flaggedLookup = array_flip($flaggedIds);

    $where  = [];
    $params = [];

    if ($filter === 'merged') {
        $where[] = "p.is_merged = 1";
    } else {
        $where[] = "p.is_merged = 0";
        if ($filter === 'incomplete_contact') {
            $where[] = "(p.email IS NULL OR p.email = '' OR p.phone IS NULL OR p.phone = '')";
        } elseif ($filter === 'with_gst') {
            $where[] = "(p.gst_no IS NOT NULL AND p.gst_no != '')";
        } elseif ($filter === 'without_gst') {
            $where[] = "(p.gst_no IS NULL OR p.gst_no = '')";
        } elseif ($filter === 'duplicates') {
            if (empty($flaggedIds)) {
                jsonResponse(true, 'ok', [
                    'companies' => [],
                    'total'     => 0,
                    'page'      => $page,
                    'limit'     => $limit,
                    'stats'     => array_diff_key($stats, ['flagged_company_ids' => true]),
                ]);
            }
            $ph = implode(',', array_fill(0, count($flaggedIds), '?'));
            $where[] = "p.id IN ({$ph})";
            foreach ($flaggedIds as $fid) {
                $params[] = $fid;
            }
        }
    }

    if ($q !== '') {
        $like = '%' . $q . '%';
        $where[] = "(p.name LIKE ? OR p.email LIKE ? OR p.phone LIKE ? OR p.gst_no LIKE ? OR CAST(p.id AS CHAR) = ?)";
        array_push($params, $like, $like, $like, $like, $q);
    }

    $whereSql = $where ? ('WHERE ' . implode(' AND ', $where)) : '';

    $sortCols = [
        'id'         => 'p.id',
        'name'       => 'p.name',
        'email'      => 'COALESCE(p.email, "")',
        'contact_no' => 'COALESCE(p.phone, "")',
        'gst_no'     => 'COALESCE(p.gst_no, "")',
        'cert_count' => 'cert_count',
        'created_at' => 'p.created_at',
    ];
    $orderExpr = $sortCols[$sort] ?? 'p.name';

    $cntStmt = $db->prepare("SELECT COUNT(*) FROM parties p {$whereSql}");
    $cntStmt->execute($params);
    $total = (int)$cntStmt->fetchColumn();

    $sql = "
        SELECT p.id, p.name, p.address, p.phone, p.email, p.gst_no,
               p.is_merged, p.merged_into_id, p.merged_at, p.created_at, p.updated_at,
               mp.name AS merged_into_name,
               COALESCE(cc.cert_count, 0) AS cert_count
        FROM parties p
        LEFT JOIN parties mp ON mp.id = p.merged_into_id
        LEFT JOIN (
            SELECT party_id, COUNT(*) AS cert_count
            FROM certificates
            GROUP BY party_id
        ) cc ON cc.party_id = p.id
        {$whereSql}
        ORDER BY {$orderExpr} {$dir}, p.id ASC
        LIMIT {$limit} OFFSET {$offset}
    ";
    $stmt = $db->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

    foreach ($rows as &$r) {
        $cid = (int)$r['id'];
        $r['id'] = $cid;
        $r['cert_count'] = (int)$r['cert_count'];
        $r['is_merged'] = (int)$r['is_merged'];
        $r['contact_no'] = $r['phone'];
        $r['is_potential_duplicate'] = ($r['is_merged'] === 0 && isset($flaggedLookup[$cid]));
        $r['duplicate_status'] = $r['is_merged'] === 1
            ? 'merged'
            : ($r['is_potential_duplicate'] ? 'potential_duplicate' : 'clear');
    }
    unset($r);

    jsonResponse(true, 'ok', [
        'companies' => $rows,
        'total'     => $total,
        'page'      => $page,
        'limit'     => $limit,
        'stats'     => array_diff_key($stats, ['flagged_company_ids' => true]),
    ]);
}

// ── 3. View Single Company Details & History ────────────────
if ($action === 'detail') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(false, 'Valid company ID is required.', [], 422);
    }

    $stmt = $db->prepare("
        SELECT p.*, mp.name AS merged_into_name,
               (SELECT COUNT(*) FROM certificates c WHERE c.party_id = p.id) AS cert_count
        FROM parties p
        LEFT JOIN parties mp ON mp.id = p.merged_into_id
        WHERE p.id = ? LIMIT 1
    ");
    $stmt->execute([$id]);
    $company = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$company) {
        jsonResponse(false, 'Company not found.', [], 404);
    }

    $company['id'] = (int)$company['id'];
    $company['cert_count'] = (int)$company['cert_count'];
    $company['is_merged'] = (int)$company['is_merged'];
    $company['contact_no'] = $company['phone'];

    $siteStmt = $db->prepare("
        SELECT DISTINCT site_location
        FROM certificates
        WHERE party_id = ? AND site_location IS NOT NULL AND site_location != ''
        ORDER BY site_location ASC
        LIMIT 50
    ");
    $siteStmt->execute([$id]);
    $sites = $siteStmt->fetchAll(PDO::FETCH_COLUMN);

    $auditStmt = $db->prepare("
        SELECT id, user_id, user_label, action, summary, details, ip_address, created_at
        FROM audit_logs
        WHERE entity_type = 'parties' AND entity_id = ?
        ORDER BY id DESC
        LIMIT 30
    ");
    $auditStmt->execute([(string)$id]);
    $auditHistory = $auditStmt->fetchAll(PDO::FETCH_ASSOC);

    $mergeStmt = $db->prepare("
        SELECT id, source_company_id, source_company_name, target_company_id, target_company_name,
               moved_certificates_count, gst_conflict_acknowledged, merged_by_label, ip_address, created_at
        FROM company_merge_history
        WHERE source_company_id = ? OR target_company_id = ?
        ORDER BY id DESC
        LIMIT 20
    ");
    $mergeStmt->execute([$id, $id]);
    $mergeHistory = $mergeStmt->fetchAll(PDO::FETCH_ASSOC);

    $mergedChildrenStmt = $db->prepare("SELECT id, name, merged_at FROM parties WHERE merged_into_id = ? ORDER BY merged_at DESC");
    $mergedChildrenStmt->execute([$id]);
    $mergedChildren = $mergedChildrenStmt->fetchAll(PDO::FETCH_ASSOC);

    jsonResponse(true, 'ok', [
        'company'         => $company,
        'site_locations'  => $sites,
        'audit_history'   => $auditHistory,
        'merge_history'   => $mergeHistory,
        'merged_children' => $mergedChildren,
    ]);
}

// ── 4. Update Company Metadata (Admin) ──────────────────────
if ($action === 'update' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(false, 'Valid company ID is required.', [], 422);
    }

    $existingStmt = $db->prepare("SELECT * FROM parties WHERE id = ? LIMIT 1");
    $existingStmt->execute([$id]);
    $existing = $existingStmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing) {
        jsonResponse(false, 'Company not found.', [], 404);
    }
    if ((int)$existing['is_merged'] === 1) {
        jsonResponse(false, 'Merged/archived companies cannot be edited directly.', [], 409);
    }

    $validated = validateCompanyPayload($body);
    if (!$validated['valid']) {
        $firstErr = reset($validated['errors']) ?: 'Validation failed.';
        jsonResponse(false, $firstErr, ['errors' => $validated['errors']], 422);
    }
    $d = $validated['data'];

    $db->prepare("UPDATE parties SET name = ?, email = ?, phone = ?, gst_no = ?, address = ? WHERE id = ?")
       ->execute([$d['name'], $d['email'], $d['phone'], $d['gst_no'], $d['address'], $id]);

    $afterStmt = $db->prepare("SELECT * FROM parties WHERE id = ? LIMIT 1");
    $afterStmt->execute([$id]);
    $after = $afterStmt->fetch(PDO::FETCH_ASSOC);
    if ($after) {
        $after['contact_no'] = $after['phone'];
    }

    logAudit(
        $adminId,
        'COMPANY_UPDATE',
        'parties',
        $id,
        [
            'actor_role'      => 'admin',
            'previous_values' => [
                'name'       => $existing['name'],
                'email'      => $existing['email'],
                'contact_no' => $existing['phone'],
                'gst_no'     => $existing['gst_no'],
                'address'    => $existing['address'],
            ],
            'updated_values'  => [
                'name'       => $d['name'],
                'email'      => $d['email'],
                'contact_no' => $d['phone'],
                'gst_no'     => $d['gst_no'],
                'address'    => $d['address'],
            ],
        ],
        "Admin updated company #{$id} ({$d['name']})",
        $db
    );

    jsonResponse(true, 'Company details updated successfully.', [
        'company' => $after,
    ]);
}

// ── 5. Scan / List Potential Duplicate Companies ────────────
if ($action === 'duplicates' || ($action === 'scan_duplicates' && $_SERVER['REQUEST_METHOD'] === 'POST')) {
    $includeIgnored = !empty($_GET['include_ignored']) || !empty($body['include_ignored']);
    $scan = scanCompanyDuplicates($db, $includeIgnored);
    $stats = getAdminCompanyStats($db);
    unset($stats['flagged_company_ids']);

    if ($action === 'scan_duplicates') {
        logAudit(
            $adminId,
            'COMPANY_DUPLICATE_SCAN',
            'parties',
            null,
            [
                'suggestions_count' => count($scan['suggestions']),
                'suppressed_count'  => $scan['suppressed_count'],
            ],
            "Admin ran duplicate company scan ({$stats['potential_duplicate_pairs']} suggestion(s) found)",
            $db
        );
    }

    jsonResponse(true, 'ok', [
        'suggestions'      => $scan['suggestions'],
        'suppressed_count' => $scan['suppressed_count'],
        'stats'            => $stats,
    ]);
}

// ── 6. Persist Duplicate Decision (Ignore / Keep Separate / Reopen) ──
if ($action === 'duplicate_decision' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $idA = (int)($body['company_a_id'] ?? 0);
    $idB = (int)($body['company_b_id'] ?? 0);
    $decision = trim((string)($body['decision'] ?? ''));

    if ($idA <= 0 || $idB <= 0 || $idA === $idB) {
        jsonResponse(false, 'Two distinct valid company IDs are required.', [], 422);
    }
    if (!in_array($decision, ['ignored', 'kept_separate', 'reopen'], true)) {
        jsonResponse(false, 'Invalid duplicate decision.', [], 422);
    }

    $lowId  = min($idA, $idB);
    $highId = max($idA, $idB);

    if ($decision === 'reopen') {
        $db->prepare("DELETE FROM company_duplicate_decisions WHERE company_a_id = ? AND company_b_id = ?")
           ->execute([$lowId, $highId]);
        logAudit(
            $adminId,
            'COMPANY_DUPLICATE_DECISION',
            'parties',
            $lowId,
            ['company_a_id' => $lowId, 'company_b_id' => $highId, 'decision' => 'reopen'],
            "Admin reopened duplicate suggestion for companies #{$lowId} and #{$highId}",
            $db
        );
        jsonResponse(true, 'Duplicate suggestion reopened for review.');
    }

    $stmt = $db->prepare("SELECT * FROM parties WHERE id IN (?, ?) AND is_merged = 0 ORDER BY id ASC");
    $stmt->execute([$lowId, $highId]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    if (count($rows) !== 2) {
        jsonResponse(false, 'One or both companies are unavailable or already merged.', [], 404);
    }

    $sig = computeDuplicatePairSignature($rows[0], $rows[1]);
    $confidence = substr(trim((string)($body['confidence'] ?? '')), 0, 20);
    $reason = substr(trim((string)($body['reason'] ?? '')), 0, 255);
    $now = date('Y-m-d H:i:s');

    $db->prepare("
        INSERT INTO company_duplicate_decisions
          (company_a_id, company_b_id, status, confidence, reason, pair_signature, decided_by, decided_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
          status = VALUES(status),
          confidence = VALUES(confidence),
          reason = VALUES(reason),
          pair_signature = VALUES(pair_signature),
          decided_by = VALUES(decided_by),
          decided_at = VALUES(decided_at)
    ")->execute([$lowId, $highId, $decision, $confidence ?: null, $reason ?: null, $sig, $adminId, $now]);

    logAudit(
        $adminId,
        'COMPANY_DUPLICATE_DECISION',
        'parties',
        $lowId,
        ['company_a_id' => $lowId, 'company_b_id' => $highId, 'decision' => $decision],
        "Admin marked duplicate pair #{$lowId} & #{$highId} as {$decision}",
        $db
    );

    jsonResponse(true, $decision === 'kept_separate' ? 'Companies marked to keep separate.' : 'Duplicate suggestion ignored.');
}

// ── 7. Merge Preview ────────────────────────────────────────
if ($action === 'merge_preview' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sourceId = (int)($body['source_id'] ?? 0);
    $targetId = (int)($body['target_id'] ?? 0);
    if ($sourceId <= 0 || $targetId <= 0 || $sourceId === $targetId) {
        jsonResponse(false, 'Two different valid company IDs are required.', [], 422);
    }

    $stmt = $db->prepare("
        SELECT p.*, (SELECT COUNT(*) FROM certificates c WHERE c.party_id = p.id) AS cert_count
        FROM parties p WHERE p.id IN (?, ?)
    ");
    $stmt->execute([$sourceId, $targetId]);
    $byId = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $r['id'] = (int)$r['id'];
        $r['cert_count'] = (int)$r['cert_count'];
        $r['is_merged'] = (int)$r['is_merged'];
        $r['contact_no'] = $r['phone'];
        $byId[$r['id']] = $r;
    }

    $source = $byId[$sourceId] ?? null;
    $target = $byId[$targetId] ?? null;
    if (!$source || !$target) {
        jsonResponse(false, 'One or both company records were not found.', [], 404);
    }
    if ($source['is_merged'] === 1 || $target['is_merged'] === 1) {
        jsonResponse(false, 'One of the selected companies has already been merged.', [], 409);
    }

    $srcGst = strtoupper(trim((string)($source['gst_no'] ?? '')));
    $dstGst = strtoupper(trim((string)($target['gst_no'] ?? '')));
    $hasGstConflict = ($srcGst !== '' && $dstGst !== '' && $srcGst !== $dstGst);

    $conflicts = [];
    if ($hasGstConflict) {
        $conflicts[] = "Conflicting GST numbers: Retained has {$dstGst} while Duplicate has {$srcGst}.";
    }
    if (!empty($source['email']) && !empty($target['email']) && strtolower($source['email']) !== strtolower($target['email'])) {
        $conflicts[] = "Different Email addresses: {$target['email']} vs {$source['email']}.";
    }
    if (!empty($source['phone']) && !empty($target['phone']) && normalizePhoneDigits($source['phone']) !== normalizePhoneDigits($target['phone'])) {
        $conflicts[] = "Different Contact numbers: {$target['phone']} vs {$source['phone']}.";
    }

    jsonResponse(true, 'ok', [
        'source'                  => $source,
        'target'                  => $target,
        'affected_certificates'   => (int)$source['cert_count'],
        'has_gst_conflict'        => $hasGstConflict,
        'conflicts'               => $conflicts,
        'historical_preservation' => 'All previously issued certificates retain their original printed company name, certificate numbers, dates, calibration readings, and PDFs. Only active party_id links migrate to the retained company.',
    ]);
}

// ── 8. Safe Transactional Merge Execution ───────────────────
if ($action === 'merge' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $sourceId = (int)($body['source_id'] ?? 0);
    $targetId = (int)($body['target_id'] ?? 0);
    $gstConflictAck = !empty($body['gst_conflict_acknowledged']);

    try {
        $result = mergeCompaniesTransaction($db, $sourceId, $targetId, $body, $gstConflictAck, $adminId);
        $stats = getAdminCompanyStats($db);
        unset($stats['flagged_company_ids']);
        jsonResponse(true, "Company #{$sourceId} merged into #{$targetId} successfully ({$result['moved_certificates_count']} certificate link(s) migrated; historical printed certificates preserved).", [
            'merge' => $result,
            'stats' => $stats,
        ]);
    } catch (InvalidArgumentException $e) {
        jsonResponse(false, $e->getMessage(), [], 422);
    } catch (Throwable $e) {
        error_log('Company merge failed: ' . $e->getMessage());
        jsonResponse(false, $e->getMessage(), [], 409);
    }
}

// ── 9. Merge & Modification History ─────────────────────────
if ($action === 'merge_history') {
    $merges = $db->query("
        SELECT id, source_company_id, source_company_name, target_company_id, target_company_name,
               moved_certificates_count, gst_conflict_acknowledged, merged_by_label, ip_address, created_at
        FROM company_merge_history
        ORDER BY id DESC
        LIMIT 100
    ")->fetchAll(PDO::FETCH_ASSOC);

    $audits = $db->query("
        SELECT id, user_id, user_label, action, entity_id, summary, details, ip_address, created_at
        FROM audit_logs
        WHERE entity_type = 'parties'
        ORDER BY id DESC
        LIMIT 100
    ")->fetchAll(PDO::FETCH_ASSOC);

    jsonResponse(true, 'ok', [
        'merges' => $merges,
        'audits' => $audits,
    ]);
}

jsonResponse(false, 'Unknown company management action.', [], 400);

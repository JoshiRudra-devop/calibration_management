<?php
// ============================================================
//  API: Get Active Parties Autocomplete
//  GET /api/get_parties_try.php
//  Preserves existing autocomplete shape + returns active company id
//  (strictly excludes merged records & admin duplicate metadata).
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/schema.php';
requireLogin();

// Rate limit — 120 requests/IP/min prevents bulk enumeration / scraping
rateLimitCheck('data_' . ($_SERVER['REMOTE_ADDR'] ?? '0'), 120, 60);

header('Content-Type: application/json');
header('Cache-Control: private, max-age=60');

$db = getDB();
ensureAdminSchema($db);

try {
    $search = trim((string)($_GET['q'] ?? ''));
    if ($search !== '') {
        $searchLike = '%' . $search . '%';
        $sql = "
            SELECT p.id, p.name, COALESCE(NULLIF(c.site_location, ''), p.address, '') AS site_location
            FROM parties p
            LEFT JOIN (
                SELECT DISTINCT party_id, site_location
                FROM certificates
                WHERE party_id IS NOT NULL AND site_location IS NOT NULL AND site_location != ''
            ) c ON c.party_id = p.id
            WHERE p.is_merged = 0 AND p.name != '' AND p.name LIKE ?
            ORDER BY p.name ASC, site_location ASC
            LIMIT 60
        ";
        $stmt = $db->prepare($sql);
        $stmt->execute([$searchLike]);
    } else {
        $sql = "
            SELECT p.id, p.name, COALESCE(NULLIF(c.site_location, ''), p.address, '') AS site_location
            FROM parties p
            LEFT JOIN (
                SELECT DISTINCT party_id, site_location
                FROM certificates
                WHERE party_id IS NOT NULL AND site_location IS NOT NULL AND site_location != ''
            ) c ON c.party_id = p.id
            WHERE p.is_merged = 0 AND p.name != ''
            ORDER BY p.name ASC, site_location ASC
            LIMIT 250
        ";
        $stmt = $db->query($sql);
    }

    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        // Decode legacy HTML entities stored in older party names so display & matching stay clean
        $r['name'] = html_entity_decode((string)$r['name'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $r['site_location'] = html_entity_decode((string)$r['site_location'], ENT_QUOTES | ENT_HTML5, 'UTF-8');
    }
    unset($r);

    jsonResponse(true, 'Parties retrieved successfully', ['parties' => $rows]);
} catch (Exception $e) {
    error_log('get_parties_try error: ' . $e->getMessage());
    jsonResponse(false, 'Database error. Please contact support.', [], 500);
}

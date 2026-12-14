<?php
ini_set('display_errors', '0');

// ============================================================
//  API: Individual Company View & Inline Editing (Authorized Users & Admins)
//  GET/POST /api/company_inline.php
//  Strictly scoped: NO duplicate detection, scores, merges, or admin datasets.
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

requireLogin();
rateLimitCheck('company_inline_' . ($_SESSION['user_id'] ?? '0'), 60, 60);

$db = getDB();
ensureAdminSchema($db);

$userId = (int)($_SESSION['user_id'] ?? 0);
$userRole = (string)($_SESSION['user']['role'] ?? 'operator');

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $id = (int)($_GET['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(false, 'Valid company ID is required.', [], 422);
    }

    $stmt = $db->prepare("
        SELECT id, name, address, phone, email, gst_no
        FROM parties
        WHERE id = ? AND is_merged = 0
        LIMIT 1
    ");
    $stmt->execute([$id]);
    $company = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$company) {
        jsonResponse(false, 'Selected company record was not found or is no longer active.', [], 404);
    }

    jsonResponse(true, 'ok', [
        'company' => [
            'id'         => (int)$company['id'],
            'name'       => (string)$company['name'],
            'email'      => $company['email'] !== null ? (string)$company['email'] : '',
            'contact_no' => $company['phone'] !== null ? (string)$company['phone'] : '',
            'gst_no'     => $company['gst_no'] !== null ? (string)$company['gst_no'] : '',
            'address'    => $company['address'] !== null ? (string)$company['address'] : '',
        ],
    ]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $raw  = file_get_contents('php://input');
    $body = json_decode($raw, true);
    if (!is_array($body)) {
        $body = $_POST;
    }
    verifyCsrf($body['csrf_token'] ?? null);

    $id = (int)($body['id'] ?? 0);
    if ($id <= 0) {
        jsonResponse(false, 'Valid company ID is required.', [], 422);
    }

    $stmt = $db->prepare("SELECT id, name, address, phone, email, gst_no, is_merged FROM parties WHERE id = ? LIMIT 1");
    $stmt->execute([$id]);
    $existing = $stmt->fetch(PDO::FETCH_ASSOC);
    if (!$existing || (int)$existing['is_merged'] === 1) {
        jsonResponse(false, 'Selected company record could not be updated because it is unavailable.', [], 404);
    }

    $validated = validateCompanyPayload($body);
    if (!$validated['valid']) {
        $firstErr = reset($validated['errors']) ?: 'Validation failed.';
        jsonResponse(false, $firstErr, ['errors' => $validated['errors']], 422);
    }
    $d = $validated['data'];

    // Preserve existing address unless explicitly supplied in request
    $addressToSave = array_key_exists('address', $body) ? $d['address'] : $existing['address'];

    // Update ONLY the existing company row — preserves company ID and historical certificates.party_name
    $db->prepare("UPDATE parties SET name = ?, email = ?, phone = ?, gst_no = ?, address = ? WHERE id = ? AND is_merged = 0")
       ->execute([$d['name'], $d['email'], $d['phone'], $d['gst_no'], $addressToSave, $id]);

    logAudit(
        $userId,
        'COMPANY_UPDATE',
        'parties',
        $id,
        [
            'actor_role'      => $userRole,
            'via'             => 'inline_certificate_edit',
            'previous_values' => [
                'name'       => $existing['name'],
                'email'      => $existing['email'],
                'contact_no' => $existing['phone'],
                'gst_no'     => $existing['gst_no'],
            ],
            'updated_values'  => [
                'name'       => $d['name'],
                'email'      => $d['email'],
                'contact_no' => $d['phone'],
                'gst_no'     => $d['gst_no'],
            ],
        ],
        "User #{$userId} ({$userRole}) updated company #{$id} ({$d['name']}) inline",
        $db
    );

    jsonResponse(true, 'Company details updated successfully.', [
        'company' => [
            'id'         => $id,
            'name'       => $d['name'],
            'email'      => $d['email'] ?? '',
            'contact_no' => $d['phone'] ?? '',
            'gst_no'     => $d['gst_no'] ?? '',
            'address'    => $addressToSave ?? '',
        ],
    ]);
}

jsonResponse(false, 'Method not allowed.', [], 405);

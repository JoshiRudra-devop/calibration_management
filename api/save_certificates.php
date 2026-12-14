<?php
// ============================================================
//  API: Save Certificate
//  POST /api/save_certificate.php
//  Accepts JSON body or multipart/form-data (with pdf file)
// ============================================================
require_once __DIR__ . '/../includes/config.php';
require_once __DIR__ . '/../includes/cloudinary.php';
require_once __DIR__ . '/../includes/audit.php';
require_once __DIR__ . '/../includes/isi_cube_pages.php';
requireLogin();

header('Content-Type: application/json');
header('Access-Control-Allow-Origin: ' . APP_URL);
header('Access-Control-Allow-Methods: POST, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
header('Vary: Origin');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') { exit; }
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    jsonResponse(false, 'Method not allowed');
}

verifyCsrf();

// Parse body ─────────────────────────────────────────────────
$contentType = $_SERVER['CONTENT_TYPE'] ?? '';

if (str_contains($contentType, 'application/json')) {
    $raw  = file_get_contents('php://input');
    $data = json_decode($raw, true) ?? [];
} else {
    $data = $_POST;
}

// Required fields
$required = ['instrument_type', 'party_name', 'calibration_date', 'next_due_date'];
foreach ($required as $f) {
    if (empty($data[$f])) {
        jsonResponse(false, "Missing required field: {$f}", [], 422);
    }
}

// Date format validation (YYYY-MM-DD)
foreach (['calibration_date', 'next_due_date'] as $dateField) {
    $dateVal = $data[$dateField] ?? '';
    if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $dateVal) || !strtotime($dateVal)) {
        jsonResponse(false, "Invalid date format for {$dateField}. Expected YYYY-MM-DD.", [], 422);
    }
}

$db = getDB();
ensureAdminSchema($db);

// ── Resolve instrument_type_id ───────────────────────────────
$stmt = $db->prepare("SELECT id, label FROM instrument_types WHERE slug = ? LIMIT 1");
$stmt->execute([clean($data['instrument_type'])]);
$instrType = $stmt->fetch();
if (!$instrType) {
    jsonResponse(false, 'Unknown instrument type: ' . $data['instrument_type']);
}

// ── Check if this is an Update or Insert ─────────────────────
$certId = !empty($data['cert_id']) ? (int)$data['cert_id'] : null;
$isUpdate = false;
$existingCert = null;

if ($certId) {
    $stmt = $db->prepare("SELECT * FROM certificates WHERE id = ?");
    $stmt->execute([$certId]);
    $existingCert = $stmt->fetch();
    if ($existingCert) {
        $isUpdate = true;
        $certNumber = $existingCert['cert_number'];
    }
}

$hasNumberedPages = usesNumberedCertificatePages($data['instrument_type']);
if ($hasNumberedPages) {
    $pageCount = numberedCertificatePageCount($data['instrument_type'], $data['quantity'] ?? null, $data['pdf_page_count'] ?? null);
    $token = $data['isi_cube_reservation'] ?? '';
    $reservation = is_string($token) ? ($_SESSION['isi_cube_reservations'][$token] ?? null) : null;
    if (!$reservation || $reservation['expires'] < time() || $pageCount === false
        || $reservation['cert_id'] !== (int)$certId || $reservation['count'] !== $pageCount
        || $pageCount !== (int)($data['pdf_page_count'] ?? 0)
        || ($reservation['slug'] ?? 'isi_cube') !== $data['instrument_type']
        || $reservation['first'] !== ($data['cert_number'] ?? null)
        || ($certId && (!$isUpdate || (int)$existingCert['instrument_type_id'] !== (int)$instrType['id']))) {
        jsonResponse(false, 'Reserve certificate numbers before saving the certificate PDF.', [], 409);
    }
    $certNumber = $reservation['first'];
    $data['form_data'] = is_array($data['form_data'] ?? null) ? $data['form_data'] : [];
    $data['form_data']['certificatePageNumbers'] = numberedCertificatePageNumbers($data['instrument_type'], $certNumber, $pageCount);
    $data['form_data']['certificateReservedPages'] = $reservation['reserved'];
}

if (!$isUpdate && !$hasNumberedPages) {
    // ── Auto-generate cert number per instrument type (Monthly sequence format) ────────────
    try {
        $db->beginTransaction();
        $stmt = $db->prepare("SELECT id, prefix, current_no, current_year, current_month FROM certificate_counter WHERE instrument_type_id = ? FOR UPDATE");
        $stmt->execute([$instrType['id']]);
        $counter = $stmt->fetch();
        
        $currentYear  = (int) date('Y');
        $currentMonth = (int) date('n');
        $yy = date('y');
        $mm = str_pad($currentMonth, 2, '0', STR_PAD_LEFT);
        
        if (!$counter) {
            $prefix = strtoupper(substr($data['instrument_type'], 0, 3));
            $newNo  = 1;
            $db->prepare("INSERT INTO certificate_counter (instrument_type_id, prefix, current_no, current_year, current_month) VALUES (?, ?, ?, ?, ?)")
               ->execute([$instrType['id'], $prefix, $newNo, $currentYear, $currentMonth]);
        } else {
            $prefix = $counter['prefix'];
            if ((int)$counter['current_year'] === $currentYear && (int)$counter['current_month'] === $currentMonth) {
                $newNo = (int)$counter['current_no'] + 1;
            } else {
                $newNo = 1; // reset for new month/year
            }
            $db->prepare("UPDATE certificate_counter SET current_no = ?, current_year = ?, current_month = ? WHERE instrument_type_id = ?")
               ->execute([$newNo, $currentYear, $currentMonth, $instrType['id']]);
        }
        $certNumber = $prefix . '-' . $yy . $mm . str_pad($newNo, 2, '0', STR_PAD_LEFT);
        $db->commit();
    } catch (Exception $e) {
        $db->rollBack();
        error_log('Certificate counter error: ' . $e->getMessage());
        jsonResponse(false, 'Could not generate certificate number. Please try again.', [], 500);
    }
}

// Override if user supplied a custom cert number
if (!$hasNumberedPages && !empty($data['cert_number'])) {
    $certNumber = clean($data['cert_number']);
}

// ── Resolve party_id (active non-merged companies only) ──────
$partyName = clean($data['party_name']);
$partyNameDecoded = trim(strip_tags(html_entity_decode((string)$data['party_name'], ENT_QUOTES | ENT_HTML5, 'UTF-8')));
$partyId   = null;

$stmt = $db->prepare("SELECT id FROM parties WHERE is_merged = 0 AND (LOWER(name) = LOWER(?) OR LOWER(name) = LOWER(?)) LIMIT 1");
$stmt->execute([$partyName, $partyNameDecoded]);
$party = $stmt->fetch();
if ($party) {
    $partyId = (int)$party['id'];
} else {
    $db->prepare("INSERT INTO parties (name, address, phone) VALUES (?,?,?)")
       ->execute([$partyNameDecoded !== '' ? $partyNameDecoded : $partyName, clean($data['site_location'] ?? ''), '']);
    $partyId = (int) $db->lastInsertId();
}

// ── Upload PDF to Cloudinary ──────────────────────────────────
$pdfUrl      = null;
$pdfPublicId = null;

$instrLabel = $instrType['label'] ?? 'Other Instruments';
$siteLocation = clean($data['site_location'] ?? '');

$pdfPageCount = filter_var($data['pdf_page_count'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
if ($pdfPageCount !== false) {
    $data['form_data'] = is_array($data['form_data'] ?? null) ? $data['form_data'] : [];
    $data['form_data']['pdfPageCount'] = $pdfPageCount;
}

// Serialize form_data and extract scalar fields early so unchanged updates skip Cloudinary & DB writes
$formData = !empty($data['form_data']) ? (is_array($data['form_data']) ? json_encode($data['form_data']) : $data['form_data']) : null;
$fd = is_array($data['form_data'] ?? null) ? $data['form_data'] : [];
$makeVal     = clean($data['make']          ?? ($fd['make'] ?? ''));
$modelVal    = clean($data['model_no']      ?? ($fd['modelNo'] ?? ($fd['model_no'] ?? '')));
$serialVal   = clean($data['serial_no']     ?? ($fd['serialNo'] ?? ($fd['serial_no'] ?? '')));
$capacityVal = clean($data['capacity']      ?? ($fd['capacity'] ?? ''));
$sizeVal     = clean($data['size_val']      ?? ($data['size'] ?? ($fd['size'] ?? '')));
$quantityVal = (int)($data['quantity']      ?? ($fd['quantity'] ?? 0));
$operatedVal = clean($data['operated_type'] ?? ($fd['operated_type'] ?? ''));
$ringVal     = clean($data['ring_type']     ?? ($fd['ring_type'] ?? ''));
$siteVal     = clean($data['site_location'] ?? ($fd['siteLocation'] ?? ''));

if ($isUpdate && !empty($existingCert['pdf_url']) && empty($_FILES['pdf_file']['tmp_name'])) {
    $existingFdArr = !empty($existingCert['form_data']) ? json_decode((string)$existingCert['form_data'], true) : [];
    $incomingFdArr = is_array($data['form_data'] ?? null) ? $data['form_data'] : (is_string($formData) ? (json_decode($formData, true) ?: []) : []);
    if (is_array($existingFdArr)) ksort($existingFdArr);
    if (is_array($incomingFdArr)) ksort($incomingFdArr);
    $noChildChanges = empty($data['ctm_readings']) && empty($data['cube_serials']);
    $sameScalars =
        (string)($existingCert['party_name'] ?? '') === $partyName &&
        (string)($existingCert['site_location'] ?? '') === $siteVal &&
        (string)($existingCert['calibration_date'] ?? '') === (string)$data['calibration_date'] &&
        (string)($existingCert['next_due_date'] ?? '') === (string)$data['next_due_date'] &&
        (string)($existingCert['make'] ?? '') === $makeVal &&
        (string)($existingCert['model_no'] ?? '') === $modelVal &&
        (string)($existingCert['serial_no'] ?? '') === $serialVal &&
        (string)($existingCert['capacity'] ?? '') === $capacityVal &&
        (string)($existingCert['size_val'] ?? '') === $sizeVal &&
        (int)($existingCert['quantity'] ?? 0) === $quantityVal &&
        (string)($existingCert['operated_type'] ?? '') === $operatedVal &&
        (string)($existingCert['ring_type'] ?? '') === $ringVal;

    if ($noChildChanges && $sameScalars && $existingFdArr === $incomingFdArr) {
        jsonResponse(true, 'No changes detected — certificate is already saved', [
            'cert_id'     => $certId,
            'cert_number' => $certNumber,
            'pdf_url'     => $existingCert['pdf_url'],
            'created_at'  => $existingCert['created_at'] ?? null,
            'updated_at'  => $existingCert['updated_at'] ?? null,
            'unchanged'   => true,
        ]);
    }
}

if (!function_exists('sanitizeCloudinarySegment')) {
    function sanitizeCloudinarySegment(string $name): string {
        $clean = preg_replace('/[\\\\:*?"<>|]/', '_', $name);
        $clean = preg_replace('/\s+/u', ' ', $clean);
        $clean = preg_replace('/^[\s.]+|[\s.]+$/u', '', $clean);
        return $clean !== '' ? $clean : 'Unknown';
    }
}

$cloudinaryFolder = 'shreeji_certificates/' . sanitizeCloudinarySegment($instrLabel) . '/' . sanitizeCloudinarySegment($partyName);
if (!empty($siteLocation)) {
    $cloudinaryFolder .= '/' . sanitizeCloudinarySegment($siteLocation);
}
$cloudinaryFolder = rtrim($cloudinaryFolder, " \t\n\r\0\x0B/");

define('PDF_MAX_BYTES', 50 * 1024 * 1024); // 50 MB

if (!empty($_FILES['pdf_file']['tmp_name'])) {
    // Validate MIME type and size for multipart upload
    $finfo    = new finfo(FILEINFO_MIME_TYPE);
    $mimeType = $finfo->file($_FILES['pdf_file']['tmp_name']);
    if ($mimeType !== 'application/pdf') {
        jsonResponse(false, 'Only PDF files are allowed.', [], 422);
    }
    if ($_FILES['pdf_file']['size'] > PDF_MAX_BYTES) {
        jsonResponse(false, 'PDF file exceeds the 50 MB size limit.', [], 422);
    }
    $tmpPath = $_FILES['pdf_file']['tmp_name'];
    try {
        $result      = cloudinaryUpload($tmpPath, $certNumber, false, $cloudinaryFolder);
        $pdfUrl      = $result['url'];
        $pdfPublicId = $result['public_id'];
    } catch (Throwable $e) {
        error_log('Cloudinary upload error: ' . $e->getMessage());
    }
} elseif (!empty($data['pdf_base64'])) {
    // Base64 encoded PDF from JS — decode once cleanly
    $b64Stripped = preg_replace('#^data:[^;]+;base64,#', '', $data['pdf_base64']);
    $raw = base64_decode($b64Stripped, true);
    if ($raw === false) {
        jsonResponse(false, 'Invalid PDF data.', [], 422);
    }
    if (strlen($raw) > PDF_MAX_BYTES) {
        jsonResponse(false, 'PDF file exceeds the 50 MB size limit.', [], 422);
    }
    // Quick PDF magic-bytes check (%PDF-)
    if (substr($raw, 0, 5) !== '%PDF-') {
        jsonResponse(false, 'Only PDF files are allowed.', [], 422);
    }
    $uploadError = '';
    try {
        $result      = cloudinaryUpload($raw, $certNumber, true, $cloudinaryFolder);
        $pdfUrl      = $result['url'];
        $pdfPublicId = $result['public_id'];
    } catch (Throwable $e) {
        $uploadError = $e->getMessage();
        error_log('Cloudinary upload error: ' . $uploadError);
    }
}

if (($hasNumberedPages || $pdfPageCount !== false) && !$pdfUrl) {
    $msg = 'The certificate PDF could not be uploaded. Please retry.';
    if (!empty($uploadError)) {
        $msg .= ' (' . $uploadError . ')';
    }
    jsonResponse(false, $msg, [], 502);
}

// Prepared form_data above before Cloudinary check
$now = date('Y-m-d H:i:s');

try {
    $db->beginTransaction();

    if ($isUpdate) {
        // Save full pre-modification snapshot so Admin can inspect & rollback anytime
        saveCertificateVersion($db, $certId, 'before_update', $_SESSION['user_id'] ?? null);

        $sql = "UPDATE certificates SET
                  party_id = ?, party_name = ?, site_location = ?,
                  calibration_date = ?, next_due_date = ?, make = ?, model_no = ?, serial_no = ?,
                  capacity = ?, size_val = ?, quantity = ?, operated_type = ?, ring_type = ?,
                  form_data = ?, created_at = COALESCE(created_at, ?), updated_at = ?" . 
                  ($pdfUrl ? ", pdf_public_id = ?, pdf_url = ?" : "") . "
                WHERE id = ?";

        $params = [
            $partyId,
            $partyName,
            $siteVal,
            $data['calibration_date'],
            $data['next_due_date'],
            $makeVal,
            $modelVal,
            $serialVal,
            $capacityVal,
            $sizeVal,
            $quantityVal,
            $operatedVal,
            $ringVal,
            $formData,
            $now,
            $now
        ];
        
        if ($pdfUrl) {
            $params[] = $pdfPublicId;
            $params[] = $pdfUrl;
        }
        $params[] = $certId;
        
        $db->prepare($sql)->execute($params);
        $createdAt = !empty($existingCert['created_at']) ? $existingCert['created_at'] : $now;
        $updatedAt = $now;
        logCertificateAudit($db, $certId, 'update', $_SESSION['user_id'] ?? null, is_array($existingCert) ? $existingCert : null);

        // Recreate CTM / Mould relations
        $db->prepare("DELETE FROM ctm_readings WHERE certificate_id = ?")->execute([$certId]);
        $db->prepare("DELETE FROM cube_serials WHERE certificate_id = ?")->execute([$certId]);
    } else {
        $sql = "INSERT INTO certificates
                  (cert_number, instrument_type_id, party_id, party_name, site_location,
                   calibration_date, next_due_date, make, model_no, serial_no,
                   capacity, size_val, quantity, operated_type, ring_type,
                   pdf_public_id, pdf_url, created_by, form_data, created_at, updated_at)
                VALUES (?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?, ?,?,?,?,?,?)";

        $db->prepare($sql)->execute([
            $certNumber,
            $instrType['id'],
            $partyId,
            $partyName,
            $siteVal,
            $data['calibration_date'],
            $data['next_due_date'],
            $makeVal,
            $modelVal,
            $serialVal,
            $capacityVal,
            $sizeVal,
            $quantityVal,
            $operatedVal,
            $ringVal,
            $pdfPublicId,
            $pdfUrl,
            $_SESSION['user_id']           ?? null,
            $formData,
            $now,
            $now
        ]);
        $certId = (int) $db->lastInsertId();
        $createdAt = $now;
        $updatedAt = $now;
        logCertificateAudit($db, $certId, 'create', $_SESSION['user_id'] ?? null, null);
    }

    // ── CTM readings ─────────────────────────────────────────────
    if (!empty($data['ctm_readings']) && is_array($data['ctm_readings'])) {
        $ins = $db->prepare("INSERT INTO ctm_readings
            (certificate_id, ring_type, load_kn, deflection,
             reading_set1, reading_set2, reading_set3, average_kn)
            VALUES (?,?,?,?,?,?,?,?)");

        foreach ($data['ctm_readings'] as $r) {
            $ins->execute([
                $certId,
                clean($r['ring_type']     ?? ''),
                (int)($r['load_kn']       ?? 0),
                (float)($r['deflection']  ?? 0),
                (float)($r['set1']        ?? 0),
                (float)($r['set2']        ?? 0),
                (float)($r['set3']        ?? 0),
                (float)($r['average']     ?? 0),
            ]);
        }
    }

    // ── Cube serials ─────────────────────────────────────────────
    if (!empty($data['cube_serials']) && is_array($data['cube_serials'])) {
        $ins = $db->prepare("INSERT INTO cube_serials (certificate_id, sr_no, serial_no) VALUES (?,?,?)");
        foreach ($data['cube_serials'] as $i => $serial) {
            $ins->execute([$certId, $i + 1, clean($serial)]);
        }
    }

    $db->commit();

    if ($hasNumberedPages) unset($_SESSION['isi_cube_reservations'][$token]);

    jsonResponse(true, 'Certificate saved successfully', [
        'cert_id'     => $certId,
        'cert_number' => $certNumber,
        'pdf_url'     => $pdfUrl,
        'created_at'  => $createdAt,
        'updated_at'  => $updatedAt,
    ]);

} catch (PDOException $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    $sqlState   = (string) $e->getCode();
    $driverCode = (int) ($e->errorInfo[1] ?? 0);
    if ($sqlState === '23000' || $driverCode === 1062) {
        jsonResponse(false, 'Certificate number already exists: ' . $certNumber, [], 409);
    }
    error_log('Certificate save error: ' . $e->getMessage());
    jsonResponse(false, 'Failed to save certificate: ' . $e->getMessage(), [], 500);
} catch (Throwable $e) {
    if ($db->inTransaction()) {
        $db->rollBack();
    }
    error_log('Certificate save error: ' . $e->getMessage());
    jsonResponse(false, 'Failed to save certificate: ' . $e->getMessage(), [], 500);
}